<?php
//A payment provider plugin for Pouch's tests (tests/Integration/PaymentPluginsTest.php)
final class PouchTestDemoPayPlugin extends PouchPlugin{
	//Also offer a provider with an id Pouch keeps for itself, to check it's left out
	public static $offer_reserved = false;

	public function settingsFields(){
		return array(
			'secret' => array('label' => 'Signing secret', 'type' => 'secret', 'required' => true, 'min' => 8),
		);
	}

	public function paymentProviders(PouchPluginContext $context){
		$providers = array(new PouchTestDemoPayProvider((string)$this->setting('secret')));
		if(self::$offer_reserved){
			$providers[] = new PouchTestDemoPayProvider('x', 'stripe');
		}
		return $providers;
	}
}

final class PouchTestDemoPayProvider implements PouchPaymentProvider, PouchRefundingProvider{
	public static $refunds = array();
	public static $refund_status = 'succeeded';

	public function __construct(private string $secret, private string $id = 'demopay'){
	}

	public function id(): string{ return $this->id; }
	public function name(): string{ return 'Demo Pay'; }
	public function isConfigured(): bool{ return $this->secret !== ''; }

	public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array{
		$reference = 'dp_'.$order['id'];
		return array('url' => 'https://pay.example.com/'.$reference, 'reference' => $reference);
	}

	//Signed with HMAC-SHA256 of the body in X-Demo-Signature
	public function readWebhook(string $payload, array $server): ?array{
		if(!hash_equals(hash_hmac('sha256', $payload, $this->secret), (string)($server['HTTP_X_DEMO_SIGNATURE'] ?? ''))){
			throw new PouchPaymentException('Demo Pay webhook rejected: bad signature.');
		}
		$event = json_decode($payload, true);
		if(($event['type'] ?? '') !== 'paid'){
			return null;
		}
		return array('type' => 'paid', 'order_id' => (int)$event['order_id'], 'reference' => (string)$event['reference'],
			'payment_reference' => (string)$event['payment'], 'amount_cents' => (int)$event['amount_cents'], 'currency' => (string)$event['currency']);
	}

	public function dashboardUrl(string $payment_reference): ?string{
		return 'https://pay.example.com/dashboard/'.rawurlencode($payment_reference);
	}

	public function refund(string $payment_reference, int $amount_cents, string $idempotency_key): array{
		self::$refunds[] = array($payment_reference, $amount_cents, $idempotency_key);
		return array('reference' => 'dpr_'.count(self::$refunds), 'status' => self::$refund_status);
	}
}
