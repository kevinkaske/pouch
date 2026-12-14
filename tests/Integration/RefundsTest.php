<?php
require_once __DIR__.'/DatabaseTestCase.php';

//Stands in for a payment provider that can refund
final class FakeRefundProvider implements PouchPaymentProvider, PouchRefundingProvider{
	public $calls = array();
	public $fail = false;
	public $no_answer = false;
	public function id(): string{ return 'fake'; }
	public function name(): string{ return 'FakePay'; }
	public function isConfigured(): bool{ return true; }
	public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array{ return array(); }
	public function readWebhook(string $payload, array $server): ?array{ return null; }
	public function dashboardUrl(string $payment_reference): ?string{ return null; }
	public function refund(string $payment_reference, int $amount_cents, string $idempotency_key): array{
		$this->calls[] = array($payment_reference, $amount_cents, $idempotency_key);
		if($this->no_answer){
			throw new PouchPaymentUnknownException('Timed out.');
		}
		if($this->fail){
			throw new PouchPaymentException('Card issuer said no.');
		}
		return array('reference' => 're_'.count($this->calls), 'status' => 'succeeded');
	}
}

final class RefundsTest extends DatabaseTestCase{
	//A paid order for 2 mugs at $10 and 1 cup at $5, with $5 shipping and no tax
	private function paidOrder(string $method = 'manual'): array{
		$this->mug = $this->product(array('name' => 'Mug', 'price_cents' => 1000, 'inventory' => 10));
		$this->cup = $this->product(array('name' => 'Cup', 'price_cents' => 500, 'inventory' => 10));
		$items = array($this->mug => 2, $this->cup => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->db->where('id', $placed['id']);
		$this->db->update('orders', array('payment_method' => $method, 'payment_reference' => $method === 'manual' ? null : 'pi_123'));
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		return $this->order($placed['id']);
	}

	private $mug;
	private $cup;

	private function order(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function itemId(array $order, int $product_id): int{
		$this->db->where('order_id', $order['id']);
		$this->db->where('product_id', $product_id);
		return (int)$this->db->getValue('order_items', 'id');
	}

	public function testValidation(): void{
		$order = $this->paidOrder();
		$this->assertSame(3000, (int)$order['total_cents']);
		$mug = $this->itemId($order, $this->mug);

		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '12.50', 'quantity' => array($mug => '1'), 'reason' => ' Chipped ', 'restock' => '1'));
		$this->assertSame(array(), $errors);
		$this->assertSame(1250, $clean['amount_cents']);
		$this->assertSame(array($mug => 1), $clean['items']);
		$this->assertSame('Chipped', $clean['reason']);
		$this->assertTrue($clean['restock']);
		$this->assertFalse($clean['notify']);

		list(, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '30.01'));
		$this->assertStringContainsString('up to $30.00', $errors['amount']);
		list(, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => ''));
		$this->assertStringContainsString('choose the items', $errors['amount']);
		list(, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => 'ten'));
		$this->assertArrayHasKey('amount', $errors);
		list(, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '0', 'quantity' => array($mug => '3')));
		$this->assertArrayHasKey('quantity', $errors, 'only 2 were ordered');
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '0', 'quantity' => array($mug => '2', 999 => '4')));
		$this->assertSame(array(), $errors, 'a return without a refund is fine; unknown items are ignored');
		$this->assertSame(array($mug => 2), $clean['items']);
	}

	public function testManualRefundWithReturnAndRestock(): void{
		$this->endpointFor('order.refunded');
		$order = $this->paidOrder();
		$mug = $this->itemId($order, $this->mug);
		$this->assertSame(8, $this->inventory($this->mug));

		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00', 'quantity' => array($mug => '1'), 'restock' => '1', 'reason' => 'Chipped'));
		$this->assertSame(array(), $errors);
		list($id, $error) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertNull($error);

		$order = $this->order((int)$order['id']);
		$this->assertSame(1000, (int)$order['refunded_cents']);
		$this->assertSame('Partly refunded', PouchRefunds::label($order));
		$this->assertSame(9, $this->inventory($this->mug), 'the returned mug is back in stock');
		$move = PouchInventory::history($this->db, $this->mug)[0];
		$this->assertSame('returned', $move['reason']);
		$this->assertSame(1, (int)$move['change']);
		$this->assertSame(1, PouchRefunds::returnable($this->db, $order['id'])[$mug]);

		$refund = PouchRefunds::forOrder($this->db, $order['id'])[0];
		$this->assertSame('manual', $refund['method']);
		$this->assertSame('succeeded', $refund['status']);
		$this->assertSame('Mug', $refund['items'][0]['name']);
		$event = PouchOrders::events($this->db, $order['id'])[0];
		$this->assertStringContainsString('Refund of $10.00 recorded', $event['message']);
		$this->db->where('event', 'order.refunded');
		$payload = json_decode($this->db->getValue('webhook_deliveries', 'payload'), true);
		$this->assertSame(1000, $payload['data']['refunded_cents']);
		$this->assertSame(1, $payload['data']['refunds'][0]['items'][0]['quantity']);

		//The rest, without restocking
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '20.00', 'quantity' => array($mug => '1')));
		PouchRefunds::create($this->db, $order, $clean, null, null);
		$order = $this->order((int)$order['id']);
		$this->assertSame('Refunded', PouchRefunds::label($order));
		$this->assertFalse(PouchRefunds::canRefund($order));
		$this->assertSame(9, $this->inventory($this->mug), 'not put back in stock this time');
	}

	public function testRefundsCantExceedWhatsLeftEvenWithAStaleOrder(): void{
		$order = $this->paidOrder();
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '25.00'));
		PouchRefunds::create($this->db, $order, $clean, null, null);
		//$order still says nothing was refunded, as a second admin's form would
		list($id, $error) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertNull($id);
		$this->assertStringContainsString('$5.00 can still be refunded', $error);
		$this->assertSame(2500, (int)$this->order((int)$order['id'])['refunded_cents']);
	}

	public function testOnlineRefundsGoThroughTheProvider(): void{
		$order = $this->paidOrder('fake');
		$provider = new FakeRefundProvider();
		$mug = $this->itemId($order, $this->mug);
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00', 'quantity' => array($mug => '1'), 'restock' => '1'));
		list($id, $error) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
		$this->assertNull($error);
		$this->assertSame(array(array('pi_123', 1000, 'pouch-refund-'.$id)), $provider->calls);
		$refund = PouchRefunds::forOrder($this->db, $order['id'])[0];
		$this->assertSame('succeeded', $refund['status']);
		$this->assertSame('re_1', $refund['provider_reference']);
		$this->assertSame(9, $this->inventory($this->mug));

		//A failed refund changes nothing but says so
		$provider->fail = true;
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '5.00', 'quantity' => array($mug => '1'), 'restock' => '1'));
		list($id, $error) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
		$this->assertNull($id);
		$this->assertStringContainsString('Card issuer said no.', $error);
		$order = $this->order((int)$order['id']);
		$this->assertSame(1000, (int)$order['refunded_cents']);
		$this->assertSame(9, $this->inventory($this->mug));
		$this->assertSame(1, PouchRefunds::returnable($this->db, $order['id'])[$mug], 'the failed return frees its items again');
		$this->assertStringContainsString('didn\'t go through', PouchOrders::events($this->db, $order['id'])[0]['message']);

		//A refund made in the provider's dashboard: only the new part is recorded
		$this->assertNull(PouchRefunds::recordFromProvider($this->db, $provider, 'pi_123', 1000), 'already known');
		$this->assertNotNull(PouchRefunds::recordFromProvider($this->db, $provider, 'pi_123', 1300, 're_dash'));
		$this->assertSame(1300, (int)$this->order((int)$order['id'])['refunded_cents']);
		PouchRefunds::recordFromProvider($this->db, $provider, 'pi_123', 999999);
		$this->assertSame(3000, (int)$this->order((int)$order['id'])['refunded_cents'], 'never more than the order total');
		$this->assertNull(PouchRefunds::recordFromProvider($this->db, $provider, 'pi_other', 500), 'unknown payments are ignored');
	}

	public function testUnitsRefundedOneAtATimeAddUpToTheLine(): void{
		$order = array('tax_included' => 0);
		//Three $1 units with a cent off the line: 299 cents
		$item = array('quantity' => 3, 'unit_price_cents' => 100, 'line_total_cents' => 300, 'discount_cents' => 1, 'tax_cents' => 0);
		$one_at_a_time = PouchRefunds::paidFor($order, $item, 0, 1) + PouchRefunds::paidFor($order, $item, 1, 1) + PouchRefunds::paidFor($order, $item, 2, 1);
		$this->assertSame(299, $one_at_a_time);
		$this->assertSame(299, PouchRefunds::paidFor($order, $item, 0, 3));
		$this->assertSame(0, PouchRefunds::paidFor($order, $item, 3, 1), 'nothing for units already refunded');
	}

	public function testSuggestedAmountsAndReports(): void{
		$order = array('subtotal_cents' => 2000, 'discount_cents' => 200, 'tax_included' => 0, 'tax_rate_bps' => 1000);
		$this->assertSame(990.0, PouchRefunds::unitPaid($order, array('unit_price_cents' => 1000)), '10% off, then 10% tax');
		$order['tax_included'] = 1;
		$this->assertSame(900.0, PouchRefunds::unitPaid($order, array('unit_price_cents' => 1000)));

		$paid = $this->paidOrder();
		list($clean) = PouchRefunds::validate($this->db, $paid, array('amount' => '7.00'));
		PouchRefunds::create($this->db, $paid, $clean, null, null);
		$today = date('Y-m-d');
		$summary = PouchReports::summary($this->db, $today, date('Y-m-d', strtotime('+1 day')), 'USD');
		$this->assertSame(700, $summary['refunds_cents']);
		$this->assertSame($summary['total_cents'] - 700, $summary['kept_cents']);
	}

	private function endpointFor(string $event): void{
		PouchWebhooks::create($this->db, array('url' => 'https://hooks.example.com/x', 'events' => array($event)), null);
	}

	public function testARefundThatNeverReachedTheProviderIsSentAgain(): void{
		$provider = new FakeRefundProvider();
		PouchPayments::$extra = array('fake' => $provider);
		try{
			$order = $this->paidOrder('fake');
			//As if the request stopped after saving the refund, before calling the provider
			$insert = function(int $minutes_ago, bool $notify = false) use ($order){
				return (int)$this->db->insert('refunds', array('order_id' => $order['id'], 'amount_cents' => 500, 'method' => 'fake', 'status' => 'pending',
					'restocked' => 0, 'notify_customer' => $notify ? 1 : 0, 'created_at' => date('Y-m-d H:i:s', time() - 60 * $minutes_ago)));
			};
			$recent = $insert(1);
			$stuck = $insert(30, true);
			$too_old = $insert(60 * 24);
			$status = function(int $id){
				$this->db->where('id', $id);
				return $this->db->getValue('refunds', 'status');
			};

			$this->assertSame(1, PouchRefunds::resendStale($this->db, array(), PouchSettings::DEFAULTS));
			$this->assertSame(array(array('pi_123', 500, 'pouch-refund-'.$stuck)), $provider->calls, 'the same key, so it refunds once');
			$this->assertSame('succeeded', $status($stuck));
			$this->db->where('to_email', $order['email']);
			$this->assertSame(1, (int)$this->db->getValue('email_messages', 'COUNT(*)'), 'the customer is emailed, as they asked');
			$this->assertSame('pending', $status($recent), 'may still be on its way');
			$this->assertSame('pending', $status($too_old), 'too late to resend safely, and it may have gone through: still set aside');
			$this->assertSame(1500, (int)$this->order((int)$order['id'])['refunded_cents']);

			$this->assertSame(0, PouchRefunds::resendStale($this->db, array(), PouchSettings::DEFAULTS), 'once');
			$this->assertCount(1, $provider->calls);
			$this->db->where('order_id', $order['id']);
			$this->db->where('message', '%may not have reached%', 'LIKE');
			$this->assertSame(1, (int)$this->db->getValue('order_events', 'COUNT(*)'), 'one note for the merchant');
		}finally{
			PouchPayments::$extra = array();
		}
	}

	public function testTwoRunsSendingTheSameRefundRecordItOnce(): void{
		$provider = new FakeRefundProvider();
		PouchPayments::$extra = array('fake' => $provider);
		try{
			$order = $this->paidOrder('fake');
			$mug = $this->itemId($order, $this->mug);
			list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00', 'quantity' => array($mug => '1'), 'restock' => '1'));
			list($refund_id) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
			$before = $this->inventory($this->mug);
			//Another run that sent it too gets the same answer: nothing more happens
			$settle = new ReflectionMethod('PouchRefunds', 'settle');
			$this->assertFalse($settle->invoke(null, $this->db, $refund_id, array('status' => 'succeeded', 'reference' => 're_1'), null));
			$this->assertSame($before, $this->inventory($this->mug), 'restocked once');
		}finally{
			PouchPayments::$extra = array();
		}
	}

	public function testAnUnansweredRefundStaysSetAsideUntilItsSettled(): void{
		$provider = new FakeRefundProvider();
		PouchPayments::$extra = array('fake' => $provider);
		try{
			$order = $this->paidOrder('fake');
			$provider->no_answer = true;
			list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00'));
			list($id, $error) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
			$this->assertNull($error);
			$this->db->where('id', $id);
			$refund = $this->db->getOne('refunds');
			$this->assertTrue(PouchRefunds::awaitingProvider($refund), 'it may have gone through');
			$this->assertSame(1000, (int)$this->order((int)$order['id'])['refunded_cents']);

			//An error when the job sends it again doesn't free it: the first try may have worked
			$this->db->where('id', $id);
			$this->db->update('refunds', array('created_at' => date('Y-m-d H:i:s', time() - 3600)));
			$provider->no_answer = false;
			$provider->fail = true;
			$this->assertSame(0, PouchRefunds::resendStale($this->db, array(), PouchSettings::DEFAULTS));
			$this->db->where('id', $id);
			$this->assertSame('pending', $this->db->getValue('refunds', 'status'));
			$this->assertSame(1000, (int)$this->order((int)$order['id'])['refunded_cents']);

			//A refusal the first time is clear: nothing was sent before it
			list($clean) = PouchRefunds::validate($this->db, $this->order((int)$order['id']), array('amount' => '5.00'));
			list($none, $error) = PouchRefunds::create($this->db, $this->order((int)$order['id']), $clean, null, $provider);
			$this->assertNotNull($error);
			$this->assertSame(1000, (int)$this->order((int)$order['id'])['refunded_cents'], 'the refused one is freed');
		}finally{
			PouchPayments::$extra = array();
		}
	}

	public function testALateFailureCantUndoARefundThatWentThrough(): void{
		$provider = new FakeRefundProvider();
		PouchPayments::$extra = array('fake' => $provider);
		try{
			$order = $this->paidOrder('fake');
			list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00'));
			list($id) = PouchRefunds::create($this->db, $order, $clean, null, $provider);
			$fail = new ReflectionMethod('PouchRefunds', 'fail');
			$this->assertFalse($fail->invoke(null, $this->db, $id));
			$this->db->where('id', $id);
			$this->assertSame('succeeded', $this->db->getValue('refunds', 'status'));
			$this->assertSame(1000, (int)$this->order((int)$order['id'])['refunded_cents']);
		}finally{
			PouchPayments::$extra = array();
		}
	}

	public function testTheMerchantSettlesARefundTooOldToSendAgain(): void{
		$order = $this->paidOrder('fake');
		$mug = $this->itemId($order, $this->mug);
		$stuck = function() use ($order, $mug){
			$id = (int)$this->db->insert('refunds', array('order_id' => $order['id'], 'amount_cents' => 1000, 'method' => 'fake', 'status' => 'pending', 'restocked' => 1,
				'resend_stopped_at' => date('Y-m-d H:i:s'), 'created_at' => date('Y-m-d H:i:s', time() - 86400 * 2)));
			$this->db->insert('refund_items', array('refund_id' => $id, 'order_item_id' => $mug, 'quantity' => 1));
			$this->db->where('id', $id);
			return $this->db->getOne('refunds');
		};
		$before = $this->inventory($this->mug);
		$made = $stuck();
		$this->assertTrue(PouchRefunds::resolve($this->db, $made, true, null));
		$this->assertSame($before + 1, $this->inventory($this->mug), 'finished like any refund');
		$this->assertFalse(PouchRefunds::resolve($this->db, $made, false, null), 'once');

		$not_made = $stuck();
		$this->assertTrue(PouchRefunds::resolve($this->db, $not_made, false, null));
		$this->db->where('id', $not_made['id']);
		$this->assertSame('failed', $this->db->getValue('refunds', 'status'));
		$this->assertSame(1000, (int)$this->order((int)$order['id'])['refunded_cents'], 'only the one that was made');
	}

	public function testARefundForAReturnClosesItAndEmailsTheCustomerWithTheRefund(): void{
		$order = $this->paidOrder();
		$mug = $this->itemId($order, $this->mug);
		$request = (int)$this->db->insert('return_requests', array('order_id' => $order['id'], 'status' => 'approved', 'refund_to' => 'original',
			'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00', 'quantity' => array($mug => '1'), 'notify' => '1'));
		$clean['return_request_id'] = $request;
		list($id) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->db->where('id', $request);
		$this->assertSame('refunded', $this->db->getValue('return_requests', 'status'));
		$this->db->where('to_email', $order['email']);
		$this->db->where('subject', 'Your refund%', 'LIKE');
		$this->assertSame(1, (int)$this->db->getValue('email_messages', 'COUNT(*)'));
	}
}
