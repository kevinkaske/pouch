<?php
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase{
	public function testSlugs(): void{
		$this->assertSame('canvas-tote-large', PouchText::slug('  Canvas Tote — Large! '));
		$this->assertSame('creme-brulee', PouchText::slug('Crème Brûlée'));
		$this->assertSame('', PouchText::slug('!!!'));
		$this->assertTrue(PouchText::isSlug('a-b-1'));
		$this->assertFalse(PouchText::isSlug('A-b'));
		$this->assertFalse(PouchText::isSlug('a--b'));
		$this->assertFalse(PouchText::isSlug('-a'));
	}

	public function testInputIgnoresArrays(): void{
		$this->assertSame('', PouchText::input(array('x')));
		$this->assertSame('hi', PouchText::input(' hi '));
	}

	private function validSettings(): array{
		return array(
			'store_name' => 'Shop', 'store_tagline' => '', 'contact_email' => '', 'currency' => 'USD',
			'shipping_flat' => '5.00', 'free_shipping_over' => '', 'tax_rate' => '8.25',
			'payment_instructions' => 'Pay later', 'store_accent' => '#3e607b', 'show_powered_by' => '1',
		);
	}

	public function testValidSettingsAreNormalized(): void{
		list($clean, $errors) = PouchSettings::validate($this->validSettings());
		$this->assertSame(array(), $errors);
		$this->assertSame('500', $clean['shipping_flat_cents']);
		$this->assertSame('825', $clean['tax_rate_bps']);
		$this->assertSame('', $clean['free_shipping_over_cents']);
		$this->assertSame('#3E607B', $clean['store_accent']);
	}

	public function testSettingsErrors(): void{
		$input = array_merge($this->validSettings(), array(
			'store_name' => '', 'currency' => 'BTC', 'tax_rate' => '100', 'store_accent' => '#FFFF00', 'contact_email' => 'nope',
		));
		list(, $errors) = PouchSettings::validate($input);
		foreach(array('store_name', 'currency', 'tax_rate', 'store_accent', 'contact_email') as $field){
			$this->assertArrayHasKey($field, $errors);
		}
	}

	public function testBrandColorsMeetContrastForButtons(): void{
		//White text on Harbor Blue and Deep Harbor primary buttons (WCAG AA, 4.5:1)
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio('#3E607B', '#FFFFFF'));
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio('#2E485F', '#FFFFFF'));
		//Charcoal text on Parchment and on Blue Mist; muted text on Parchment
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio('#202B26', '#F7F6F2'));
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio('#202B26', '#E4EDF3'));
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio('#52635A', '#F7F6F2'));
		//Clay as text on white is AA for normal text
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio('#B45336', '#FFFFFF'));
	}

	public function testCustomerValidationOrdersErrorsLikeTheForm(): void{
		list(, $errors) = PouchOrders::validateCustomer(array('email' => 'nope', 'country' => 'ZZ'));
		$this->assertSame(array('email', 'customer_name', 'address_line1', 'city', 'postal_code', 'country'), array_keys($errors));
	}

	public function testCustomerValidationAcceptsCompleteAddress(): void{
		list($clean, $errors) = PouchOrders::validateCustomer(array(
			'email' => 'a@example.com', 'customer_name' => 'A', 'address_line1' => '1 Main', 'city' => 'X', 'postal_code' => '1', 'country' => 'us',
		));
		$this->assertSame(array(), $errors);
		$this->assertSame('US', $clean['country']);
	}

	public function testOrderStatusTransitions(): void{
		$this->assertTrue(PouchOrders::canMove('pending', 'paid'));
		$this->assertTrue(PouchOrders::canMove('paid', 'fulfilled'));
		$this->assertTrue(PouchOrders::canMove('paid', 'cancelled'));
		$this->assertFalse(PouchOrders::canMove('pending', 'fulfilled'));
		$this->assertFalse(PouchOrders::canMove('cancelled', 'paid'));
		$this->assertFalse(PouchOrders::canMove('fulfilled', 'cancelled'));
		$this->assertFalse(PouchOrders::canMove('nope', 'paid'));
	}

	public function testNewAdminValidation(): void{
		list($clean, $errors) = PouchAuth::validateNewAdmin(array('name' => 'Sam', 'email' => 'SAM@Example.com', 'password' => 'long-enough-pass'));
		$this->assertSame(array(), $errors);
		$this->assertSame('sam@example.com', $clean['email']);
		list(, $errors) = PouchAuth::validateNewAdmin(array('name' => '', 'email' => 'x', 'password' => 'short'));
		$this->assertSame(array('name', 'email', 'password'), array_keys($errors));
	}

	public function testTrackingValidation(): void{
		list($clean, $errors) = PouchOrders::validateTracking(array('tracking_carrier' => ' UPS ', 'tracking_number' => '1Z999', 'tracking_url' => 'https://example.com/track?n=1Z999'));
		$this->assertSame(array(), $errors);
		$this->assertSame('UPS', $clean['tracking_carrier']);

		list(, $errors) = PouchOrders::validateTracking(array());
		$this->assertSame(array(), $errors, 'tracking is optional');

		list(, $errors) = PouchOrders::validateTracking(array('tracking_url' => 'javascript:alert(1)', 'tracking_number' => 'X'));
		$this->assertArrayHasKey('tracking_url', $errors);

		list(, $errors) = PouchOrders::validateTracking(array('tracking_carrier' => 'UPS'));
		$this->assertArrayHasKey('tracking_number', $errors, 'a carrier needs a tracking number');
	}

	public function testExcerptCutsAtAWordAndCollapsesWhitespace(): void{
		$this->assertSame('Short and sweet.', PouchText::excerpt("  Short\n\n and   sweet. "));
		$long = str_repeat('word ', 60);
		$excerpt = PouchText::excerpt($long, 160);
		$this->assertLessThanOrEqual(160, PouchText::length($excerpt));
		$this->assertStringEndsWith('word…', $excerpt);
		$this->assertSame('Crème…', PouchText::excerpt('Crème brûlée', 8));
	}

	public function testNormalizesMultipleFileUploads(): void{
		$files = array(
			'name' => array('a.png', '', 'c.jpg'),
			'type' => array('image/png', '', 'image/jpeg'),
			'tmp_name' => array('/tmp/1', '', '/tmp/3'),
			'error' => array(UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK),
			'size' => array(10, 0, 30),
		);
		$list = PouchImages::normalizeFiles($files);
		$this->assertSame(array('a.png', 'c.jpg'), array_column($list, 'name'), 'empty slots are dropped');
		$this->assertSame(array(), PouchImages::normalizeFiles(null));
		$this->assertCount(1, PouchImages::normalizeFiles(array('name' => 'x.png', 'type' => '', 'tmp_name' => '', 'error' => 0, 'size' => 1)));
	}
}
