<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

final class DigitalProductsTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $config;
	private string $dir;

	protected function setUp(): void{
		parent::setUp();
		$this->dir = sys_get_temp_dir().'/pouch-downloads-'.bin2hex(random_bytes(4));
		mkdir($this->dir);
		$this->config = array('downloads' => array('dir' => $this->dir, 'max_bytes' => 1048576), 'mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test');
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
		array_map('unlink', glob($this->dir.'/*'));
		rmdir($this->dir);
	}

	//A digital product with one file, Pattern.pdf
	private function digital(array $overrides = array()): array{
		$id = $this->product(array_merge(array('name' => 'Pattern', 'is_digital' => 1, 'track_inventory' => 0, 'price_cents' => 800, 'weight_grams' => 500), $overrides));
		$stored = bin2hex(random_bytes(32));
		file_put_contents($this->dir.'/'.$stored, 'PDF bytes');
		PouchDownloads::attach($this->db, $id, array(array('name' => 'Pattern.pdf', 'stored_name' => $stored, 'size_bytes' => 9)));
		return array($id, PouchDownloads::filesFor($this->db, $id)[0]);
	}

	private function customerWithoutAddress(): array{
		list($clean, $errors) = PouchOrders::validateCustomer(array('email' => 'buyer@example.com', 'customer_name' => 'Bea Buyer', 'country' => 'US', 'region' => 'IL'), false);
		$this->assertSame(array(), $errors);
		return $clean;
	}

	private function place(array $items, array $customer, string $method = 'manual'): array{
		$placed = PouchOrders::place($this->db, new PouchCart($items), $customer, PouchSettings::DEFAULTS, $method);
		return $this->reload($placed['id']);
	}

	private function reload(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function link(array $order, array $file): string{
		return $order['access_token'].'-'.$file['id'];
	}

	public function testAnAddressIsOnlyNeededWhenSomethingShips(): void{
		list(, $errors) = PouchOrders::validateCustomer(array('email' => 'a@example.com', 'customer_name' => 'A', 'country' => 'US'));
		$this->assertArrayHasKey('address_line1', $errors);
		list(, $errors) = PouchOrders::validateCustomer(array('email' => 'a@example.com', 'customer_name' => 'A', 'country' => 'US', 'region' => 'IL'), false);
		$this->assertSame(array(), $errors);
		list(, $errors) = PouchOrders::validateCustomer(array('email' => 'a@example.com', 'customer_name' => 'A', 'country' => 'US'), false);
		$this->assertSame(array('region'), array_keys($errors), 'still needed for tax');
	}

	public function testOrdersOfDownloadsHaveNoShipping(): void{
		list($pattern) = $this->digital();
		$order = $this->place(array($pattern => 2), $this->customerWithoutAddress());
		$this->assertSame(0, (int)$order['requires_shipping']);
		$this->assertSame(0, (int)$order['shipping_cents']);
		$this->assertNull($order['weight_grams'], 'downloads weigh nothing');
		$this->assertSame(1600, (int)$order['total_cents']);
		$this->db->where('order_id', $order['id']);
		$this->assertSame(1, (int)$this->db->getOne('order_items')['is_digital']);

		//With something to ship, the order ships, weighing only the physical item
		$mug = $this->product(array('weight_grams' => 300));
		$mixed = $this->place(array($pattern => 1, $mug => 1), $this->customer());
		$this->assertSame(1, (int)$mixed['requires_shipping']);
		$this->assertSame(300, (int)$mixed['weight_grams']);
	}

	public function testAnOrderOfDownloadsIsFulfilledOncePaid(): void{
		list($pattern) = $this->digital();
		$order = $this->place(array($pattern => 1), $this->customerWithoutAddress());
		$this->assertSame('pending', $order['status']);
		$this->assertTrue(PouchOrders::changeStatus($this->db, $order, 'paid'));
		$order = $this->reload($order['id']);
		$this->assertSame('fulfilled', $order['status']);
		$this->assertNotNull($order['paid_at']);

		//Something to ship waits for the store
		$mixed = $this->place(array($pattern => 1, $this->product() => 1), $this->customer());
		PouchOrders::changeStatus($this->db, $mixed, 'paid');
		$this->assertSame('paid', $this->reload($mixed['id'])['status']);
	}

	public function testDownloadsNeedAPaidOrder(): void{
		list($pattern, $file) = $this->digital();
		$order = $this->place(array($pattern => 1), $this->customerWithoutAddress());
		$settings = PouchSettings::DEFAULTS;

		list(, $found, $problem) = PouchDownloads::find($this->db, $this->link($order, $file), $settings);
		$this->assertNull($found);
		$this->assertStringContainsString('once your payment is confirmed', $problem);

		PouchOrders::changeStatus($this->db, $order, 'paid');
		$order = $this->reload($order['id']);
		list($found_order, $found, $problem) = PouchDownloads::find($this->db, $this->link($order, $file), $settings);
		$this->assertNull($problem);
		$this->assertSame((int)$file['id'], (int)$found['id']);
		$this->assertSame('PDF bytes', file_get_contents(PouchDownloads::path($this->config, $found)));

		//Wrong links
		foreach(array('nope', str_repeat('a', 64).'-'.$file['id'], $order['access_token'].'-99999', $order['access_token'].'-'.$file['id'].'/../x') as $bad){
			$this->assertNull(PouchDownloads::find($this->db, $bad, $settings)[1], $bad);
		}
		//Another order's file
		list(, $other_file) = $this->digital(array('slug' => 'other'));
		$this->assertSame('That file isn\'t part of this order.', PouchDownloads::find($this->db, $this->link($order, $other_file), $settings)[2]);
	}

	public function testDownloadLimitAndExpiry(): void{
		list($pattern, $file) = $this->digital();
		$order = $this->place(array($pattern => 1), $this->customerWithoutAddress());
		PouchOrders::changeStatus($this->db, $order, 'paid');
		$order = $this->reload($order['id']);
		$settings = array('download_limit' => '2', 'download_days' => '30') + PouchSettings::DEFAULTS;

		PouchDownloads::record($this->db, $order, $file);
		$this->assertSame(1, PouchDownloads::forOrder($this->db, $order, $settings)[0]['remaining']);
		PouchDownloads::record($this->db, $order, $file);
		list(, $found, $problem) = PouchDownloads::find($this->db, $this->link($order, $file), $settings);
		$this->assertNull($found);
		$this->assertStringContainsString('the most times allowed', $problem);
		$this->assertNull(PouchDownloads::find($this->db, $this->link($order, $file), array('download_limit' => '0') + $settings)[2], '0 is no limit');

		$later = date('Y-m-d H:i:s', strtotime($order['paid_at'].' +31 days'));
		$unlimited = array('download_limit' => '0') + $settings;
		$this->assertStringContainsString('expired', PouchDownloads::find($this->db, $this->link($order, $file), $unlimited, $later)[2]);
		$this->assertNull(PouchDownloads::find($this->db, $this->link($order, $file), array('download_days' => '0') + $unlimited, $later)[2], '0 never expires');
	}

	public function testRefundedOrCancelledOrdersLoseTheirDownloads(): void{
		$order = array('status' => 'fulfilled', 'paid_at' => date('Y-m-d H:i:s'), 'refunded_cents' => 800, 'total_cents' => 800);
		$this->assertStringContainsString('refunded', PouchDownloads::orderProblem($order, PouchSettings::DEFAULTS));
		$this->assertNull(PouchDownloads::orderProblem(array('refunded_cents' => 100) + $order, PouchSettings::DEFAULTS), 'a partial refund keeps them');
		$this->assertStringContainsString('cancelled', PouchDownloads::orderProblem(array('status' => 'cancelled') + $order, PouchSettings::DEFAULTS));
	}

	public function testConfirmationEmailHasTheLinksOncePaid(): void{
		list($pattern, $file) = $this->digital();
		$order = $this->place(array($pattern => 1), $this->customerWithoutAddress());
		PouchNotifications::orderPlaced($this->db, $order['id'], PouchSettings::DEFAULTS, $this->config);
		$this->assertStringNotContainsString('/downloads/', $this->transport->sent[0]->getTextBody(), 'not paid yet');

		PouchOrders::changeStatus($this->db, $order, 'paid');
		PouchNotifications::downloadsReady($this->db, $order['id'], PouchSettings::DEFAULTS, $this->config);
		$message = end($this->transport->sent);
		$this->assertStringContainsString('Pattern.pdf', $message->getTextBody());
		$this->assertStringContainsString('/downloads/'.$this->link($order, $file), $message->getTextBody());
		$this->assertStringNotContainsString('Shipping', $message->getTextBody());
	}

	public function testDownloadsCantBeReturned(): void{
		list($pattern) = $this->digital();
		$order = $this->place(array($pattern => 1), $this->customerWithoutAddress());
		PouchOrders::changeStatus($this->db, $order, 'paid');
		$order = $this->reload($order['id']);
		$this->assertSame(array(), PouchReturns::returnable($this->db, $order['id']));
		$this->assertStringContainsString('Downloads can\'t be returned', PouchReturns::problem($this->db, $order, PouchSettings::DEFAULTS));

		$mug = $this->product();
		$mixed = $this->place(array($pattern => 1, $mug => 2), $this->customer());
		PouchOrders::changeStatus($this->db, $mixed, 'paid');
		$mixed = $this->reload($mixed['id']);
		PouchOrders::changeStatus($this->db, $mixed, 'fulfilled');
		$mixed = $this->reload($mixed['id']);
		$this->assertSame(array(2), array_values(PouchReturns::returnable($this->db, $mixed['id'])), 'only the mug');
		$this->assertNull(PouchReturns::problem($this->db, $mixed, PouchSettings::DEFAULTS));
	}

	public function testRemovingAFileDeletesIt(): void{
		list($pattern, $file) = $this->digital();
		$path = PouchDownloads::path($this->config, $file);
		$this->assertFileExists($path);
		PouchDownloads::remove($this->db, $this->config, $file);
		$this->assertFileDoesNotExist($path);
		$this->assertSame(0, PouchDownloads::count($this->db, $pattern));
	}

	public function testFileNamesAreCleaned(): void{
		$this->assertSame('passwd', PouchDownloads::cleanName('../../etc/passwd'));
		$this->assertSame('evil.pdf', PouchDownloads::cleanName("C:\\x\\ev\"il.pdf"));
		$this->assertSame('download', PouchDownloads::cleanName('..'));
		$this->assertSame('1.5 MB', PouchDownloads::size(1572864));
		$this->assertSame('900 bytes', PouchDownloads::size(900));
	}

	public function testDigitalFlagFromTheFormAndApi(): void{
		list($clean) = PouchCatalog::validateProduct($this->db, array('name' => 'Ebook', 'price' => '5', 'inventory' => '0', 'status' => 'active', 'has_digital_field' => '1', 'is_digital' => '1'));
		$this->assertSame(1, $clean['is_digital']);
		list($clean) = PouchCatalog::validateProduct($this->db, array('name' => 'Ebook', 'price' => '5', 'inventory' => '0', 'status' => 'active', 'has_digital_field' => '1'));
		$this->assertSame(0, $clean['is_digital'], 'unticked');
		list($clean) = PouchCatalog::validateProduct($this->db, array('name' => 'Ebook', 'price' => '5', 'inventory' => '0', 'status' => 'active'));
		$this->assertArrayNotHasKey('is_digital', $clean, 'imports without the column keep the product\'s');

		list($input, $errors) = PouchApi::productInput(array('digital' => true), null);
		$this->assertSame('1', $input['is_digital']);
		$this->assertSame('Must be true or false.', PouchApi::productInput(array('digital' => 'yes'), null)[1]['digital']);
	}
}
