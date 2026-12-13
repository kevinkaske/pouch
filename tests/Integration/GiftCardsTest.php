<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/PaymentsTest.php';
require_once __DIR__.'/RefundsTest.php';

final class GiftCardsTest extends DatabaseTestCase{
	private FakePayments $fake;

	protected function setUp(): void{
		parent::setUp();
		$this->fake = new FakePayments();
		PouchPayments::$extra = array('fake' => $this->fake);
	}

	protected function tearDown(): void{
		PouchPayments::$extra = array();
		\Stripe\ApiRequestor::setHttpClient(null);
	}

	private function card(int $cents, array $overrides = array()): array{
		list($id, $code) = PouchGiftCards::issue($this->db, $cents, 'USD', 'friend@example.com', null, 'admin', null);
		if(count($overrides) > 0){
			$this->db->where('id', $id);
			$this->db->update('gift_cards', $overrides);
		}
		return array(PouchGiftCards::findById($this->db, $id), $code);
	}

	//2 × $25 + $5 shipping = $55, paid with $card (if any), the rest with FakePay
	private function order(?array $card, string $method = 'fake'): array{
		$product = $this->product(array('price_cents' => 2500, 'inventory' => 5));
		$items = array($product => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, $method, null, null, $card ? $card['id'] : null);
		return $this->reload($placed['id']) + array('product_id' => $product);
	}

	private function reload(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function balance(array $card): int{
		return (int)PouchGiftCards::findById($this->db, $card['id'])['balance_cents'];
	}

	public function testCodesAreRandomAndOnlyTheirHashIsKept(): void{
		$code = PouchGiftCards::generateCode();
		$this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}(-[A-HJ-NP-Z2-9]{4}){3}$/', $code);
		$this->assertNotSame($code, PouchGiftCards::generateCode());

		list($card, $code) = $this->card(2500);
		$this->assertSame(substr(str_replace('-', '', $code), -4), $card['last4']);
		$this->assertSame('…'.$card['last4'], PouchGiftCards::label($card));
		$stored = json_encode($this->db->rawQuery('SELECT * FROM gift_cards'));
		$this->assertStringNotContainsString(str_replace('-', '', $code), $stored, 'the code itself is never stored');

		//Typed with spaces, lower case, or without dashes
		$this->assertSame((int)$card['id'], (int)PouchGiftCards::find($this->db, strtolower(str_replace('-', ' ', $code)))['id']);
		$this->assertNull(PouchGiftCards::find($this->db, 'AAAA-BBBB-CCCC-DDDD'));
		$this->assertNull(PouchGiftCards::find($this->db, $card['last4']));

		$this->assertSame(array(array('amount_cents' => 2500, 'kind' => 'issued')), array_map(function($t){
			return array('amount_cents' => (int)$t['amount_cents'], 'kind' => $t['kind']);
		}, PouchGiftCards::history($this->db, $card['id'])));
	}

	public function testOnlyUsableCardsCanBeApplied(): void{
		list(, $code) = $this->card(2500);
		list($card, $reason) = PouchGiftCards::check($this->db, $code, 'USD');
		$this->assertNotNull($card);
		$this->assertNull($reason);

		list($card, $reason) = PouchGiftCards::check($this->db, 'nope', 'USD');
		$this->assertStringContainsString('don\'t recognize', $reason);
		list($card, $reason) = PouchGiftCards::check($this->db, $code, 'EUR');
		$this->assertStringContainsString('is in USD', $reason);

		list(, $used) = $this->card(1000, array('balance_cents' => 0));
		$this->assertStringContainsString('no balance', PouchGiftCards::check($this->db, $used, 'USD')[1]);
		list($off, $disabled) = $this->card(1000);
		PouchGiftCards::setDisabled($this->db, $off, true);
		$this->assertStringContainsString('can\'t be used', PouchGiftCards::check($this->db, $disabled, 'USD')[1]);
		$this->assertSame('Disabled', PouchGiftCards::status(PouchGiftCards::findById($this->db, $off['id'])));
	}

	public function testACardPaysPartOfAnOrderAndTheRestIsPaidOnline(): void{
		list($card) = $this->card(2000);
		$order = $this->order($card);
		$this->assertSame(5500, (int)$order['total_cents']);
		$this->assertSame(2000, (int)$order['gift_card_cents']);
		$this->assertSame(3500, PouchOrders::due($order));
		$this->assertSame('pending', $order['status']);
		$this->assertSame('fake', $order['payment_method']);
		$this->assertSame(0, $this->balance($card));
		$this->assertTrue(PouchPayments::canPay($order, array()));

		//Only the amount due counts as payment
		$paid = array('type' => 'paid', 'order_id' => $order['id'], 'reference' => 'attempt_1', 'payment_reference' => 'pay_1', 'currency' => 'USD');
		$this->assertNull(PouchPayments::handle($this->db, $this->fake, $paid + array('amount_cents' => 5500)));
		$this->assertSame('pending', $this->reload($order['id'])['status']);
		$this->assertSame((int)$order['id'], PouchPayments::handle($this->db, $this->fake, $paid + array('amount_cents' => 3500)));
		$this->assertSame('paid', $this->reload($order['id'])['status']);
	}

	public function testACardThatCoversTheOrderPaysForIt(): void{
		list($card) = $this->card(10000);
		$order = $this->order($card);
		$this->assertSame(5500, (int)$order['gift_card_cents']);
		$this->assertSame(0, PouchOrders::due($order));
		$this->assertSame('paid', $order['status']);
		$this->assertNotNull($order['paid_at']);
		$this->assertSame('manual', $order['payment_method'], 'nothing to pay online');
		$this->assertFalse(PouchPayments::canPay($order, array()));
		$this->assertSame(4500, $this->balance($card));
		$this->assertSame('Active', PouchGiftCards::status(PouchGiftCards::findById($this->db, $card['id'])));
	}

	public function testCancellingAnUnpaidOrderGivesTheBalanceBack(): void{
		list($card) = $this->card(2000);
		$order = $this->order($card);
		$this->assertSame(0, $this->balance($card));
		$this->assertTrue(PouchOrders::changeStatus($this->db, $order, 'cancelled'));
		$this->assertSame(2000, $this->balance($card));
		$this->assertSame(array('restored', 'redeemed', 'issued'), array_column(PouchGiftCards::history($this->db, $card['id']), 'kind'));
	}

	public function testAnOrderStopsWhenTheCardCantBeUsed(): void{
		list($card) = $this->card(2000);
		PouchGiftCards::setDisabled($this->db, $card, true);
		try{
			$this->order($card);
			$this->fail('a disabled card stops the order');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('can\'t be used', $e->getMessage());
		}
		$this->assertSame(0, (int)$this->db->getValue('orders', 'COUNT(*)'));

		//Redeeming never takes more than the balance
		list($card) = $this->card(1000);
		$this->assertFalse(PouchGiftCards::redeem($this->db, $card['id'], 1001, null));
		$this->assertTrue(PouchGiftCards::redeem($this->db, $card['id'], 1000, null));
		$this->assertFalse(PouchGiftCards::redeem($this->db, $card['id'], 1, null));
	}

	public function testRefundsGoToStoreCreditOrTheOriginalPayment(): void{
		list($card) = $this->card(2000);
		$order = $this->order($card);
		PouchPayments::handle($this->db, $this->fake, array('type' => 'paid', 'order_id' => $order['id'], 'reference' => 'attempt_1', 'payment_reference' => 'pay_1', 'currency' => 'USD', 'amount_cents' => 3500));
		$order = $this->reload($order['id']);
		$this->assertSame(3500, PouchRefunds::remainingToOriginal($this->db, $order));

		//The gift card's part can't go back to the card the shopper paid online with
		list(, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '40.00', 'to' => 'original'));
		$this->assertStringContainsString('Up to $35.00 can go back to the original payment', $errors['amount']);

		$provider = new FakeRefundProvider();
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '30.00'));
		$this->assertSame(array(), $errors);
		list($id, $error, $code) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
		$this->assertNull($error);
		$this->assertNull($code);
		$this->assertSame(array(array('pay_1', 3000, 'pouch-refund-'.$id)), $provider->calls);

		//The rest as store credit, back on the card the order used
		$order = $this->reload($order['id']);
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '25.00', 'to' => 'store_credit'));
		$this->assertSame(array(), $errors);
		list($id, $error, $code) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
		$this->assertNull($error);
		$this->assertNull($code, 'no new card');
		$this->assertCount(1, $provider->calls, 'store credit doesn\'t go through the provider');
		$this->assertSame(2500, $this->balance($card));
		$order = $this->reload($order['id']);
		$this->assertSame(5500, (int)$order['refunded_cents']);
		$this->assertSame('Refunded', PouchRefunds::label($order));
		$refund = PouchRefunds::forOrder($this->db, $order['id'])[1];
		$this->assertSame('store_credit', $refund['method']);
		$this->assertSame($card['last4'], $refund['gift_card_last4']);

		//A dashboard refund can't claim more than the provider was paid
		$this->assertNull(PouchRefunds::recordFromProvider($this->db, $provider, 'pay_1', 9999));
	}

	public function testStoreCreditWithoutACardIssuesOne(): void{
		$other = $this->order(null, 'manual');
		$order = $this->order(null, 'manual');
		PouchOrders::changeStatus($this->db, $order, 'paid');
		$order = $this->reload($order['id']);
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '12.00', 'to' => 'store_credit'));
		list($id, $error, $code) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertNull($error);
		$card = PouchGiftCards::find($this->db, $code);
		$this->assertSame(1200, (int)$card['balance_cents']);
		$this->assertSame('refund', $card['source']);
		$this->assertSame('shopper@example.com', $card['email']);
		$this->assertSame((int)$order['id'], (int)$card['order_id']);
		$this->db->where('id', $id);
		$this->assertSame((int)$card['id'], (int)$this->db->getValue('refunds', 'gift_card_id'));
		$this->assertSame(4300, PouchRefunds::remainingToOriginal($this->db, $this->reload($order['id'])));
		$this->assertSame(0, (int)$this->reload($other['id'])['refunded_cents'], 'a refund only changes its own order');
	}

	public function testStripeChargesOnlyWhatsDue(): void{
		$http = new FakeStripeHttp();
		\Stripe\ApiRequestor::setHttpClient($http);
		$http->responses[] = array('id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1', 'amount_total' => 3500, 'status' => 'open');
		list($card) = $this->card(2000);
		$order = $this->order($card, 'stripe');
		$stripe = new PouchStripePayments(array('stripe_secret_key' => 'sk_test_123', 'stripe_webhook_secret' => 'whsec_test'));
		PouchPayments::start($this->db, $stripe, $order, PouchSettings::DEFAULTS);
		$lines = $http->requests[0]['params']['line_items'];
		$this->assertCount(1, $lines);
		$this->assertSame(3500, $lines[0]['price_data']['unit_amount']);
		$this->assertStringContainsString('less $20.00 paid with a gift card', $lines[0]['price_data']['product_data']['description']);
	}

	public function testIssueAndAdjustmentForms(): void{
		list($clean, $errors) = PouchGiftCards::validate(array('amount' => '25', 'email' => ' a@example.com ', 'note' => 'Happy birthday'), 'USD');
		$this->assertSame(array(), $errors);
		$this->assertSame(2500, $clean['amount_cents']);
		$this->assertSame('a@example.com', $clean['email']);
		$this->assertArrayHasKey('amount', PouchGiftCards::validate(array('amount' => '0'), 'USD')[1]);
		$this->assertArrayHasKey('amount', PouchGiftCards::validate(array('amount' => '10000.01'), 'USD')[1]);
		$this->assertArrayHasKey('email', PouchGiftCards::validate(array('amount' => '5', 'email' => 'nope'), 'USD')[1]);

		list($card) = $this->card(1000);
		$this->assertSame(array(-400, 'Mistake', array()), PouchGiftCards::validateAdjustment($card, array('adjust' => '-4', 'note' => 'Mistake')));
		$this->assertSame(500, PouchGiftCards::validateAdjustment($card, array('adjust' => '+5.00', 'note' => 'x'))[0]);
		$this->assertArrayHasKey('adjust', PouchGiftCards::validateAdjustment($card, array('adjust' => '-10.01', 'note' => 'x'))[2]);
		$this->assertArrayHasKey('note', PouchGiftCards::validateAdjustment($card, array('adjust' => '1'))[2]);
		PouchGiftCards::credit($this->db, $card['id'], -400, 'adjusted', null, null, 'Mistake');
		$this->assertSame(600, $this->balance($card));
	}
}
