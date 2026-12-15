<?php
require_once __DIR__.'/DatabaseTestCase.php';

//PayPal Checkout against a pretend PayPal API: each request is answered by the
//first route whose "METHOD path" pattern matches, and remembered
final class PayPalTest extends DatabaseTestCase{
	private array $config = array('paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'paypal_webhook_id' => 'WH-1');
	private array $requests = array();
	private array $routes = array();
	private PouchPayPalPayments $paypal;

	protected function setUp(): void{
		parent::setUp();
		$this->requests = array();
		$this->routes = array();
		PoochHttp::fake(function($sent){
			list($method, $url, $headers, $body) = array($sent['method'], $sent['url'], $sent['headers'], $sent['body']);
			$path = parse_url($url, PHP_URL_PATH);
			$this->requests[] = array('method' => $method, 'url' => $url, 'path' => $path, 'headers' => $headers, 'body' => $body);
			if($path === '/v1/oauth2/token'){
				return array(200, json_encode(array('access_token' => 'token-1')));
			}
			foreach($this->routes as $pattern => $answer){
				if(preg_match('#^'.$pattern.'$#', $method.' '.$path) === 1){
					return array($answer[0], json_encode($answer[1]));
				}
			}
			return array(404, json_encode(array('name' => 'RESOURCE_NOT_FOUND', 'message' => 'Not found')));
		});
		$this->paypal = new PouchPayPalPayments($this->config);
	}

	protected function tearDown(): void{
		PoochHttp::fake(null);
	}

	//2 × $25 + $5 shipping = $55, paid with PayPal
	private function order(array $overrides = array(), ?string $gift_card_hash = null): array{
		$product = $this->product(array('price_cents' => 2500, 'inventory' => 5, 'sku' => 'TOTE-'.bin2hex(random_bytes(3))) + $overrides);
		$items = array($product => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, 'paypal', null, null, $gift_card_hash);
		return $this->reload($placed['id']) + array('product_id' => $product);
	}

	private function reload(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function sent(string $method, string $path): array{
		foreach(array_reverse($this->requests) as $request){
			if($request['method'] === $method && $request['path'] === $path){
				return $request;
			}
		}
		$this->fail('No '.$method.' '.$path);
	}

	private function created(string $id = 'PPORDER1'): array{
		return array(201, array('id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'links' => array(
			array('rel' => 'self', 'href' => 'https://api-m.sandbox.paypal.com/v2/checkout/orders/'.$id),
			array('rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token='.$id),
		)));
	}

	private function capturedOrder(array $order, string $status = 'COMPLETED', string $value = '55.00'): array{
		return array('id' => 'PPORDER1', 'status' => 'COMPLETED', 'purchase_units' => array(array('custom_id' => (string)$order['id'], 'payments' => array('captures' => array(
			array('id' => 'CAPTURE1', 'status' => $status, 'custom_id' => (string)$order['id'], 'amount' => array('currency_code' => 'USD', 'value' => $value)),
		)))));
	}

	private function startPayment(array $order): array{
		$this->routes['POST /v2/checkout/orders'] = $this->created();
		PouchPayments::start($this->db, $this->paypal, $order, PouchSettings::DEFAULTS);
		return $this->reload($order['id']) + array('product_id' => $order['product_id']);
	}

	public function testStartSendsTheOrderToPayPalAndComesBackToPouch(): void{
		$this->assertFalse((new PouchPayPalPayments(array()))->isConfigured());
		$this->assertTrue($this->paypal->isConfigured());
		$order = $this->order();
		$this->routes['POST /v2/checkout/orders'] = $this->created();
		$url = PouchPayments::start($this->db, $this->paypal, $order, PouchSettings::DEFAULTS);
		$this->assertSame('https://www.sandbox.paypal.com/checkoutnow?token=PPORDER1', $url);

		$request = $this->sent('POST', '/v2/checkout/orders');
		$this->assertStringStartsWith('https://api-m.sandbox.paypal.com/', $request['url']);
		$this->assertSame('Bearer token-1', $request['headers']['Authorization']);
		$this->assertStringStartsWith('pouch-order-'.$order['id'].'-', $request['headers']['PayPal-Request-Id']);
		$body = json_decode($request['body'], true);
		$unit = $body['purchase_units'][0];
		$this->assertSame('CAPTURE', $body['intent']);
		$this->assertSame((string)$order['id'], $unit['custom_id']);
		$this->assertSame(array('currency_code' => 'USD', 'value' => '55.00'), array_intersect_key($unit['amount'], array('currency_code' => 1, 'value' => 1)));
		$this->assertSame('50.00', $unit['amount']['breakdown']['item_total']['value']);
		$this->assertSame('5.00', $unit['amount']['breakdown']['shipping']['value']);
		$this->assertSame('2', $unit['items'][0]['quantity']);
		$this->assertSame('25.00', $unit['items'][0]['unit_amount']['value']);
		$context = $body['payment_source']['paypal']['experience_context'];
		$this->assertSame('NO_SHIPPING', $context['shipping_preference']);
		$this->assertStringEndsWith('/payments/complete/paypal?order='.$order['access_token'], $context['return_url']);
		$this->assertStringEndsWith('/orders/'.$order['access_token'], $context['cancel_url']);

		$order = $this->reload($order['id']);
		$this->assertSame('PPORDER1', $order['payment_reference']);
		$this->assertNotNull($order['payment_started_at']);

		//Back from the order page while the same PayPal order is still open: it's reused
		$this->routes['GET /v2/checkout/orders/PPORDER1'] = array(200, array('id' => 'PPORDER1', 'status' => 'PAYER_ACTION_REQUIRED',
			'purchase_units' => array(array('amount' => array('currency_code' => 'USD', 'value' => '55.00'))), 'links' => $this->created()[1]['links']));
		$this->routes['POST /v2/checkout/orders'] = $this->created('PPORDER2');
		$this->assertSame($url, PouchPayments::start($this->db, $this->paypal, $order, PouchSettings::DEFAULTS));
		//A different amount gets a new PayPal order
		$this->routes['GET /v2/checkout/orders/PPORDER1'][1]['purchase_units'][0]['amount']['value'] = '60.00';
		PouchPayments::start($this->db, $this->paypal, $order, PouchSettings::DEFAULTS);
		$this->assertSame('PPORDER2', $this->reload($order['id'])['payment_reference']);
	}

	public function testANameOrSkuOfZeroIsKept(): void{
		$order = $this->order(array('name' => '0'));
		$this->db->where('order_id', $order['id']);
		$this->db->update('order_items', array('sku' => '0'));
		$this->routes['POST /v2/checkout/orders'] = $this->created();
		PouchPayments::start($this->db, $this->paypal, $order, PouchSettings::DEFAULTS);
		$item = json_decode($this->sent('POST', '/v2/checkout/orders')['body'], true)['purchase_units'][0]['items'][0];
		$this->assertSame('0', $item['name'], 'PayPal refuses items without a name');
		$this->assertSame('0', $item['sku']);
	}

	public function testAGiftCardPaymentSendsOneAmount(): void{
		list($card_id) = PouchGiftCards::issue($this->db, 2000, 'USD', 'friend@example.com', null, 'admin', null);
		$order = $this->order(array(), PouchGiftCards::findById($this->db, $card_id)['code_hash']);
		$this->startPayment($order);
		$unit = json_decode($this->sent('POST', '/v2/checkout/orders')['body'], true)['purchase_units'][0];
		$this->assertSame('35.00', $unit['amount']['value']);
		$this->assertArrayNotHasKey('breakdown', $unit['amount']);
		$this->assertArrayNotHasKey('items', $unit);
	}

	public function testReturningFromPayPalTakesThePayment(): void{
		$order = $this->startPayment($this->order());
		$this->assertSame(3, $this->inventory($order['product_id']), 'the order holds its stock');
		$this->routes['POST /v2/checkout/orders/PPORDER1/capture'] = array(201, $this->capturedOrder($order));

		//Only the order's own attempt
		$this->assertSame(array(null, null), PouchPayments::complete($this->db, $this->paypal, $order, 'SOMEOTHER'));
		$this->assertCount(0, array_filter($this->requests, function($r){ return str_ends_with($r['path'], '/capture'); }));

		$this->assertSame(array('paid', (int)$order['id']), PouchPayments::complete($this->db, $this->paypal, $order, 'PPORDER1'));
		$this->assertSame('pouch-capture-PPORDER1', $this->sent('POST', '/v2/checkout/orders/PPORDER1/capture')['headers']['PayPal-Request-Id']);
		$paid = $this->reload($order['id']);
		$this->assertSame('paid', $paid['status']);
		$this->assertSame('CAPTURE1', $paid['payment_reference']);
		$this->assertSame('https://www.sandbox.paypal.com/activity/payment/CAPTURE1', $this->paypal->dashboardUrl('CAPTURE1'));

		//Coming back twice, or the webhook for the same capture, changes nothing
		$this->assertSame(array(null, null), PouchPayments::complete($this->db, $this->paypal, $paid, 'PPORDER1'));
		$this->assertNull(PouchPayments::handle($this->db, $this->paypal, array('type' => 'paid', 'order_id' => $order['id'], 'reference' => 'PPORDER1', 'payment_reference' => 'CAPTURE1', 'amount_cents' => 5500, 'currency' => 'USD')));
		$this->db->where('order_id', $order['id']);
		$this->db->where('message', '%CAPTURE1%', 'LIKE');
		$this->assertSame(1, (int)$this->db->getValue('order_events', 'COUNT(*)'));
	}

	public function testADeclinedOrPendingCaptureLeavesTheOrderUnpaid(): void{
		$order = $this->startPayment($this->order());
		$this->routes['POST /v2/checkout/orders/PPORDER1/capture'] = array(422, array('name' => 'UNPROCESSABLE_ENTITY', 'details' => array(array('issue' => 'INSTRUMENT_DECLINED'))));
		$this->assertSame(array('failed', null), PouchPayments::complete($this->db, $this->paypal, $order, 'PPORDER1'));
		$this->assertSame('pending', $this->reload($order['id'])['status']);
		$this->assertStringContainsString('didn\'t go through in PayPal', PouchOrders::events($this->db, $order['id'])[0]['message']);

		$this->routes['POST /v2/checkout/orders/PPORDER1/capture'] = array(201, $this->capturedOrder($order, 'PENDING'));
		$this->assertSame(array('pending', null), PouchPayments::complete($this->db, $this->paypal, $order, 'PPORDER1'));
		$this->assertSame('pending', $this->reload($order['id'])['status']);

		//A capture for a different amount isn't counted as paying the order
		$this->routes['POST /v2/checkout/orders/PPORDER1/capture'] = array(201, $this->capturedOrder($order, 'COMPLETED', '1.00'));
		$this->assertSame(array('pending', null), PouchPayments::complete($this->db, $this->paypal, $order, 'PPORDER1'));
		$this->assertSame('pending', $this->reload($order['id'])['status']);

		$this->routes['POST /v2/checkout/orders/PPORDER1/capture'] = array(500, array('name' => 'INTERNAL_SERVER_ERROR', 'message' => 'Oops'));
		$this->expectException(PouchPaymentException::class);
		PouchPayments::complete($this->db, $this->paypal, $order, 'PPORDER1');
	}

	public function testWebhooksAreVerifiedByPayPalWithTheExactBytes(): void{
		$server = array('HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA', 'HTTP_PAYPAL_CERT_URL' => 'https://api.paypal.com/cert', 'HTTP_PAYPAL_TRANSMISSION_ID' => 't-1',
			'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig', 'HTTP_PAYPAL_TRANSMISSION_TIME' => '2026-12-13T10:00:00Z');
		//Spacing and escapes PHP wouldn't reproduce
		$payload = '{"id":"WH-EVT","event_type":"PAYMENT.CAPTURE.DENIED", "resource":{"id":"CAPTURE9","custom_id":"12","supplementary_data":{"related_ids":{"order_id":"PPORDER9"}},"note":"café \/ ok"}}';
		$this->routes['POST /v1/notifications/verify-webhook-signature'] = array(200, array('verification_status' => 'SUCCESS'));
		$this->assertSame(array('type' => 'failed', 'order_id' => 12, 'reference' => 'PPORDER9'), $this->paypal->readWebhook($payload, $server));
		$sent = $this->sent('POST', '/v1/notifications/verify-webhook-signature')['body'];
		$this->assertStringEndsWith(',"webhook_event":'.$payload.'}', $sent);
		$fields = json_decode($sent, true);
		$this->assertSame('WH-1', $fields['webhook_id']);
		$this->assertSame('t-1', $fields['transmission_id']);
		$this->assertSame('https://api.paypal.com/cert', $fields['cert_url']);

		$this->routes['POST /v1/notifications/verify-webhook-signature'] = array(200, array('verification_status' => 'FAILURE'));
		try{
			$this->paypal->readWebhook($payload, $server);
			$this->fail('A webhook PayPal doesn\'t vouch for is rejected');
		}catch(PouchPaymentException $e){
			$this->assertStringContainsString('didn\'t verify', $e->getMessage());
		}
		foreach(array(array($payload, array()), array('not json', $server), array('{"event_type":"X"}', $server)) as $case){
			try{
				$this->paypal->readWebhook($case[0], $case[1]);
				$this->fail('Rejected: '.$case[0]);
			}catch(PouchPaymentException $e){
				$this->assertStringContainsString('rejected', $e->getMessage());
			}
		}
	}

	public function testAnApprovalWebhookTakesThePaymentAndRefundsComeBack(): void{
		$order = $this->startPayment($this->order());
		$server = array('HTTP_PAYPAL_AUTH_ALGO' => 'a', 'HTTP_PAYPAL_CERT_URL' => 'c', 'HTTP_PAYPAL_TRANSMISSION_ID' => 'i', 'HTTP_PAYPAL_TRANSMISSION_SIG' => 's', 'HTTP_PAYPAL_TRANSMISSION_TIME' => 't');
		$this->routes['POST /v1/notifications/verify-webhook-signature'] = array(200, array('verification_status' => 'SUCCESS'));
		$this->routes['POST /v2/checkout/orders/PPORDER1/capture'] = array(201, $this->capturedOrder($order));

		//The shopper closed the tab after approving: the webhook takes the payment
		$approved = json_encode(array('event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => array('id' => 'PPORDER1', 'status' => 'APPROVED', 'purchase_units' => array(array('custom_id' => (string)$order['id'])))));
		$event = $this->paypal->readWebhook($approved, $server);
		$this->assertSame(array('type' => 'approved', 'order_id' => (int)$order['id'], 'reference' => 'PPORDER1'), $event);
		$this->assertSame((int)$order['id'], PouchPayments::handle($this->db, $this->paypal, $event));
		$this->assertSame('paid', $this->reload($order['id'])['status']);

		//Then PayPal's capture webhook arrives: already recorded
		$completed = json_encode(array('event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => array('id' => 'CAPTURE1', 'status' => 'COMPLETED', 'custom_id' => (string)$order['id'],
			'amount' => array('currency_code' => 'USD', 'value' => '55.00'), 'supplementary_data' => array('related_ids' => array('order_id' => 'PPORDER1')))));
		$event = $this->paypal->readWebhook($completed, $server);
		$this->assertSame(array('type' => 'paid', 'order_id' => (int)$order['id'], 'reference' => 'PPORDER1', 'payment_reference' => 'CAPTURE1', 'amount_cents' => 5500, 'currency' => 'USD'), $event);
		$this->assertNull(PouchPayments::handle($this->db, $this->paypal, $event));

		//A refund from Pouch's order page
		$paid = $this->reload($order['id']);
		$this->routes['GET /v2/payments/captures/CAPTURE1'] = array(200, array('id' => 'CAPTURE1', 'amount' => array('currency_code' => 'USD', 'value' => '55.00')));
		$this->routes['POST /v2/payments/captures/CAPTURE1/refund'] = array(201, array('id' => 'REFUND1', 'status' => 'COMPLETED'));
		list($clean, $errors) = PouchRefunds::validate($this->db, $paid, array('amount' => '10.00'));
		$this->assertSame(array(), $errors);
		list($refund_id, $error) = PouchRefunds::create($this->db, $paid, $clean, null, $this->paypal);
		$this->assertNull($error);
		$request = $this->sent('POST', '/v2/payments/captures/CAPTURE1/refund');
		$this->assertSame(array('amount' => array('currency_code' => 'USD', 'value' => '10.00')), json_decode($request['body'], true));
		$this->assertSame('pouch-refund-'.$refund_id, $request['headers']['PayPal-Request-Id']);
		$refund = PouchRefunds::forOrder($this->db, $order['id'])[0];
		$this->assertSame(array('paypal', 'succeeded', 'REFUND1'), array($refund['method'], $refund['status'], $refund['provider_reference']));

		//PayPal's webhook for that refund, then one made in PayPal itself
		$refunded = function($id, $total) use ($server){
			return $this->paypal->readWebhook(json_encode(array('event_type' => 'PAYMENT.CAPTURE.REFUNDED', 'resource' => array('id' => $id, 'status' => 'COMPLETED',
				'seller_payable_breakdown' => array('total_refunded_amount' => array('currency_code' => 'USD', 'value' => $total)),
				'links' => array(array('rel' => 'up', 'href' => 'https://api.sandbox.paypal.com/v2/payments/captures/CAPTURE1'))))), $server);
		};
		PouchPayments::handle($this->db, $this->paypal, $refunded('REFUND1', '10.00'));
		$this->assertSame(1000, (int)$this->reload($order['id'])['refunded_cents'], 'the same refund counts once');
		$event = $refunded('REFUND2', '25.00');
		$this->assertSame(array('type' => 'refunded', 'payment_reference' => 'CAPTURE1', 'refunded_cents' => 2500, 'reference' => 'REFUND2'), $event);
		PouchPayments::handle($this->db, $this->paypal, $event);
		$this->assertSame(2500, (int)$this->reload($order['id'])['refunded_cents']);
	}

	public function testTheJobCancelsAbandonedPaymentsAndTakesApprovedOnes(): void{
		PouchPayments::$extra = array();
		$abandoned = $this->startPayment($this->order());
		$approved = $this->order();
		$this->routes['POST /v2/checkout/orders'] = $this->created('PPORDER2');
		PouchPayments::start($this->db, $this->paypal, $approved, PouchSettings::DEFAULTS);
		$recent = $this->order();
		$this->routes['POST /v2/checkout/orders'] = $this->created('PPORDER3');
		PouchPayments::start($this->db, $this->paypal, $recent, PouchSettings::DEFAULTS);
		$this->db->rawQuery('UPDATE orders SET payment_started_at = ? WHERE id IN (?, ?)', array(date('Y-m-d H:i:s', time() - 25 * 3600), $abandoned['id'], $approved['id']));

		$this->routes['GET /v2/checkout/orders/PPORDER1'] = array(200, array('id' => 'PPORDER1', 'status' => 'PAYER_ACTION_REQUIRED'));
		$this->routes['GET /v2/checkout/orders/PPORDER2'] = array(200, array('id' => 'PPORDER2', 'status' => 'APPROVED'));
		$this->routes['POST /v2/checkout/orders/PPORDER2/capture'] = array(201, array('status' => 'COMPLETED', 'purchase_units' => array(array('payments' => array('captures' => array(
			array('id' => 'CAPTURE2', 'status' => 'COMPLETED', 'custom_id' => (string)$approved['id'], 'amount' => array('currency_code' => 'USD', 'value' => '55.00'))))))));

		$this->assertSame(array(), PouchPayments::checkStale($this->db, array()), 'nothing to ask without PayPal keys');
		$this->assertSame(array((int)$approved['id']), PouchPayments::checkStale($this->db, $this->config));
		$this->assertSame('cancelled', $this->reload($abandoned['id'])['status']);
		$this->assertSame(5, $this->inventory($abandoned['product_id']), 'the abandoned order\'s stock is back');
		$this->assertSame('paid', $this->reload($approved['id'])['status']);
		$this->assertSame('pending', $this->reload($recent['id'])['status'], 'started an hour ago: left alone');
		$this->assertCount(0, array_filter($this->requests, function($r){ return $r['path'] === '/v2/checkout/orders/PPORDER3'; }));
	}

	public function testAPaymentCheckThatFailsIsAskedAgainLater(): void{
		PouchPayments::$extra = array();
		$order = $this->startPayment($this->order());
		$this->db->rawQuery('UPDATE orders SET payment_started_at = ? WHERE id = ?', array(date('Y-m-d H:i:s', time() - 25 * 3600), $order['id']));
		$this->routes['GET /v2/checkout/orders/PPORDER1'] = array(500, array('name' => 'INTERNAL_SERVER_ERROR'));
		$this->assertSame(array(), PouchPayments::checkStale($this->db, $this->config));
		$this->assertSame('pending', $this->reload($order['id'])['status']);
		$this->assertGreaterThan(time() - 60, strtotime($this->reload($order['id'])['payment_started_at']), 'pushed back, so it can\'t hold up later orders');
	}

	public function testARefundAnswerWithoutAnIdIsTreatedAsNoAnswer(): void{
		$order = $this->order();
		PouchOrders::changeStatus($this->db, $order, 'paid', null, array(), null, array('payment_reference' => 'CAPTURE9'));
		$paid = $this->reload($order['id']);
		$this->routes['GET /v2/payments/captures/CAPTURE9'] = array(200, array('id' => 'CAPTURE9', 'amount' => array('currency_code' => 'USD', 'value' => '55.00')));
		$this->routes['POST /v2/payments/captures/CAPTURE9/refund'] = array(201, array());
		list($clean) = PouchRefunds::validate($this->db, $paid, array('amount' => '10.00'));
		list($refund_id, $error) = PouchRefunds::create($this->db, $paid, $clean, null, $this->paypal);
		$this->assertNull($error);
		$this->db->where('id', $refund_id);
		$refund = $this->db->getOne('refunds');
		$this->assertNull($refund['provider_reference']);
		$this->assertTrue(PouchRefunds::awaitingProvider($refund), 'so check_payments sends it again');
	}
}
