<?php
require_once __DIR__.'/DatabaseTestCase.php';

//A provider that pretends: every payment page is at https://pay.example/{reference}
final class FakePayments implements PouchPaymentProvider{
	public int $started = 0;

	public function id(): string{ return 'fake'; }
	public function name(): string{ return 'FakePay'; }
	public function isConfigured(): bool{ return true; }
	public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array{
		$this->started++;
		$reference = 'attempt_'.$this->started;
		return array('url' => 'https://pay.example/'.$reference, 'reference' => $reference);
	}
	public function readWebhook(string $payload, array $server): ?array{ return json_decode($payload, true); }
	public function dashboardUrl(string $payment_reference): ?string{ return null; }
}

//Answers Stripe API calls without a network, and remembers them
final class FakeStripeHttp implements \Stripe\HttpClient\ClientInterface{
	public array $requests = array();
	public array $responses = array();

	public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null){
		$this->requests[] = array('method' => $method, 'url' => $absUrl, 'params' => $params, 'headers' => $headers);
		return array(json_encode(array_shift($this->responses)), 200, array());
	}
}

final class PaymentsTest extends DatabaseTestCase{
	private FakePayments $fake;
	private array $config = array('stripe_secret_key' => 'sk_test_123', 'stripe_webhook_secret' => 'whsec_test');

	protected function setUp(): void{
		parent::setUp();
		$this->fake = new FakePayments();
		PouchPayments::$extra = array('fake' => $this->fake);
	}

	protected function tearDown(): void{
		PouchPayments::$extra = array();
		\Stripe\ApiRequestor::setHttpClient(null);
	}

	private function order(int $price = 2500, string $method = 'fake'): array{
		$product = $this->product(array('price_cents' => $price, 'inventory' => 5));
		$cart = array($product => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($cart), $this->customer(), PouchSettings::DEFAULTS, $method);
		$this->db->where('id', $placed['id']);
		return $this->db->getOne('orders') + array('product_id' => $product);
	}

	private function reload(array $order): array{
		$this->db->where('id', $order['id']);
		return $this->db->getOne('orders');
	}

	private function paid(array $order, array $overrides = array()): array{
		return array_merge(array('type' => 'paid', 'order_id' => $order['id'], 'reference' => 'attempt_1', 'payment_reference' => 'pay_1',
			'amount_cents' => (int)$order['total_cents'], 'currency' => $order['currency']), $overrides);
	}

	public function testOnlyProvidersWithKeysCanBeUsed(): void{
		$this->assertSame(array('stripe' => 'Stripe', 'fake' => 'FakePay'), PouchPayments::available($this->config));
		$this->assertSame(array('fake' => 'FakePay'), PouchPayments::available(array()));
		$this->assertNull(PouchPayments::choose(array('payment_providers' => ''), $this->config));
		$this->assertNull(PouchPayments::choose(array('payment_providers' => 'stripe'), array()), 'Stripe without keys falls back to manual');
		$this->assertSame('stripe', PouchPayments::choose(array('payment_providers' => 'stripe'), $this->config)->id());

		list($clean, $errors) = PouchSettings::validate(array('payment_providers' => array('stripe')) + $this->validSettings(), array());
		$this->assertArrayHasKey('payment_providers', $errors);
		list($clean, $errors) = PouchSettings::validate(array('payment_providers' => array('stripe')) + $this->validSettings(), array('stripe' => 'Stripe'));
		$this->assertSame(array(), $errors);
		$this->assertSame('stripe', $clean['payment_providers']);
		list($clean, $errors) = PouchSettings::validate($this->validSettings(), array('stripe' => 'Stripe'));
		$this->assertSame('', $clean['payment_providers'], 'none ticked: manual payment');
	}

	public function testCheckoutOffersEachProviderThatIsOn(): void{
		$settings = array('payment_providers' => 'fake,stripe,nope');
		$this->assertSame(array('fake', 'stripe'), array_keys(PouchPayments::enabled($settings, $this->config)));
		$this->assertSame(array('fake'), array_keys(PouchPayments::enabled($settings, array())), 'only ones with keys');
		$this->assertSame('stripe', PouchPayments::choose($settings, $this->config, 'stripe')->id());
		$this->assertSame('fake', PouchPayments::choose($settings, $this->config, 'paypal')->id(), 'one that is off falls back to the first');
		$this->assertSame('fake', PouchPayments::choose($settings, $this->config)->id());
	}

	private function validSettings(): array{
		return array('store_name' => 'S', 'currency' => 'USD', 'payment_instructions' => 'Pay us');
	}

	public function testPaymentMarksTheOrderPaidOnce(): void{
		$order = $this->order();
		$this->assertSame('https://pay.example/attempt_1', PouchPayments::start($this->db, $this->fake, $order, PouchSettings::DEFAULTS));
		$order = $this->reload($order);
		$this->assertSame('attempt_1', $order['payment_reference']);

		$this->assertSame((int)$order['id'], PouchPayments::handle($this->db, $this->fake, $this->paid($order)));
		$order = $this->reload($order);
		$this->assertSame('paid', $order['status']);
		$this->assertNotNull($order['paid_at']);
		$this->assertSame('pay_1', $order['payment_reference']);

		//Webhooks can arrive more than once
		$this->assertNull(PouchPayments::handle($this->db, $this->fake, $this->paid($order)));
		$messages = array_column(PouchOrders::events($this->db, $order['id']), 'message');
		$this->assertContains('Paid with FakePay (pay_1).', $messages);
		$this->assertCount(2, $messages, 'placed + paid, and nothing for the repeat');

		//A second, different payment for the same order is flagged for a refund
		PouchPayments::handle($this->db, $this->fake, $this->paid($order, array('payment_reference' => 'pay_2')));
		$messages = array_column(PouchOrders::events($this->db, $order['id']), 'message');
		$this->assertCount(3, $messages);
		$this->assertStringContainsString('(pay_2), but the order was already paid. Refund it in FakePay', implode("\n", $messages));
	}

	public function testWrongAmountDoesNotMarkPaid(): void{
		$order = $this->order();
		PouchPayments::start($this->db, $this->fake, $order, PouchSettings::DEFAULTS);
		$this->assertNull(PouchPayments::handle($this->db, $this->fake, $this->paid($order, array('amount_cents' => 100))));
		$this->assertSame('pending', $this->reload($order)['status']);
		$this->assertNull(PouchPayments::handle($this->db, $this->fake, $this->paid($order, array('currency' => 'EUR'))));
		$this->assertSame('pending', $this->reload($order)['status']);
	}

	public function testEventsForOtherProvidersOrOrdersAreIgnored(): void{
		$manual = $this->order(2500, 'manual');
		$this->assertNull(PouchPayments::handle($this->db, $this->fake, $this->paid($manual)));
		$this->assertSame('pending', $this->reload($manual)['status']);
		$this->assertNull(PouchPayments::handle($this->db, $this->fake, array('order_id' => 999999) + $this->paid($manual)));
	}

	public function testAbandonedPaymentCancelsTheOrderAndRestocks(): void{
		$order = $this->order();
		$this->assertSame(3, $this->inventory($order['product_id']));
		PouchPayments::start($this->db, $this->fake, $order, PouchSettings::DEFAULTS);
		PouchPayments::start($this->db, $this->fake, $this->reload($order), PouchSettings::DEFAULTS);

		//The first attempt expiring doesn't matter: the shopper started a new one
		PouchPayments::handle($this->db, $this->fake, array('type' => 'expired', 'reference' => 'attempt_1') + $this->paid($order));
		$this->assertSame('pending', $this->reload($order)['status']);

		PouchPayments::handle($this->db, $this->fake, array('type' => 'expired', 'reference' => 'attempt_2') + $this->paid($order));
		$this->assertSame('cancelled', $this->reload($order)['status']);
		$this->assertSame(5, $this->inventory($order['product_id']));
	}

	public function testFreeOrdersUseManualPayment(): void{
		//Free and nothing to ship (a free item that ships still pays for postage)
		$product = $this->product(array('price_cents' => 0, 'is_digital' => 1, 'track_inventory' => 0));
		$cart = array($product => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($cart), $this->customer(), PouchSettings::DEFAULTS, 'fake');
		$this->assertSame('manual', $this->reload($placed)['payment_method']);
	}

	public function testStripeCheckoutSessionMatchesTheOrder(): void{
		$http = new FakeStripeHttp();
		\Stripe\ApiRequestor::setHttpClient($http);
		$http->responses[] = array('id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1', 'amount_total' => 5500, 'status' => 'open');
		$order = $this->order();
		$this->assertSame(5500, (int)$order['total_cents'], '2 × $25 + $5 shipping');

		$stripe = new PouchStripePayments($this->config);
		$url = PouchPayments::start($this->db, $stripe, $order, PouchSettings::DEFAULTS);
		$this->assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $url);
		$this->assertSame('cs_test_1', $this->reload($order)['payment_reference']);

		$request = $http->requests[0];
		$this->assertSame('post', strtolower($request['method']));
		$this->assertStringEndsWith('/v1/checkout/sessions', $request['url']);
		$p = $request['params'];
		$this->assertSame('payment', $p['mode']);
		$this->assertSame((string)$order['id'], $p['client_reference_id']);
		$this->assertSame('shopper@example.com', $p['customer_email']);
		$this->assertSame(2500, $p['line_items'][0]['price_data']['unit_amount']);
		$this->assertSame(2, $p['line_items'][0]['quantity']);
		$this->assertSame('usd', $p['line_items'][0]['price_data']['currency']);
		$this->assertSame('Shipping (Standard)', $p['line_items'][1]['price_data']['product_data']['name']);
		$this->assertSame(500, $p['line_items'][1]['price_data']['unit_amount']);
		$this->assertStringEndsWith('/orders/'.$order['access_token'].'?payment=done', $p['success_url']);

		//Paying again reuses the open session instead of making another
		$http->responses[] = array('id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1', 'amount_total' => 5500, 'status' => 'open');
		$this->assertSame($url, PouchPayments::start($this->db, $stripe, $this->reload($order), PouchSettings::DEFAULTS));
		$this->assertCount(2, $http->requests);
		$this->assertSame('get', strtolower($http->requests[1]['method']));
	}

	public function testStripeRefundsAndDashboardRefunds(): void{
		$http = new FakeStripeHttp();
		\Stripe\ApiRequestor::setHttpClient($http);
		$stripe = new PouchStripePayments($this->config);
		$http->responses[] = array('id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 700);
		$this->assertSame(array('reference' => 're_1', 'status' => 'succeeded'), $stripe->refund('pi_123', 700, 'pouch-refund-9'));
		$request = $http->requests[0];
		$this->assertStringEndsWith('/v1/refunds', $request['url']);
		$this->assertSame(array('payment_intent' => 'pi_123', 'amount' => 700), $request['params']);
		$this->assertContains('Idempotency-Key: pouch-refund-9', $request['headers']);

		$http->responses[] = array('id' => 're_2', 'object' => 'refund', 'status' => 'pending');
		$this->assertSame('pending', $stripe->refund('pi_123', 100, 'k2')['status']);
		$http->responses[] = array('id' => 're_3', 'object' => 'refund', 'status' => 'failed');
		try{
			$stripe->refund('pi_123', 100, 'k3');
			$this->fail('a failed refund throws');
		}catch(PouchPaymentException $e){
			$this->assertStringContainsString('failed', $e->getMessage());
		}
		$this->expectException(PouchPaymentException::class);
		$stripe->refund('cs_test_1', 100, 'k4');
	}

	public function testStripeChargeRefundedWebhookIsRead(): void{
		$stripe = new PouchStripePayments($this->config);
		$payload = json_encode(array('id' => 'evt_2', 'object' => 'event', 'type' => 'charge.refunded', 'data' => array('object' => array(
			'id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_123', 'amount_refunded' => 1200, 'currency' => 'usd',
		))));
		$this->assertSame(array('type' => 'refunded', 'payment_reference' => 'pi_123', 'refunded_cents' => 1200, 'reference' => null),
			$stripe->readWebhook($payload, $this->signed($payload)));

		//Handling it records the refund on the matching order
		$order = $this->order(2500, 'stripe');
		$this->db->where('id', $order['id']);
		$this->db->update('orders', array('payment_reference' => 'pi_123', 'status' => 'paid', 'paid_at' => date('Y-m-d H:i:s')));
		PouchPayments::handle($this->db, $stripe, $stripe->readWebhook($payload, $this->signed($payload)));
		$this->assertSame(1200, (int)$this->reload($order)['refunded_cents']);
		PouchPayments::handle($this->db, $stripe, $stripe->readWebhook($payload, $this->signed($payload)));
		$this->assertSame(1200, (int)$this->reload($order)['refunded_cents'], 'the same webhook again changes nothing');
	}

	private function paidWithStripe(): array{
		$order = $this->order(2500, 'stripe');
		$this->db->where('id', $order['id']);
		$this->db->update('orders', array('payment_reference' => 'pi_123', 'status' => 'paid', 'paid_at' => date('Y-m-d H:i:s')));
		return $this->reload($order);
	}

	public function testStripeDisputesPauseAndStopAccess(): void{
		$http = new FakeStripeHttp();
		\Stripe\ApiRequestor::setHttpClient($http);
		$stripe = new PouchStripePayments($this->config);
		$order = $this->paidWithStripe();
		//The event's own status is always an old one: what Stripe says now counts
		$payload = json_encode(array('id' => 'evt_3', 'object' => 'event', 'type' => 'charge.dispute.updated', 'data' => array('object' => array(
			'id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_123', 'status' => 'needs_response',
		))));
		$now = function(array $statuses) use ($http, $stripe, $payload, $order){
			$http->responses[] = array('object' => 'list', 'url' => '/v1/disputes', 'has_more' => false, 'data' => array_map(function($status){
				return array('id' => 'dp_'.$status, 'object' => 'dispute', 'status' => $status);
			}, $statuses));
			$this->assertNull(PouchPayments::handle($this->db, $stripe, $stripe->readWebhook($payload, $this->signed($payload))));
			$reloaded = $this->reload($order);
			return array($reloaded['dispute_status'], PouchDownloads::accessProblem($reloaded) === null);
		};
		$events = count(PouchOrders::events($this->db, $order['id']));
		$this->assertSame(array('open', false), $now(array('needs_response')));
		$this->assertSame(array('open', false), $now(array('under_review')));
		$this->assertCount($events + 1, PouchOrders::events($this->db, $order['id']), 'the timeline says it once');
		$this->assertSame(array('won', true), $now(array('won')));
		$this->assertSame(array('open', false), $now(array('won', 'warning_needs_response')));
		$this->assertSame(array('lost', false), $now(array('lost', 'needs_response')));
		$this->assertSame(array('won', true), $now(array('warning_closed')));
		$this->assertStringContainsString('payment_intent', json_encode($http->requests[0]['params']).$http->requests[0]['url']);

		//Not the store's payment
		$this->assertNull(PouchPayments::handle($this->db, $stripe, array('type' => 'disputed', 'payment_reference' => 'pi_other', 'status' => 'lost')));
		$this->assertSame('won', $this->reload($order)['dispute_status']);

		//Without an answer from Stripe, the webhook is asked for again
		$http->responses[] = array('object' => 'list', 'url' => '/v1/disputes', 'has_more' => false, 'data' => array());
		$this->expectException(PouchPaymentUnknownException::class);
		$stripe->readWebhook($payload, $this->signed($payload));
	}

	public function testAStripeRefundThatFailsLaterStopsCounting(): void{
		$stripe = new PouchStripePayments($this->config);
		$order = $this->paidWithStripe();
		$total = (int)$order['total_cents'];
		PouchPayments::handle($this->db, $stripe, array('type' => 'refunded', 'payment_reference' => 'pi_123', 'refunded_cents' => $total, 'reference' => null));
		$this->assertNotNull(PouchDownloads::accessProblem($this->reload($order)));
		$payload = json_encode(array('id' => 'evt_4', 'object' => 'event', 'type' => 'refund.failed', 'data' => array('object' => array(
			'id' => 're_9', 'object' => 'refund', 'payment_intent' => 'pi_123', 'status' => 'failed', 'amount' => $total,
		))));
		$event = $stripe->readWebhook($payload, $this->signed($payload));
		PouchPayments::handle($this->db, $stripe, $event);
		$events = count(PouchOrders::events($this->db, $order['id']));
		PouchPayments::handle($this->db, $stripe, $event);
		$this->assertSame(0, (int)$this->reload($order)['refunded_cents']);
		$this->assertNull(PouchDownloads::accessProblem($this->reload($order)));
		$this->assertCount($events, PouchOrders::events($this->db, $order['id']), 'once');
	}

	public function testStripeRefusesToChargeADifferentAmount(): void{
		$http = new FakeStripeHttp();
		\Stripe\ApiRequestor::setHttpClient($http);
		$http->responses[] = array('id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/x', 'amount_total' => 1, 'status' => 'open');
		$this->expectException(PouchPaymentException::class);
		PouchPayments::start($this->db, new PouchStripePayments($this->config), $this->order(), PouchSettings::DEFAULTS);
	}

	private function signed(string $payload, string $secret = 'whsec_test'): array{
		$t = time();
		return array('HTTP_STRIPE_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, $secret));
	}

	private function stripeEvent(string $type, array $session): string{
		return json_encode(array('id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => array('object' => array_merge(
			array('id' => 'cs_test_1', 'object' => 'checkout.session', 'client_reference_id' => '42', 'payment_status' => 'paid', 'payment_intent' => 'pi_123', 'amount_total' => 5500, 'currency' => 'usd'),
			$session
		))));
	}

	public function testStripeWebhooksAreVerifiedAndRead(): void{
		$stripe = new PouchStripePayments($this->config);
		$payload = $this->stripeEvent('checkout.session.completed', array());
		$this->assertSame(array('type' => 'paid', 'order_id' => 42, 'reference' => 'cs_test_1', 'payment_reference' => 'pi_123', 'amount_cents' => 5500, 'currency' => 'USD'),
			$stripe->readWebhook($payload, $this->signed($payload)));

		//Still waiting for the money (a bank debit, say)
		$payload = $this->stripeEvent('checkout.session.completed', array('payment_status' => 'unpaid'));
		$this->assertNull($stripe->readWebhook($payload, $this->signed($payload)));
		$payload = $this->stripeEvent('checkout.session.expired', array('payment_status' => 'unpaid'));
		$this->assertSame('expired', $stripe->readWebhook($payload, $this->signed($payload))['type']);
		$payload = $this->stripeEvent('customer.created', array());
		$this->assertNull($stripe->readWebhook($payload, $this->signed($payload)));

		$this->assertSame('https://dashboard.stripe.com/test/payments/pi_123', $stripe->dashboardUrl('pi_123'));

		$this->expectException(PouchPaymentException::class);
		$stripe->readWebhook($payload, $this->signed($payload, 'whsec_wrong'));
	}
}
