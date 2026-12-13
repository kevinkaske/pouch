<?php
//Online payments. Each provider sends shoppers to its own hosted payment page,
//so card details never reach Pouch, and tells Pouch about payments with signed
//webhooks. To add a provider, implement PouchPaymentProvider and list it in
//PouchPayments::PROVIDERS. Without one, orders use manual payment: the merchant
//collects payment and marks orders paid.
interface PouchPaymentProvider{
	//Short id used in URLs, settings and orders.payment_method, such as 'stripe'
	public function id(): string;

	//Name shown to merchants and shoppers, such as 'Stripe'
	public function name(): string;

	//True when the keys this provider needs are set
	public function isConfigured(): bool;

	//Starts payment for an order on the provider's hosted page. $previous is the
	//reference from an earlier attempt, which may be reused if it's still open.
	//Returns array('url' => where to send the shopper, 'reference' => the
	//provider's id for this attempt). Throws PouchPaymentException on failure.
	public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array;

	//Verifies a webhook and reads it. Returns null for events Pouch doesn't use,
	//or array(
	//  'type' => 'paid' | 'failed' | 'expired',
	//  'order_id' => int, 'reference' => the attempt's reference,
	//  'payment_reference' => the provider's id for the payment (when paid),
	//  'amount_cents' => int, 'currency' => 'USD'
	//), or for a refund made in the provider's own dashboard array(
	//  'type' => 'refunded', 'payment_reference' => the payment's id,
	//  'refunded_cents' => everything refunded on it so far, 'reference' => the refund's id or null
	//). Throws PouchPaymentException when the webhook can't be trusted.
	public function readWebhook(string $payload, array $server): ?array;

	//A link to the payment in the provider's dashboard, or null
	public function dashboardUrl(string $payment_reference): ?string;
}

//Providers that can refund payments from inside Pouch implement this too
interface PouchRefundingProvider{
	//Refunds $amount_cents of a payment. Calls with the same $idempotency_key
	//refund only once. Returns array('reference' => the provider's id for the
	//refund, 'status' => 'succeeded' | 'pending'). Throws PouchPaymentException.
	public function refund(string $payment_reference, int $amount_cents, string $idempotency_key): array;
}

final class PouchPaymentException extends RuntimeException{}

final class PouchPayments{
	const PROVIDERS = array(
		'stripe' => 'PouchStripePayments',
	);

	//Tests can add their own providers
	public static $extra = array();

	public static function provider($id, array $config): ?PouchPaymentProvider{
		if(isset(self::$extra[$id])){
			return self::$extra[$id];
		}
		$class = self::PROVIDERS[$id] ?? null;
		return $class === null ? null : new $class($config);
	}

	//Providers whose keys are set, as id => name
	public static function available(array $config){
		$available = array();
		foreach(array_merge(array_keys(self::PROVIDERS), array_keys(self::$extra)) as $id){
			$provider = self::provider($id, $config);
			if($provider->isConfigured()){
				$available[$id] = $provider->name();
			}
		}
		return $available;
	}

	//The provider new orders use, or null for manual payment
	public static function active(array $settings, array $config): ?PouchPaymentProvider{
		$id = $settings['payment_provider'] ?? 'manual';
		if($id === 'manual'){
			return null;
		}
		$provider = self::provider($id, $config);
		return $provider !== null && $provider->isConfigured() ? $provider : null;
	}

	//The provider an existing order is paid through, or null when it's paid manually
	public static function forOrder(array $order, array $config): ?PouchPaymentProvider{
		if($order['payment_method'] === 'manual'){
			return null;
		}
		$provider = self::provider($order['payment_method'], $config);
		return $provider !== null && $provider->isConfigured() ? $provider : null;
	}

	//True when the shopper can (still) pay this order online
	public static function canPay(array $order, array $config){
		return $order['status'] === 'pending' && PouchOrders::due($order) > 0 && self::forOrder($order, $config) !== null;
	}

	//Sends the shopper to pay: returns the provider's URL and remembers the attempt
	public static function start($db, PouchPaymentProvider $provider, array $order, array $settings){
		$db->where('order_id', $order['id']);
		$items = $db->get('order_items');
		$order_url = appUrl('/orders/'.$order['access_token']);
		$attempt = $provider->start($order, $items, $settings, $order_url.'?payment=done', $order_url, $order['payment_reference']);
		if($attempt['reference'] !== $order['payment_reference']){
			$db->where('id', $order['id']);
			$db->where('status', 'pending');
			$db->update('orders', array('payment_reference' => $attempt['reference'], 'updated_at' => date('Y-m-d H:i:s')));
		}
		return $attempt['url'];
	}

	//Applies a verified webhook event. Returns the order id when the order was
	//just paid (so the caller can send emails), otherwise null.
	public static function handle($db, PouchPaymentProvider $provider, array $event){
		if($event['type'] === 'refunded'){
			PouchRefunds::recordFromProvider($db, $provider, $event['payment_reference'], $event['refunded_cents'], $event['reference']);
			return null;
		}
		$db->where('id', (int)$event['order_id']);
		$db->where('payment_method', $provider->id());
		$order = $db->getOne('orders');
		if(!$order){
			return null;
		}
		$name = $provider->name();

		if($event['type'] === 'paid'){
			$amount = PouchMoney::format((int)$event['amount_cents'], $event['currency']);
			if($order['status'] !== 'pending'){
				//Already paid, or cancelled: never take a second payment silently
				if(!self::alreadyRecorded($db, $order['id'], $event['payment_reference'])){
					PouchOrders::addEvent($db, $order['id'], 'payment', $name.' received a payment of '.$amount.' ('.$event['payment_reference'].'), but the order was already '.strtolower(PouchOrders::STATUSES[$order['status']]).'. Refund it in '.$name.' if it isn\'t needed.');
				}
				return null;
			}
			if((int)$event['amount_cents'] !== PouchOrders::due($order) || strtoupper($event['currency']) !== $order['currency']){
				PouchOrders::addEvent($db, $order['id'], 'payment', $name.' received '.$amount.' ('.$event['payment_reference'].'), which doesn\'t match the '.PouchMoney::format(PouchOrders::due($order), $order['currency']).' due on the order. The order wasn\'t marked as paid: check the payment in '.$name.'.');
				return null;
			}
			if(!PouchOrders::changeStatus($db, $order, 'paid', null, array(), 'Paid with '.$name.' ('.$event['payment_reference'].').')){
				return null;
			}
			$db->where('id', $order['id']);
			$db->update('orders', array('payment_reference' => $event['payment_reference']));
			return (int)$order['id'];
		}

		//Only the latest attempt counts: an older, abandoned one says nothing
		if($order['status'] !== 'pending' || $event['reference'] !== $order['payment_reference']){
			return null;
		}
		if($event['type'] === 'failed'){
			PouchOrders::addEvent($db, $order['id'], 'payment', 'The customer\'s payment didn\'t go through in '.$name.'. They can try again from their order page.');
		}elseif($event['type'] === 'expired'){
			//The shopper never paid: free the stock this order was holding
			PouchOrders::changeStatus($db, $order, 'cancelled', null, array(), 'The customer didn\'t finish paying in '.$name.', so the order was cancelled. Tracked stock was returned to inventory.');
		}
		return null;
	}

	private static function alreadyRecorded($db, $order_id, $payment_reference){
		$db->where('order_id', $order_id);
		$db->where('message', '%('.$payment_reference.')%', 'LIKE');
		return (int)$db->getValue('order_events', 'COUNT(*)') > 0;
	}
}

//Stripe Checkout: https://docs.stripe.com/payments/checkout
final class PouchStripePayments implements PouchPaymentProvider, PouchRefundingProvider{
	private $secret_key;
	private $webhook_secret;

	public function __construct(array $config){
		$this->secret_key = (string)($config['stripe_secret_key'] ?? '');
		$this->webhook_secret = (string)($config['stripe_webhook_secret'] ?? '');
	}

	public function id(): string{
		return 'stripe';
	}

	public function name(): string{
		return 'Stripe';
	}

	public function isConfigured(): bool{
		return $this->secret_key !== '' && $this->webhook_secret !== '';
	}

	public function testMode(){
		return strpos($this->secret_key, '_test_') !== false;
	}

	public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array{
		$client = new \Stripe\StripeClient($this->secret_key);
		try{
			if($previous !== null && $previous !== ''){
				$session = $client->checkout->sessions->retrieve($previous);
				if($session->status === 'open' && (int)$session->amount_total === PouchOrders::due($order)){
					return array('url' => $session->url, 'reference' => $session->id);
				}
			}
			$currency = strtolower($order['currency']);
			$line_items = array();
			$items_text = implode(', ', array_map(function($item){
				return $item['quantity'].' × '.$item['name'].($item['variant_name'] ? ' ('.$item['variant_name'].')' : '');
			}, $items));
			if((int)($order['gift_card_cents'] ?? 0) > 0){
				//Part paid with a gift card: one line for what's left to pay
				$line_items[] = array(
					'price_data' => array('currency' => $currency, 'unit_amount' => PouchOrders::due($order), 'product_data' => array(
						'name' => $settings['store_name'].' order '.$order['number'],
						'description' => mb_substr($items_text.'. Total '.PouchMoney::format($order['total_cents'], $order['currency']).', less '.PouchMoney::format($order['gift_card_cents'], $order['currency']).' paid with a gift card.', 0, 500),
					)),
					'quantity' => 1,
				);
			}elseif((int)$order['discount_cents'] > 0){
				//Checkout lines can't be negative, so a discounted order is one line
				//for the goods, with the items listed in its description
				$line_items[] = array(
					'price_data' => array('currency' => $currency, 'unit_amount' => (int)$order['subtotal_cents'] - (int)$order['discount_cents'], 'product_data' => array(
						'name' => $settings['store_name'].' order '.$order['number'],
						'description' => mb_substr(implode(', ', array_map(function($item){
							return $item['quantity'].' × '.$item['name'].($item['variant_name'] ? ' ('.$item['variant_name'].')' : '');
						}, $items)).'. Includes discount '.$order['discount_code'].'.', 0, 500),
					)),
					'quantity' => 1,
				);
			}else{
				foreach($items as $item){
					$line_items[] = $this->line($currency, $item['name'].($item['variant_name'] ? ' ('.$item['variant_name'].')' : ''), (int)$item['unit_price_cents'], (int)$item['quantity']);
				}
			}
			if((int)$order['shipping_cents'] > 0 && (int)($order['gift_card_cents'] ?? 0) === 0){
				$line_items[] = $this->line($currency, PouchOrders::shippingLabel($order), (int)$order['shipping_cents'], 1);
			}
			//Tax included in prices is already in the lines above
			if((int)$order['tax_cents'] > 0 && !$order['tax_included'] && (int)($order['gift_card_cents'] ?? 0) === 0){
				$line_items[] = $this->line($currency, PouchOrders::taxLabel($order), (int)$order['tax_cents'], 1);
			}
			$metadata = array('pouch_order_id' => (string)$order['id'], 'pouch_order_number' => (string)$order['number']);
			$session = $client->checkout->sessions->create(array(
				'mode' => 'payment',
				'line_items' => $line_items,
				'client_reference_id' => (string)$order['id'],
				'customer_email' => $order['email'],
				'success_url' => $return_url,
				'cancel_url' => $cancel_url,
				'metadata' => $metadata,
				'payment_intent_data' => array(
					'description' => $settings['store_name'].' order '.$order['number'],
					'metadata' => $metadata,
				),
			), array('idempotency_key' => 'pouch-order-'.$order['id'].'-'.bin2hex(random_bytes(8))));
		}catch(\Stripe\Exception\ExceptionInterface $e){
			throw new PouchPaymentException('Stripe: '.$e->getMessage(), 0, $e);
		}
		if((int)$session->amount_total !== PouchOrders::due($order)){
			//Never send a shopper to pay a different amount than the order says
			throw new PouchPaymentException('Stripe calculated '.$session->amount_total.' for '.PouchOrders::due($order).' due on the order.');
		}
		return array('url' => $session->url, 'reference' => $session->id);
	}

	private function line($currency, $name, $unit_amount, $quantity){
		return array(
			'price_data' => array('currency' => $currency, 'unit_amount' => $unit_amount, 'product_data' => array('name' => $name)),
			'quantity' => $quantity,
		);
	}

	public function readWebhook(string $payload, array $server): ?array{
		try{
			$event = \Stripe\Webhook::constructEvent($payload, (string)($server['HTTP_STRIPE_SIGNATURE'] ?? ''), $this->webhook_secret);
		}catch(\Stripe\Exception\SignatureVerificationException | \UnexpectedValueException $e){
			throw new PouchPaymentException('Stripe webhook rejected: '.$e->getMessage(), 0, $e);
		}
		if($event->type === 'charge.refunded'){
			$charge = $event->data->object;
			$intent = is_string($charge->payment_intent) ? $charge->payment_intent : (string)($charge->payment_intent->id ?? '');
			if($intent === ''){
				return null;
			}
			return array('type' => 'refunded', 'payment_reference' => $intent, 'refunded_cents' => (int)$charge->amount_refunded, 'reference' => null);
		}
		$types = array(
			'checkout.session.completed' => 'paid',
			'checkout.session.async_payment_succeeded' => 'paid',
			'checkout.session.async_payment_failed' => 'failed',
			'checkout.session.expired' => 'expired',
		);
		if(!isset($types[$event->type])){
			return null;
		}
		$session = $event->data->object;
		$order_id = (string)($session->client_reference_id ?? '');
		if(preg_match('/^\d+$/', $order_id) !== 1){
			return null;
		}
		$type = $types[$event->type];
		//A completed checkout can still be waiting for a bank transfer or similar;
		//async_payment_succeeded follows when the money arrives
		if($type === 'paid' && $session->payment_status !== 'paid'){
			return null;
		}
		return array(
			'type' => $type,
			'order_id' => (int)$order_id,
			'reference' => (string)$session->id,
			'payment_reference' => is_string($session->payment_intent) ? $session->payment_intent : (string)($session->payment_intent->id ?? $session->id),
			'amount_cents' => (int)$session->amount_total,
			'currency' => strtoupper((string)$session->currency),
		);
	}

	public function refund(string $payment_reference, int $amount_cents, string $idempotency_key): array{
		if(preg_match('/^pi_[A-Za-z0-9]+$/', $payment_reference) !== 1){
			throw new PouchPaymentException('This order has no Stripe payment to refund.');
		}
		try{
			$refund = (new \Stripe\StripeClient($this->secret_key))->refunds->create(
				array('payment_intent' => $payment_reference, 'amount' => $amount_cents),
				array('idempotency_key' => $idempotency_key)
			);
		}catch(\Stripe\Exception\ExceptionInterface $e){
			throw new PouchPaymentException($e->getMessage(), 0, $e);
		}
		if(in_array($refund->status, array('failed', 'canceled'), true)){
			throw new PouchPaymentException('Stripe says the refund '.$refund->status.'.');
		}
		return array('reference' => (string)$refund->id, 'status' => $refund->status === 'succeeded' ? 'succeeded' : 'pending');
	}

	public function dashboardUrl(string $payment_reference): ?string{
		if(preg_match('/^pi_[A-Za-z0-9]+$/', $payment_reference) !== 1){
			return null;
		}
		return 'https://dashboard.stripe.com/'.($this->testMode() ? 'test/' : '').'payments/'.$payment_reference;
	}
}
?>
