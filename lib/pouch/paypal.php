<?php
//PayPal Checkout, with PayPal's Orders v2 REST API:
//https://developer.paypal.com/docs/api/orders/v2/
//The shopper approves the payment on PayPal's page and comes back to Pouch,
//which then captures it. Webhooks are verified by PayPal's own verification
//endpoint, with the webhook's exact bytes.
final class PouchPayPalPayments implements PouchPaymentProvider, PouchRefundingProvider, PouchCapturingProvider{
	const LIVE = 'https://api-m.paypal.com';
	const SANDBOX = 'https://api-m.sandbox.paypal.com';

	//Tests answer PayPal's API here instead of the network:
	//function(string $method, string $url, array $headers, ?string $body): array(int $status, string $body)
	public static $http = null;

	private $client_id;
	private $client_secret;
	private $webhook_id;
	private $sandbox;
	private $token = null;

	public function __construct(array $config){
		$this->client_id = (string)($config['paypal_client_id'] ?? '');
		$this->client_secret = (string)($config['paypal_client_secret'] ?? '');
		$this->webhook_id = (string)($config['paypal_webhook_id'] ?? '');
		$this->sandbox = ($config['paypal_environment'] ?? 'sandbox') !== 'live';
	}

	public function id(): string{
		return 'paypal';
	}

	public function name(): string{
		return 'PayPal';
	}

	public function isConfigured(): bool{
		return $this->client_id !== '' && $this->client_secret !== '' && $this->webhook_id !== '';
	}

	public function testMode(){
		return $this->sandbox;
	}

	public function checkoutHint(){
		return 'Pay with your PayPal account, or a card, on PayPal\'s secure page.';
	}

	public function start(array $order, array $items, array $settings, string $return_url, string $cancel_url, ?string $previous): array{
		$due = PouchOrders::due($order);
		$value = PouchMoney::toDecimalString($due);
		if($previous !== null && preg_match('/^[A-Z0-9]{5,40}$/', $previous) === 1){
			//Still waiting for the shopper, for the same amount: send them back to it
			list($status, $existing) = $this->request('GET', '/v2/checkout/orders/'.$previous);
			$unit = $existing['purchase_units'][0]['amount'] ?? array();
			if($status === 200 && in_array($existing['status'] ?? '', array('CREATED', 'PAYER_ACTION_REQUIRED'), true)
				&& ($unit['value'] ?? null) === $value && ($unit['currency_code'] ?? null) === $order['currency'] && $this->approveLink($existing) !== null){
				return array('url' => $this->approveLink($existing), 'reference' => $existing['id']);
			}
		}
		$unit = array(
			'reference_id' => 'pouch-'.$order['id'],
			'custom_id' => (string)$order['id'],
			'description' => mb_substr($settings['store_name'].' order '.$order['number'], 0, 127),
			'amount' => array('currency_code' => $order['currency'], 'value' => $value),
		);
		$lines = $this->lines($order, $items);
		if($lines !== null){
			$unit['amount']['breakdown'] = $lines['breakdown'];
			$unit['items'] = $lines['items'];
		}
		$body = array(
			'intent' => 'CAPTURE',
			'purchase_units' => array($unit),
			'payment_source' => array('paypal' => array(
				'email_address' => $order['email'],
				'experience_context' => array(
					'brand_name' => mb_substr($settings['store_name'], 0, 127),
					//Pouch already has the address; the shopper shouldn't pick another
					'shipping_preference' => 'NO_SHIPPING',
					'user_action' => 'PAY_NOW',
					'return_url' => $return_url,
					'cancel_url' => $cancel_url,
				),
			)),
		);
		if(filter_var($order['email'], FILTER_VALIDATE_EMAIL) === false){
			unset($body['payment_source']['paypal']['email_address']);
		}
		list($status, $created) = $this->request('POST', '/v2/checkout/orders', $body, array('PayPal-Request-Id' => 'pouch-order-'.$order['id'].'-'.bin2hex(random_bytes(8))));
		if($status !== 200 && $status !== 201){
			throw new PouchPaymentException('PayPal couldn\'t start the payment: '.$this->problem($created));
		}
		$url = $this->approveLink($created);
		if(!isset($created['id']) || $url === null){
			throw new PouchPaymentException('PayPal didn\'t return a payment page.');
		}
		return array('url' => $url, 'reference' => (string)$created['id']);
	}

	//The order's items, shipping, tax and discount for PayPal's page, or null
	//when they wouldn't add up to what's due (a gift card paid part of it), in
	//which case the shopper sees one amount
	private function lines(array $order, array $items){
		if((int)($order['gift_card_cents'] ?? 0) > 0){
			return null;
		}
		$currency = $order['currency'];
		$money = function($cents) use ($currency){
			return array('currency_code' => $currency, 'value' => PouchMoney::toDecimalString($cents));
		};
		$lines = array();
		$item_total = 0;
		foreach($items as $item){
			$lines[] = array(
				'name' => mb_substr($item['name'].($item['variant_name'] ? ' ('.$item['variant_name'].')' : ''), 0, 127),
				'quantity' => (string)(int)$item['quantity'],
				'unit_amount' => $money((int)$item['unit_price_cents']),
				'sku' => $item['sku'] ?? null ? mb_substr((string)$item['sku'], 0, 127) : null,
			);
			$item_total += (int)$item['unit_price_cents'] * (int)$item['quantity'];
		}
		$lines = array_map('array_filter', $lines);
		//Tax included in prices is already in the items
		$tax = $order['tax_included'] ? 0 : (int)$order['tax_cents'];
		if(count($lines) === 0 || count($lines) > 100 || $item_total + (int)$order['shipping_cents'] + $tax - (int)$order['discount_cents'] !== PouchOrders::due($order)){
			return null;
		}
		$breakdown = array('item_total' => $money($item_total));
		if((int)$order['shipping_cents'] > 0){
			$breakdown['shipping'] = $money((int)$order['shipping_cents']);
		}
		if($tax > 0){
			$breakdown['tax_total'] = $money($tax);
		}
		if((int)$order['discount_cents'] > 0){
			$breakdown['discount'] = $money((int)$order['discount_cents']);
		}
		return array('items' => $lines, 'breakdown' => $breakdown);
	}

	private function approveLink(array $order){
		foreach($order['links'] ?? array() as $link){
			if(in_array($link['rel'] ?? '', array('payer-action', 'approve'), true) && str_starts_with((string)($link['href'] ?? ''), 'https://')){
				return (string)$link['href'];
			}
		}
		return null;
	}

	public function capture(string $reference): ?array{
		$this->checkId($reference);
		list($status, $order) = $this->request('POST', '/v2/checkout/orders/'.$reference.'/capture', new stdClass(), array('PayPal-Request-Id' => 'pouch-capture-'.$reference));
		$issue = $order['details'][0]['issue'] ?? null;
		if($status === 422 && $issue === 'ORDER_ALREADY_CAPTURED'){
			list($status, $order) = $this->request('GET', '/v2/checkout/orders/'.$reference);
		}elseif($status === 422 && in_array($issue, array('INSTRUMENT_DECLINED', 'PAYER_ACTION_REQUIRED', 'TRANSACTION_REFUSED'), true)){
			return array('type' => 'failed', 'reference' => $reference);
		}
		if($status !== 200 && $status !== 201){
			throw new PouchPaymentException('PayPal couldn\'t take the payment: '.$this->problem($order));
		}
		return $this->captured($order, $reference);
	}

	public function check(string $reference): ?array{
		$this->checkId($reference);
		list($status, $order) = $this->request('GET', '/v2/checkout/orders/'.$reference);
		if($status === 404){
			return array('type' => 'expired', 'reference' => $reference);
		}
		if($status !== 200){
			throw new PouchPaymentException('PayPal couldn\'t look up the payment: '.$this->problem($order));
		}
		switch($order['status'] ?? ''){
			case 'APPROVED':
				return array('type' => 'approved', 'reference' => $reference);
			case 'COMPLETED':
				$event = $this->captured($order, $reference);
				return $event !== null && $event['type'] === 'paid' ? $event : ($event === null ? null : array('type' => 'expired', 'reference' => $reference));
			default:
				//Never approved, or voided: the shopper didn't pay
				return array('type' => 'expired', 'reference' => $reference);
		}
	}

	//A 'paid' or 'failed' event from a captured PayPal order, or null while the
	//capture is pending (PayPal's webhook says when it completes)
	private function captured(array $order, $reference){
		$unit = $order['purchase_units'][0] ?? array();
		$capture = $unit['payments']['captures'][0] ?? null;
		if($capture === null){
			throw new PouchPaymentException('PayPal\'s answer had no capture.');
		}
		$order_id = (string)($capture['custom_id'] ?? $unit['custom_id'] ?? '');
		if(preg_match('/^\d+$/', $order_id) !== 1){
			throw new PouchPaymentException('PayPal\'s answer had no Pouch order.');
		}
		switch($capture['status'] ?? ''){
			case 'COMPLETED':
				return $this->paidEvent($capture, (int)$order_id, $reference);
			case 'DECLINED':
			case 'FAILED':
				return array('type' => 'failed', 'order_id' => (int)$order_id, 'reference' => $reference);
			default:
				return null;
		}
	}

	private function paidEvent(array $capture, $order_id, $reference){
		$cents = $this->cents($capture['amount']['value'] ?? '');
		if($cents === null || !isset($capture['id'])){
			throw new PouchPaymentException('PayPal\'s capture had no amount.');
		}
		return array(
			'type' => 'paid',
			'order_id' => $order_id,
			'reference' => $reference,
			'payment_reference' => (string)$capture['id'],
			'amount_cents' => $cents,
			'currency' => strtoupper((string)($capture['amount']['currency_code'] ?? '')),
		);
	}

	public function readWebhook(string $payload, array $server): ?array{
		$event = json_decode($payload, true);
		if(!is_array($event) || !isset($event['event_type'], $event['resource']) || !is_array($event['resource'])){
			throw new PouchPaymentException('PayPal webhook rejected: not a PayPal event.');
		}
		$headers = array();
		foreach(array('auth_algo' => 'HTTP_PAYPAL_AUTH_ALGO', 'cert_url' => 'HTTP_PAYPAL_CERT_URL', 'transmission_id' => 'HTTP_PAYPAL_TRANSMISSION_ID', 'transmission_sig' => 'HTTP_PAYPAL_TRANSMISSION_SIG', 'transmission_time' => 'HTTP_PAYPAL_TRANSMISSION_TIME') as $name => $header){
			$headers[$name] = (string)($server[$header] ?? '');
			if($headers[$name] === ''){
				throw new PouchPaymentException('PayPal webhook rejected: no signature.');
			}
		}
		//The event goes back to PayPal byte for byte: decoding and encoding it
		//again could change it, and the signature with it
		$body = substr(json_encode($headers + array('webhook_id' => $this->webhook_id), JSON_UNESCAPED_SLASHES), 0, -1).',"webhook_event":'.$payload.'}';
		list($status, $result) = $this->request('POST', '/v1/notifications/verify-webhook-signature', $body);
		if($status !== 200 || ($result['verification_status'] ?? '') !== 'SUCCESS'){
			throw new PouchPaymentException('PayPal webhook rejected: '.($status === 200 ? 'the signature didn\'t verify.' : $this->problem($result)));
		}

		$resource = $event['resource'];
		switch($event['event_type']){
			case 'CHECKOUT.ORDER.APPROVED':
				$order_id = (string)($resource['purchase_units'][0]['custom_id'] ?? '');
				if(preg_match('/^\d+$/', $order_id) !== 1 || !isset($resource['id'])){
					return null;
				}
				return array('type' => 'approved', 'order_id' => (int)$order_id, 'reference' => (string)$resource['id']);
			case 'PAYMENT.CAPTURE.COMPLETED':
			case 'PAYMENT.CAPTURE.DENIED':
			case 'PAYMENT.CAPTURE.DECLINED':
				$order_id = (string)($resource['custom_id'] ?? '');
				$reference = (string)($resource['supplementary_data']['related_ids']['order_id'] ?? '');
				if(preg_match('/^\d+$/', $order_id) !== 1 || $reference === ''){
					return null;
				}
				if($event['event_type'] === 'PAYMENT.CAPTURE.COMPLETED'){
					return $this->paidEvent($resource, (int)$order_id, $reference);
				}
				return array('type' => 'failed', 'order_id' => (int)$order_id, 'reference' => $reference);
			case 'PAYMENT.CAPTURE.REFUNDED':
				//The refund links "up" to the capture it refunds
				$capture = null;
				foreach($resource['links'] ?? array() as $link){
					if(($link['rel'] ?? '') === 'up' && preg_match('#/v2/payments/captures/([A-Z0-9]+)$#', (string)($link['href'] ?? ''), $m) === 1){
						$capture = $m[1];
					}
				}
				$total = $this->cents($resource['seller_payable_breakdown']['total_refunded_amount']['value'] ?? '');
				if($capture === null || $total === null){
					return null;
				}
				return array('type' => 'refunded', 'payment_reference' => $capture, 'refunded_cents' => $total, 'reference' => isset($resource['id']) ? (string)$resource['id'] : null);
			default:
				return null;
		}
	}

	public function refund(string $payment_reference, int $amount_cents, string $idempotency_key): array{
		if(preg_match('/^[A-Z0-9]{5,40}$/', $payment_reference) !== 1){
			throw new PouchPaymentException('This order has no PayPal payment to refund.');
		}
		//Refunds are in the capture's currency
		list($status, $capture) = $this->request('GET', '/v2/payments/captures/'.$payment_reference);
		if($status !== 200 || !isset($capture['amount']['currency_code'])){
			throw new PouchPaymentException($this->problem($capture));
		}
		list($status, $refund) = $this->request('POST', '/v2/payments/captures/'.$payment_reference.'/refund', array(
			'amount' => array('currency_code' => $capture['amount']['currency_code'], 'value' => PouchMoney::toDecimalString($amount_cents)),
		), array('PayPal-Request-Id' => $idempotency_key));
		if($status !== 200 && $status !== 201){
			throw new PouchPaymentException($this->problem($refund));
		}
		if(in_array($refund['status'] ?? '', array('FAILED', 'CANCELLED'), true)){
			throw new PouchPaymentException('PayPal says the refund '.strtolower($refund['status']).'.');
		}
		return array('reference' => (string)($refund['id'] ?? ''), 'status' => ($refund['status'] ?? '') === 'COMPLETED' ? 'succeeded' : 'pending');
	}

	public function dashboardUrl(string $payment_reference): ?string{
		if(preg_match('/^[A-Z0-9]{5,40}$/', $payment_reference) !== 1){
			return null;
		}
		return 'https://www.'.($this->sandbox ? 'sandbox.' : '').'paypal.com/activity/payment/'.$payment_reference;
	}

	private function checkId($reference){
		if(preg_match('/^[A-Z0-9]{5,40}$/', $reference) !== 1){
			throw new PouchPaymentException('That isn\'t a PayPal order.');
		}
	}

	//"12.34" => 1234, or null
	private function cents($value){
		if(!is_string($value) || preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $m) !== 1){
			return null;
		}
		return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
	}

	//PayPal's error, briefly
	private function problem($answer){
		if(!is_array($answer)){
			return 'no answer.';
		}
		$detail = $answer['details'][0]['issue'] ?? null;
		$message = $answer['message'] ?? $answer['error_description'] ?? $answer['name'] ?? 'an unknown error';
		return rtrim($message, '.').($detail ? ' ('.$detail.')' : '').'.';
	}

	private function accessToken(){
		if($this->token !== null){
			return $this->token;
		}
		list($status, $answer) = $this->send('POST', '/v1/oauth2/token', array(
			'Authorization' => 'Basic '.base64_encode($this->client_id.':'.$this->client_secret),
			'Content-Type' => 'application/x-www-form-urlencoded',
		), 'grant_type=client_credentials');
		if($status !== 200 || !isset($answer['access_token'])){
			throw new PouchPaymentException('PayPal didn\'t accept the client ID and secret: '.$this->problem($answer));
		}
		return $this->token = (string)$answer['access_token'];
	}

	//Returns array(status, decoded JSON answer). $body is an array or object to
	//encode, or JSON already encoded.
	private function request($method, $path, $body = null, array $headers = array()){
		$headers['Authorization'] = 'Bearer '.$this->accessToken();
		if($body !== null){
			$headers['Content-Type'] = 'application/json';
			if(!is_string($body)){
				$body = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			}
		}
		return $this->send($method, $path, $headers, $body);
	}

	private function send($method, $path, array $headers, $body){
		$url = ($this->sandbox ? self::SANDBOX : self::LIVE).$path;
		$headers['Accept'] = 'application/json';
		if(self::$http !== null){
			list($status, $text) = (self::$http)($method, $url, $headers, $body);
		}else{
			$lines = array();
			foreach($headers as $name => $value){
				$lines[] = $name.': '.$value;
			}
			$curl = curl_init($url);
			curl_setopt_array($curl, array(
				CURLOPT_CUSTOMREQUEST => $method,
				CURLOPT_HTTPHEADER => $lines,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_PROTOCOLS_STR => 'https',
			));
			if($body !== null){
				curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
			}
			$text = curl_exec($curl);
			$status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
			if($text === false){
				throw new PouchPaymentException('Couldn\'t reach PayPal: '.curl_error($curl));
			}
		}
		$answer = json_decode((string)$text, true);
		return array((int)$status, is_array($answer) ? $answer : array());
	}
}
?>
