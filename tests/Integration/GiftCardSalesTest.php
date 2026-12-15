<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

final class GiftCardSalesTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $config = array('mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test');
	private array $items = array();
	private array $gifts = array();

	protected function setUp(): void{
		parent::setUp();
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
		$this->items = array();
		$this->gifts = array();
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
	}

	private function giftCardProduct(int $cents = 5000): int{
		return $this->product(array('name' => 'Gift card', 'is_gift_card' => 1, 'track_inventory' => 0, 'price_cents' => $cents, 'weight_grams' => 100));
	}

	private function cart(): PouchCart{
		return new PouchCart($this->items, $this->gifts);
	}

	private function details(array $input = array()): array{
		list($clean, $errors) = PouchGiftCardSales::validate($input + array('recipient_email' => 'friend@example.com', 'recipient_name' => 'Fran', 'sender_name' => 'Sam', 'message' => 'Happy birthday!'));
		$this->assertSame(array(), $errors);
		return $clean;
	}

	private function place(?string $gift_card_hash = null): array{
		list($clean) = PouchOrders::validateCustomer(array('email' => 'buyer@example.com', 'customer_name' => 'Sam Buyer', 'country' => 'US', 'region' => 'IL'), PouchCart::needsShipping($this->cart()->lines($this->db)[0]));
		$placed = PouchOrders::place($this->db, $this->cart(), $clean + array('address_line1' => '', 'city' => '', 'postal_code' => ''), PouchSettings::DEFAULTS, 'manual', null, null, $gift_card_hash);
		return $this->reload($placed['id']);
	}

	private function reload(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function pay(array $order): array{
		$this->assertTrue(PouchOrders::changeStatus($this->db, $order, 'paid'));
		PouchNotifications::giftCardsDue($this->db, $order['id'], PouchSettings::DEFAULTS, $this->config);
		return $this->reload($order['id']);
	}

	private function purchases(int $order_id): array{
		return PouchGiftCardSales::forOrder($this->db, $order_id);
	}

	public function testRecipientDetailsAreValidated(): void{
		$today = '2026-12-13';
		list(, $errors) = PouchGiftCardSales::validate(array('recipient_email' => 'nope', 'message' => str_repeat('a', 501), 'send_on' => '2026-12-01'), $today);
		$this->assertSame(array('recipient_email', 'message', 'send_on'), array_keys($errors));
		list(, $errors) = PouchGiftCardSales::validate(array('recipient_email' => 'a@example.com', 'send_on' => '2028-01-01'), $today);
		$this->assertArrayHasKey('send_on', $errors, 'at most a year ahead');

		list($clean, $errors) = PouchGiftCardSales::validate(array('recipient_email' => ' A@Example.com ', 'send_on' => $today), $today);
		$this->assertSame(array(), $errors);
		$this->assertSame('a@example.com', $clean['recipient_email']);
		$this->assertNull($clean['send_on'], 'today means right away');
		$this->assertNull($clean['message']);
	}

	public function testEachRecipientIsItsOwnLineWithNoShippingDiscountOrTax(): void{
		$card = $this->giftCardProduct(5000);
		$mug = $this->product(array('price_cents' => 2000));
		$cart = $this->cart();
		$this->assertTrue($cart->add($card, 1, null, $this->details()));
		$this->assertTrue($cart->add($card, 2, null, $this->details(array('recipient_email' => 'other@example.com'))));
		$this->assertTrue($cart->add($card, 1, null, $this->details()), 'the same recipient adds to its line');
		list($lines, $subtotal) = $cart->lines($this->db);
		$this->assertCount(2, $lines);
		$this->assertSame(2, $lines[0]['quantity']);
		$this->assertSame(20000, $subtotal);
		$this->assertFalse(PouchCart::needsShipping($lines));
		$this->assertSame(0, PouchCart::weight($lines));
		$this->assertSame(0, PouchCart::discountable($lines));

		$cart->add($mug, 1);
		list($lines, $subtotal) = $cart->lines($this->db);
		$this->assertTrue(PouchCart::needsShipping($lines));
		$totals = PouchTotals::calculate($subtotal, PouchSettings::DEFAULTS, array('kind' => 'percent', 'value' => 5000), null,
			array('rate_bps' => 1000, 'name' => 'Tax'), PouchCart::taxLines($lines));
		$this->assertSame(1000, $totals['discount_cents'], 'half off the mug only');
		$this->assertSame(100, $totals['tax_cents'], 'tax on the discounted mug only');
		$this->assertSame(array(0, 0), array($totals['lines'][0]['tax_cents'], $totals['lines'][0]['discount_cents']));
		$this->assertSame(21100, $totals['total_cents']);
	}

	public function testAGiftCardWithoutARecipientIsRemoved(): void{
		$card = $this->giftCardProduct();
		$this->items[(string)$card] = 1;
		list($lines, , $notices) = $this->cart()->lines($this->db);
		$this->assertCount(0, $lines);
		$this->assertStringContainsString('missing who it\'s for', $notices[0]);
	}

	public function testCardsAreSentOncePaid(): void{
		$card = $this->giftCardProduct(5000);
		$this->cart()->add($card, 2, null, $this->details());
		$order = $this->place();
		$this->assertSame(0, (int)$order['requires_shipping']);
		$this->assertSame(10000, (int)$order['total_cents']);
		$this->assertSame(0, (int)$order['tax_cents']);
		$this->assertSame(array(), $this->gifts, 'the cart is cleared');
		$purchase = $this->purchases($order['id'])[0];
		$this->assertSame('pending', $purchase['status']);
		$this->assertSame('Happy birthday!', $purchase['message']);

		$this->assertSame(0, PouchGiftCardSales::deliver($this->db, PouchSettings::DEFAULTS, $this->config), 'not before it\'s paid');
		$order = $this->pay($order);
		$this->assertSame('fulfilled', $order['status'], 'nothing to ship');
		$purchase = $this->purchases($order['id'])[0];
		$this->assertSame('sent', $purchase['status']);
		$this->assertCount(2, $purchase['cards']);
		foreach($purchase['cards'] as $issued){
			$this->assertSame(5000, (int)$issued['balance_cents']);
			$this->assertSame('purchase', $issued['source']);
			$this->assertSame('friend@example.com', $issued['email']);
		}

		$emails = $this->transport->sent;
		$to = array_map(function($email){
			return $email->getTo()[0]->getAddress();
		}, $emails);
		$this->assertSame(2, count(array_keys($to, 'friend@example.com')), 'one email per card');
		$this->assertContains('buyer@example.com', $to);
		$gift_email = $emails[array_search('friend@example.com', $to)];
		$this->assertSame('Sam sent you a My Pouch Store gift card', $gift_email->getSubject());
		$this->assertStringContainsString('Happy birthday!', $gift_email->getTextBody());
		$this->assertMatchesRegularExpression('/[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}/', $gift_email->getTextBody());
		$buyer = $emails[array_search('buyer@example.com', $to)];
		$this->assertSame('Your gift card to Fran was sent', $buyer->getSubject());
		$this->assertDoesNotMatchRegularExpression('/[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}/', $buyer->getTextBody(), 'the buyer never sees the code');

		$this->assertSame(0, PouchGiftCardSales::deliver($this->db, PouchSettings::DEFAULTS, $this->config), 'never sent twice');
	}

	public function testScheduledCardsWaitForTheirDate(): void{
		$card = $this->giftCardProduct();
		$later = date('Y-m-d', strtotime('+10 days'));
		$this->cart()->add($card, 1, null, $this->details(array('send_on' => $later)));
		$order = $this->pay($this->place());
		$this->assertSame('pending', $this->purchases($order['id'])[0]['status']);
		$this->assertSame(0, PouchGiftCardSales::deliver($this->db, PouchSettings::DEFAULTS, $this->config));
		$this->assertSame(1, PouchGiftCardSales::deliver($this->db, PouchSettings::DEFAULTS, $this->config, null, $later));
		$this->assertSame('sent', $this->purchases($order['id'])[0]['status']);
	}

	public function testGiftCardsCantPayForGiftCards(): void{
		list($id) = PouchGiftCards::issue($this->db, 10000, 'USD', null, null, 'admin', null);
		$this->cart()->add($this->giftCardProduct(), 1, null, $this->details());
		$this->expectException(PouchCheckoutException::class);
		$this->expectExceptionMessage('Gift cards can\'t be bought with a gift card.');
		$this->place(PouchGiftCards::findById($this->db, $id)['code_hash']);
	}

	public function testRefundsCancelOrDisableTheCards(): void{
		$card = $this->giftCardProduct(5000);
		$this->cart()->add($card, 1, null, $this->details());
		$this->cart()->add($card, 1, null, $this->details(array('recipient_email' => 'later@example.com', 'send_on' => date('Y-m-d', strtotime('+5 days')))));
		$order = $this->pay($this->place());
		$this->db->where('order_id', $order['id']);
		$this->db->orderBy('id', 'asc');
		$items = $this->db->get('order_items');
		$sent = $this->purchases($order['id'])[0]['cards'][0];

		//Refunding the scheduled card cancels it before it's sent
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '50.00', 'quantity' => array($items[1]['id'] => '1'), 'restock' => '1'));
		$this->assertSame(array(), $errors);
		list($refund_id, $error) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertNull($error);
		$this->db->where('id', $refund_id);
		$this->assertSame(0, (int)$this->db->getValue('refunds', 'restocked'), 'gift cards have no stock to put back');
		$this->assertSame('cancelled', $this->purchases($order['id'])[1]['status']);
		$this->assertNull(PouchGiftCards::findById($this->db, $sent['id'])['disabled_at'], 'the other card is untouched');

		//Refunding the rest of the order disables the sent card
		$order = $this->reload($order['id']);
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '50.00'));
		PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertNotNull(PouchGiftCards::findById($this->db, $sent['id'])['disabled_at']);
		$this->assertSame(0, PouchGiftCardSales::deliver($this->db, PouchSettings::DEFAULTS, $this->config, null, date('Y-m-d', strtotime('+6 days'))));
		$this->db->where('order_id', $order['id']);
		$this->db->where('kind', 'refund');
		$this->assertStringContainsString('was disabled', implode(' ', array_column($this->db->get('order_events'), 'message')));
	}

	public function testAdminProductFlag(): void{
		list($clean, $errors) = PouchCatalog::validateProduct($this->db, array('name' => 'Gift card', 'price' => '25', 'inventory' => '0', 'status' => 'active', 'track_inventory' => '1', 'has_digital_field' => '1', 'is_gift_card' => '1'));
		$this->assertSame(array(), $errors);
		$this->assertSame(1, $clean['is_gift_card']);
		$this->assertSame(0, $clean['track_inventory'], 'gift cards never run out');
		list(, $errors) = PouchCatalog::validateProduct($this->db, array('name' => 'Both', 'price' => '25', 'inventory' => '0', 'status' => 'active', 'has_digital_field' => '1', 'is_gift_card' => '1', 'is_digital' => '1'));
		$this->assertArrayHasKey('is_gift_card', $errors);
	}

	public function testARefundStillWaitingForTheProviderDoesntDisableCards(): void{
		$card = $this->giftCardProduct(5000);
		$this->cart()->add($card, 2, null, $this->details());
		$order = $this->pay($this->place());
		$sent = $this->purchases($order['id'])[0]['cards'];
		//Half is waiting to hear whether it reached the provider
		$this->db->insert('refunds', array('order_id' => $order['id'], 'amount_cents' => 5000, 'method' => 'stripe', 'status' => 'pending',
			'restocked' => 0, 'created_at' => date('Y-m-d H:i:s')));
		$order = $this->reload($order['id']);
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '50.00'));
		PouchRefunds::create($this->db, $order, $clean, null, null);
		foreach($sent as $c){
			$this->assertNull(PouchGiftCards::findById($this->db, $c['id'])['disabled_at'], 'not refunded in full yet');
		}
	}
}
