<?php
require_once __DIR__.'/DatabaseTestCase.php';

//Payment providers added by plugins (tests/fixtures/plugins/demo-pay)
final class PaymentPluginsTest extends DatabaseTestCase{
	private $dir;
	private $error_log;

	protected function setUp(): void{
		parent::setUp();
		$this->dir = PouchPlugins::$dir;
		PouchPlugins::$dir = ROOT.'/tests/fixtures/plugins';
		PouchPlugins::forget();
		PouchPayments::$db = $this->db;
		PouchPayments::$extra = array();
		require_once ROOT.'/tests/fixtures/plugins/demo-pay/plugin.php';
		PouchTestDemoPayPlugin::$offer_reserved = false;
		PouchTestDemoPayProvider::$refunds = array();
		$this->error_log = ini_set('error_log', '/dev/null');
	}

	protected function tearDown(): void{
		PouchPlugins::$dir = $this->dir;
		PouchPlugins::forget();
		PouchPayments::$db = null;
		ini_set('error_log', (string)$this->error_log);
		parent::tearDown();
	}

	private function turnOn(string $secret = 'a-signing-secret'): void{
		PouchPlugins::saveSettings($this->db, 'demo-pay', array('secret' => $secret));
		PouchPlugins::setEnabled($this->db, 'demo-pay', true);
	}

	private function order(): array{
		$items = array($this->product(array('price_cents' => 2500)) => 1);
		$settings = array('payment_providers' => 'demopay') + PouchSettings::DEFAULTS;
		$provider = PouchPayments::choose($settings, array());
		$this->assertNotNull($provider);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), $settings, $provider->id());
		$this->db->where('id', $placed['id']);
		return $this->db->getOne('orders');
	}

	private function webhook(array $event, string $secret = 'a-signing-secret'): ?array{
		$payload = json_encode($event);
		return PouchPayments::provider('demopay', array())->readWebhook($payload, array('HTTP_X_DEMO_SIGNATURE' => hash_hmac('sha256', $payload, $secret)));
	}

	public function testAProviderIsOfferedOnlyWhileItsPluginIsOn(): void{
		$this->assertNotContains('demopay', PouchPayments::all(array()));
		$this->assertNull(PouchPayments::provider('demopay', array()));

		$this->turnOn();
		$this->assertSame(array('stripe', 'paypal', 'demopay'), PouchPayments::all(array()));
		$this->assertSame('demo-pay', PouchPayments::pluginOf('demopay', array()));
		$this->assertNull(PouchPayments::pluginOf('stripe', array()));
		$this->assertSame(array('demopay' => 'Demo Pay'), PouchPayments::available(array()));
		$this->assertSame(array('demopay'), array_keys(PouchPayments::enabled(array('payment_providers' => 'demopay,stripe'), array())));

		PouchPlugins::setEnabled($this->db, 'demo-pay', false);
		$this->assertSame(array(), PouchPayments::enabled(array('payment_providers' => 'demopay'), array()), 'checkout stops offering it');
	}

	public function testProvidersCantTakeAnIdPouchUses(): void{
		PouchTestDemoPayPlugin::$offer_reserved = true;
		$this->turnOn();
		$this->assertInstanceOf(PouchStripePayments::class, PouchPayments::provider('stripe', array()), 'Stripe stays Stripe');
		$this->assertSame(array('demopay'), array_keys(PouchPlugins::paymentProviders($this->db, array())));
	}

	public function testAShopperPaysAndIsRefundedThroughThePlugin(): void{
		$this->turnOn();
		$order = $this->order();
		$this->assertSame('demopay', $order['payment_method']);
		$this->assertTrue(PouchPayments::canPay($order, array()));
		$url = PouchPayments::start($this->db, PouchPayments::provider('demopay', array()), $order, PouchSettings::DEFAULTS);
		$this->assertSame('https://pay.example.com/dp_'.$order['id'], $url);

		try{
			$this->webhook(array('type' => 'paid'), 'the-wrong-secret');
			$this->fail('an unsigned webhook is refused');
		}catch(PouchPaymentException $e){
			$this->assertStringContainsString('bad signature', $e->getMessage());
		}
		$event = $this->webhook(array('type' => 'paid', 'order_id' => $order['id'], 'reference' => 'dp_'.$order['id'], 'payment' => 'pay_1', 'amount_cents' => 2500 + (int)$order['shipping_cents'] + (int)$order['tax_cents'], 'currency' => $order['currency']));
		$this->assertSame((int)$order['id'], PouchPayments::handle($this->db, PouchPayments::provider('demopay', array()), $event));
		$this->db->where('id', $order['id']);
		$paid = $this->db->getOne('orders');
		$this->assertSame('paid', $paid['status']);
		$this->assertSame('pay_1', $paid['payment_reference']);

		$provider = PouchPayments::forOrder($paid, array());
		$this->assertInstanceOf(PouchRefundingProvider::class, $provider);
		list($clean) = PouchRefunds::validate($this->db, $paid, array('amount' => '5.00'));
		list($refund_id, $error) = PouchRefunds::create($this->db, $paid, $clean, null, $provider);
		$this->assertNull($error);
		$this->assertSame(array(array('pay_1', 500, 'pouch-refund-'.$refund_id)), PouchTestDemoPayProvider::$refunds);
		$this->db->where('id', $refund_id);
		$this->assertSame('succeeded', $this->db->getValue('refunds', 'status'));
	}

	public function testAShopperComesBackWithoutTheProvidersReference(): void{
		$provider = new class implements PouchPaymentProvider, PouchCapturingProvider{
			public array $captured = array();
			public function id(): string{ return 'backpay'; }
			public function name(): string{ return 'Back Pay'; }
			public function isConfigured(): bool{ return true; }
			public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array{
				return array('url' => 'https://pay.example.com/', 'reference' => 'attempt-'.$order['id']);
			}
			public function readWebhook(string $payload, array $server): ?array{ return null; }
			public function dashboardUrl(string $payment_reference): ?string{ return null; }
			public function capture(string $reference): ?array{
				$this->captured[] = $reference;
				return null;
			}
			public function check(string $reference): ?array{ return null; }
		};
		PouchPayments::$extra = array('backpay' => $provider);
		$items = array($this->product(array('price_cents' => 2500)) => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, 'backpay');
		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		PouchPayments::start($this->db, $provider, $order, PouchSettings::DEFAULTS);
		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');

		$this->assertSame(array('pending', null), PouchPayments::complete($this->db, $provider, $order, ''));
		$this->assertSame(array('attempt-'.$order['id']), $provider->captured, 'the order\'s latest attempt');
		$this->assertSame(array(null, null), PouchPayments::complete($this->db, $provider, $order, 'an-older-attempt'));
		$this->assertCount(1, $provider->captured);
		PouchPayments::$extra = array();
	}

	public function testAPluginThatFailsDoesntBreakCheckout(): void{
		$this->turnOn('');
		$this->assertSame(array(), PouchPayments::available(array()), 'not set up');
		$this->assertNull(PouchPayments::choose(array('payment_providers' => 'demopay'), array()), 'manual payment');
	}
}
