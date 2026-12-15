<?php
//Online payments. Each provider sends shoppers to its own hosted payment page,
//so card details never reach Pouch, and tells Pouch about payments with signed
//webhooks. Stripe and PayPal are built in (PouchPayments::PROVIDERS); plugins
//add others by returning PouchPaymentProvider objects from paymentProviders()
//(docs/PLUGINS.md). The merchant turns providers on in Settings, and
//checkout offers each one that's on. Without any, orders use manual payment:
//the merchant collects payment and marks orders paid.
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
	//  'refunded_cents' => everything refunded on it so far, 'reference' => the refund's id or null,
	//  and better, when the provider says: 'refund_cents' => this refund alone (matched by
	//  its 'reference', so refunds Pouch sent aren't counted twice), and 'for_store' => true
	//  when the payment is known to be the store's (so the webhook is asked for again if
	//  Pouch hasn't recorded the payment yet)
	//), or when a refund the provider accepted fails later array(
	//  'type' => 'refund_failed', 'payment_reference' => the payment's id, 'reference' => the refund's id,
	//  'refund_cents' => its amount (optional: finds one recorded without its id),
	//  'after_success' => true if it can fail after the provider said it had succeeded (optional)
	//), or when the customer disputes a payment with their bank (a chargeback), and as that moves on, array(
	//  'type' => 'disputed', 'payment_reference' => the payment's id,
	//  'status' => 'open' | 'won' | 'lost' (how it stands now, not when the event was made: events can come out of order)
	//). Throws PouchPaymentException when the webhook can't be trusted, and
	//PouchPaymentUnknownException when it couldn't be read now (the provider should send it again).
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

//Providers where Pouch itself takes the payment once the shopper approves it on
//the provider's page (PayPal), rather than the provider taking it alone. The
//shopper comes back to /payments/complete/{provider}?order={access token}, with
//the provider's own query parameters added (token, the attempt's reference, or
//without it the order's latest attempt), and the provider's webhook for the
//approval does the same in case they don't. Their webhooks may also report
//array('type' => 'approved', 'order_id' => int, 'reference' => the attempt's reference).
interface PouchCapturingProvider{
	//Takes the payment the shopper approved for the attempt $reference. Returns a
	//'paid' or 'failed' event like readWebhook's, or null while the provider is
	//still processing it. Throws PouchPaymentException.
	public function capture(string $reference): ?array;

	//Asks the provider what became of an attempt, for attempts that never
	//finished: an 'approved', 'paid' or 'expired' event, or null when the
	//shopper can still pay it. Throws PouchPaymentException.
	public function check(string $reference): ?array;
}

class PouchPaymentException extends RuntimeException{}
//The request may or may not have reached the provider (no answer, or its server
//failed): for a refund, it's sent again later with the same idempotency key
final class PouchPaymentUnknownException extends PouchPaymentException{}

final class PouchPayments{
	const PROVIDERS = array(
		'stripe' => 'PouchStripePayments',
		'paypal' => 'PouchPayPalPayments',
	);

	//Hours after a capturing provider's attempt was started that the check_payments
	//job asks what became of it, and cancels the order if it was never paid
	const CHECK_AFTER_HOURS = 24;

	//Tests can add their own providers
	public static $extra = array();

	//The database, for providers from plugins: set for every request and job by
	//ApplicationController. Without it, only built-in providers are known.
	public static $db = null;

	public static function provider($id, array $config): ?PouchPaymentProvider{
		if(isset(self::$extra[$id])){
			return self::$extra[$id];
		}
		$class = self::PROVIDERS[$id] ?? null;
		if($class !== null){
			return new $class($config);
		}
		return self::fromPlugins($config)[$id]['provider'] ?? null;
	}

	//Every provider id Pouch knows: built in, then from plugins that are on
	public static function all(array $config){
		return array_values(array_unique(array_merge(array_keys(self::PROVIDERS), array_keys(self::fromPlugins($config)), array_keys(self::$extra))));
	}

	//The plugin a provider comes from, or null when it's built in
	public static function pluginOf($id, array $config){
		return self::fromPlugins($config)[$id]['plugin'] ?? null;
	}

	private static function fromPlugins(array $config){
		return self::$db === null ? array() : PouchPlugins::paymentProviders(self::$db, $config);
	}

	//Providers whose keys are set, as id => name
	public static function available(array $config){
		$available = array();
		foreach(self::all($config) as $id){
			$provider = self::provider($id, $config);
			if($provider !== null && $provider->isConfigured()){
				$available[$id] = $provider->name();
			}
		}
		return $available;
	}

	//The providers shoppers can choose at checkout: those turned on in Settings
	//whose keys are set, as id => provider. None means manual payment.
	public static function enabled(array $settings, array $config){
		$enabled = array();
		foreach(self::ids($settings['payment_providers'] ?? '') as $id){
			$provider = self::provider($id, $config);
			if($provider !== null && $provider->isConfigured()){
				$enabled[$id] = $provider;
			}
		}
		return $enabled;
	}

	//The provider a new order uses: the shopper's $choice when it's on, otherwise
	//the first one that's on, or null for manual payment
	public static function choose(array $settings, array $config, $choice = null): ?PouchPaymentProvider{
		$enabled = self::enabled($settings, $config);
		if(is_string($choice) && isset($enabled[$choice])){
			return $enabled[$choice];
		}
		return count($enabled) > 0 ? reset($enabled) : null;
	}

	//'stripe,paypal' => array('stripe', 'paypal')
	public static function ids($list){
		return array_values(array_unique(array_filter(array_map('trim', explode(',', (string)$list)), 'strlen')));
	}

	//A short line for shoppers choosing how to pay
	public static function hint(PouchPaymentProvider $provider){
		return method_exists($provider, 'checkoutHint') ? $provider->checkoutHint() : 'Pay securely on '.$provider->name().'\'s page.';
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
		//Capturing providers come back to Pouch first, to take the payment
		$return_url = $provider instanceof PouchCapturingProvider ? appUrl('/payments/complete/'.$provider->id().'?order='.$order['access_token']) : $order_url.'?payment=done';
		$attempt = $provider->start($order, $items, $settings, $return_url, $order_url, $order['payment_reference']);
		$now = date('Y-m-d H:i:s');
		$db->where('id', $order['id']);
		$db->where('status', 'pending');
		$db->update('orders', array('payment_reference' => $attempt['reference'], 'payment_started_at' => $now, 'updated_at' => $now));
		//Paid or cancelled meanwhile (the check_payments job may have just cancelled
		//it): don't send the shopper to pay it
		$db->where('id', $order['id']);
		if($db->getValue('orders', 'status') !== 'pending'){
			throw new PouchPaymentException('This order can no longer be paid.');
		}
		return $attempt['url'];
	}

	//The shopper is back from approving a payment with a capturing provider:
	//takes it, if $reference is still the order's attempt (when the provider
	//doesn't add its reference to the address, the order's latest attempt). Returns array(what
	//happened, the order id when the order was just paid). What happened is
	//'paid', 'failed', 'pending' (still processing, or the amount needs checking)
	//or null when there was nothing to take. Throws PouchPaymentException.
	public static function complete($db, PouchPaymentProvider $provider, array $order, $reference){
		if($reference === null || $reference === ''){
			$reference = $order['payment_reference'];
		}
		if(!($provider instanceof PouchCapturingProvider) || $order['payment_method'] !== $provider->id() || !is_string($reference) || $reference === ''){
			return array(null, null);
		}
		return self::capture($db, $provider, $order, $reference);
	}

	//For the check_payments job: asks capturing providers about attempts started
	//more than CHECK_AFTER_HOURS ago that never finished. Approved payments are
	//taken, missed ones recorded, and abandoned orders cancelled, which frees their
	//stock. Returns the ids of orders that were just paid.
	public static function checkStale($db, array $config, $now = null){
		$before = date('Y-m-d H:i:s', ($now ?? time()) - self::CHECK_AFTER_HOURS * 3600);
		$paid = array();
		foreach(self::all($config) as $id){
			$provider = self::provider($id, $config);
			if(!($provider instanceof PouchCapturingProvider) || !$provider->isConfigured()){
				continue;
			}
			$orders = $db->rawQuery('SELECT * FROM orders WHERE status = ? AND payment_method = ? AND payment_reference IS NOT NULL AND payment_started_at < ? ORDER BY id LIMIT 200', array('pending', $id, $before));
			foreach($orders as $order){
				try{
					$event = $provider->check((string)$order['payment_reference']);
					$order_id = $event === null ? null : self::handle($db, $provider, $event + array('order_id' => (int)$order['id'], 'reference' => (string)$order['payment_reference']));
				}catch(PouchPaymentException $e){
					error_log('Pouch: '.$e->getMessage());
					$order_id = null;
				}
				//Whatever happened, even an error, don't ask about it again for a
				//while, so attempts that keep failing don't hold up the ones after them
				$db->where('id', $order['id']);
				$db->where('status', 'pending');
				$db->update('orders', array('payment_started_at' => date('Y-m-d H:i:s', $now ?? time())));
				if($order_id !== null){
					$paid[] = $order_id;
				}
			}
		}
		return $paid;
	}

	//Applies a verified webhook event. Returns the order id when the order was
	//just paid (so the caller can send emails), otherwise null.
	public static function handle($db, PouchPaymentProvider $provider, array $event){
		if($event['type'] === 'refunded'){
			PouchRefunds::recordFromProvider($db, $provider, $event['payment_reference'], $event['refunded_cents'] ?? null, $event['reference'] ?? null,
				isset($event['refund_cents']) ? (int)$event['refund_cents'] : null, !empty($event['for_store']));
			return null;
		}
		if($event['type'] === 'refund_failed'){
			PouchRefunds::failedAtProvider($db, $provider, $event['payment_reference'], $event['reference'], isset($event['refund_cents']) ? (int)$event['refund_cents'] : null, !empty($event['after_success']));
			return null;
		}
		if($event['type'] === 'disputed'){
			self::disputed($db, $provider, $event['payment_reference'], $event['status']);
			return null;
		}
		$db->where('id', (int)$event['order_id']);
		$db->where('payment_method', $provider->id());
		$order = $db->getOne('orders');
		if(!$order){
			return null;
		}
		$name = $provider->name();

		if($event['type'] === 'approved'){
			return $provider instanceof PouchCapturingProvider ? self::capture($db, $provider, $order, $event['reference'])[1] : null;
		}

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
			//The payment's reference (PayPal's capture, not the checkout) is saved with
			//the status, so refunds can always find it
			if(!PouchOrders::changeStatus($db, $order, 'paid', null, array(), 'Paid with '.$name.' ('.$event['payment_reference'].').', array('payment_reference' => $event['payment_reference']))){
				return null;
			}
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
			//Only if it's still this attempt: the shopper may have just started another
			PouchOrders::changeStatus($db, $order, 'cancelled', null, array(), 'The customer didn\'t finish paying in '.$name.', so the order was cancelled. Tracked stock was returned to inventory.', array(), array('payment_reference'));
		}
		return null;
	}

	//How a customer's dispute stands. What the order gives access to pauses while
	//it's open, stops if it's lost and comes back if it's won
	//(PouchDownloads::accessProblem()).
	private static function disputed($db, PouchPaymentProvider $provider, $payment_reference, $status){
		$messages = array(
			'open' => 'The customer disputed this payment with their bank. Answer it in '.$provider->name().' before its deadline. Any downloads on this order are paused until it\'s settled.',
			'won' => 'The dispute over this payment was settled in your favor. Any downloads on this order work again.',
			'lost' => 'The dispute over this payment was lost, and '.$provider->name().' returned the money to the customer. Any downloads on this order have stopped.',
		);
		if(!isset($messages[$status])){
			return;
		}
		$db->startTransaction();
		try{
			$order = $db->rawQuery('SELECT * FROM orders WHERE payment_method = ? AND payment_reference = ? FOR UPDATE', array($provider->id(), (string)$payment_reference))[0] ?? null;
			//The same news again, or a payment that isn't the store's
			if($order === null || $order['dispute_status'] === $status){
				$db->rollback();
				return;
			}
			$db->where('id', $order['id']);
			$db->update('orders', array('dispute_status' => $status, 'updated_at' => date('Y-m-d H:i:s')));
			PouchOrders::addEvent($db, $order['id'], 'payment', $messages[$status]);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	//Takes an approved payment. Returns what complete() does.
	private static function capture($db, PouchCapturingProvider $provider, array $order, $reference){
		//Only the latest attempt, and only once: never take a second payment
		if($order['status'] !== 'pending' || $reference !== $order['payment_reference']){
			return array(null, null);
		}
		$captured = $provider->capture((string)$reference);
		if($captured === null){
			return array('pending', null);
		}
		if(!in_array($captured['type'], array('paid', 'failed'), true)){
			return array(null, null);
		}
		//The attempt is this order's, whatever the provider's answer says
		$captured['order_id'] = (int)$order['id'];
		$captured['reference'] = (string)$reference;
		$paid = self::handle($db, $provider, $captured);
		if($captured['type'] === 'paid'){
			//Still pending: the amount didn't match, and the timeline says so
			$db->where('id', $order['id']);
			return array($db->getValue('orders', 'status') === 'pending' ? 'pending' : 'paid', $paid);
		}
		return array('failed', null);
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
		if($event->type === 'refund.failed'){
			$refund = $event->data->object;
			$intent = is_string($refund->payment_intent) ? $refund->payment_intent : (string)($refund->payment_intent->id ?? '');
			return $intent === '' ? null : array('type' => 'refund_failed', 'payment_reference' => $intent, 'reference' => (string)$refund->id, 'refund_cents' => (int)$refund->amount, 'after_success' => true);
		}
		if(strpos($event->type, 'charge.dispute.') === 0){
			$dispute = $event->data->object;
			$intent = is_string($dispute->payment_intent) ? $dispute->payment_intent : (string)($dispute->payment_intent->id ?? '');
			return $intent === '' ? null : array('type' => 'disputed', 'payment_reference' => $intent, 'status' => $this->disputeStatus($intent));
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

	//How a payment's disputes stand at Stripe now, as webhooks can arrive out of
	//order and a payment can be disputed more than once: lost if any was, else open
	//if any is, else won. An early warning that closes was never a chargeback.
	private function disputeStatus($intent){
		try{
			$disputes = (new \Stripe\StripeClient($this->secret_key))->disputes->all(array('payment_intent' => $intent, 'limit' => 100))->data;
		}catch(\Stripe\Exception\ExceptionInterface $e){
			throw new PouchPaymentUnknownException('Stripe couldn\'t be asked about the dispute over '.$intent.': '.$e->getMessage(), 0, $e);
		}
		if(count($disputes) === 0){
			throw new PouchPaymentUnknownException('Stripe doesn\'t list the dispute over '.$intent.' yet.');
		}
		$statuses = array_map(function($dispute){ return (string)$dispute->status; }, $disputes);
		if(in_array('lost', $statuses, true)){
			return 'lost';
		}
		return count(array_diff($statuses, array('won', 'warning_closed', 'prevented'))) > 0 ? 'open' : 'won';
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
		}catch(\Stripe\Exception\ApiConnectionException $e){
			throw new PouchPaymentUnknownException($e->getMessage(), 0, $e);
		}catch(\Stripe\Exception\ApiErrorException $e){
			if((int)$e->getHttpStatus() >= 500){
				throw new PouchPaymentUnknownException($e->getMessage(), 0, $e);
			}
			throw new PouchPaymentException($e->getMessage(), 0, $e);
		}catch(\Stripe\Exception\ExceptionInterface $e){
			throw new PouchPaymentException($e->getMessage(), 0, $e);
		}
		if(in_array($refund->status, array('failed', 'canceled'), true)){
			throw new PouchPaymentException('Stripe says the refund '.$refund->status.'.');
		}
		if((string)$refund->id === ''){
			throw new PouchPaymentUnknownException('Stripe\'s answer didn\'t include the refund.');
		}
		return array('reference' => (string)$refund->id, 'status' => $refund->status === 'succeeded' ? 'succeeded' : 'pending');
	}

	public function dashboardUrl(string $payment_reference): ?string{
		if(preg_match('/^pi_[A-Za-z0-9]+$/', $payment_reference) !== 1){
			return null;
		}
		return 'https://dashboard.stripe.com/'.($this->testMode() ? 'test/' : '').'payments/'.$payment_reference;
	}

	public function checkoutHint(){
		return 'Pay by card on Stripe\'s secure page.';
	}
}
?>
