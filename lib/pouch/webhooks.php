<?php
//Outgoing webhooks. Events are queued in the database in the same transaction
//as the change that caused them (an order placed, stock changed), delivered when
//the request finishes, and retried by the send_webhooks job when that fails.
//Each request is signed with the endpoint's secret (see docs/API.md).
final class PouchWebhooks{
	const EVENTS = array(
		'order.created' => 'An order is placed',
		'order.paid' => 'An order is paid',
		'order.fulfilled' => 'An order is fulfilled',
		'order.cancelled' => 'An order is cancelled',
		'order.refunded' => 'An order is refunded, in full or in part, or items are returned',
		'inventory.updated' => 'Stock changes',
		'inventory.low' => 'Stock falls to the low-stock level',
		'return.requested' => 'A customer asks to return items',
		'return.updated' => 'A return request is approved, declined, refunded or exchanged',
		'review.created' => 'A customer reviews a product',
	);
	//Sent only by "Send test"
	const TEST_EVENT = 'ping';

	const MAX_ENDPOINTS = 20;
	//Seconds to wait after each failed attempt; after the last, the delivery fails
	const RETRY_DELAYS = array(60, 300, 1800, 7200, 43200);
	const TIMEOUT = 10;
	const SIGNATURE_TOLERANCE = 300;

	//When false (in tests), queued events wait for the job instead of being
	//sent as the request ends
	public static $deliver_on_shutdown = true;
	private static $queued = array();
	private static $shutdown_registered = false;

	//Returns array($clean, $errors). $allow_local permits http:// and private
	//network addresses (for development).
	public static function validate(array $input, $allow_local){
		$clean = array('url' => PouchText::input($input['url'] ?? ''), 'events' => array());
		$errors = array();
		$url_error = self::urlError($clean['url'], $allow_local);
		if($url_error !== null){
			$errors['url'] = $url_error;
		}
		$events = isset($input['events']) && is_array($input['events']) ? $input['events'] : array();
		foreach(array_keys(self::EVENTS) as $event){
			if(in_array($event, $events, true)){
				$clean['events'][] = $event;
			}
		}
		if(count($clean['events']) === 0){
			$errors['events'] = 'Choose at least one event.';
		}
		return array($clean, $errors);
	}

	//Why a URL can't be used, or null. Hosts are checked again when sending,
	//since a name can point somewhere else later.
	public static function urlError($url, $allow_local){
		if($url === '' || strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false){
			return 'Enter the full address of your endpoint, such as https://example.com/pouch-webhooks.';
		}
		$parts = parse_url($url);
		$scheme = strtolower($parts['scheme'] ?? '');
		if($scheme !== 'https' && !($allow_local && $scheme === 'http')){
			return 'Use an https:// address, so events are sent encrypted.';
		}
		if(isset($parts['user']) || isset($parts['pass'])){
			return 'Leave the user name and password out of the address.';
		}
		$host = trim($parts['host'] ?? '', '[]');
		if(!$allow_local && (strtolower($host) === 'localhost' || (filter_var($host, FILTER_VALIDATE_IP) !== false && !self::isPublicIp($host)))){
			return 'Use a public address. Webhooks can\'t be sent to this server\'s own network.';
		}
		return null;
	}

	//False for private and reserved addresses, including ones PHP's own check
	//lets through: shared (carrier-grade NAT) and benchmarking ranges, and IPv6
	//addresses that carry an IPv4 one (mapped, NAT64 and 6to4)
	public static function isPublicIp($ip){
		if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false){
			return false;
		}
		$bytes = inet_pton($ip);
		if(strlen($bytes) === 4){
			$n = ip2long($ip);
			foreach(array(array('100.64.0.0', 10), array('192.0.0.0', 24), array('198.18.0.0', 15)) as list($base, $bits)){
				$mask = -1 << (32 - $bits);
				if(($n & $mask) === (ip2long($base) & $mask)){
					return false;
				}
			}
			return true;
		}
		$embedded = null;
		if(substr($bytes, 0, 12) === str_repeat("\0", 10)."\xff\xff" || substr($bytes, 0, 12) === "\x00\x64\xff\x9b".str_repeat("\0", 8)){
			$embedded = substr($bytes, 12, 4);
		}elseif(substr($bytes, 0, 2) === "\x20\x02"){
			$embedded = substr($bytes, 2, 4);
		}
		return $embedded === null || self::isPublicIp(inet_ntop($embedded));
	}

	//Adds an endpoint. Returns its id.
	public static function create($db, array $clean, ?array $admin){
		$now = date('Y-m-d H:i:s');
		return (int)$db->insert('webhooks', array(
			'url' => $clean['url'],
			'secret' => 'whsec_'.bin2hex(random_bytes(24)),
			'events' => implode(',', $clean['events']),
			'admin_user_id' => $admin ? (int)$admin['id'] : null,
			'created_at' => $now,
			'updated_at' => $now,
		));
	}

	public static function update($db, $id, array $clean){
		$db->where('id', (int)$id);
		$db->update('webhooks', array('url' => $clean['url'], 'events' => implode(',', $clean['events']), 'updated_at' => date('Y-m-d H:i:s')));
	}

	public static function all($db){
		$db->orderBy('id', 'asc');
		return $db->get('webhooks');
	}

	public static function find($db, $id){
		if(!ctype_digit((string)$id)){
			return null;
		}
		$db->where('id', (int)$id);
		return $db->getOne('webhooks') ?: null;
	}

	public static function events(array $webhook){
		return array_values(array_filter(explode(',', $webhook['events'])));
	}

	public static function delete($db, $id){
		$db->where('id', (int)$id);
		$db->delete('webhooks');
		return $db->count === 1;
	}

	//The latest deliveries to an endpoint, newest first
	public static function deliveries($db, $webhook_id, $limit = 25){
		$db->where('webhook_id', (int)$webhook_id);
		$db->orderBy('id', 'desc');
		return $db->get('webhook_deliveries', $limit);
	}

	//Pending, delivered and failed counts over the last 7 days, by endpoint id
	public static function recentCounts($db){
		$db->where('created_at', date('Y-m-d H:i:s', strtotime('-7 days')), '>=');
		$db->groupBy('webhook_id, status');
		$counts = array();
		foreach($db->get('webhook_deliveries', null, array('webhook_id', 'status', 'COUNT(*) AS n')) as $row){
			$counts[(int)$row['webhook_id']][$row['status']] = (int)$row['n'];
		}
		return $counts;
	}

	//True when any endpoint or plugin listens for $event, so callers can skip
	//building its data
	public static function wanted($db, $event){
		if(PouchPlugins::wants($db, $event)){
			return true;
		}
		$db->where('FIND_IN_SET(?, events) > 0', array($event));
		return (int)$db->getValue('webhooks', 'COUNT(*)') > 0;
	}

	//Queues $event for every endpoint and plugin that listens for it. $data is
	//the event's object, such as an order from PouchApi::order(). Returns how
	//many endpoints it was queued for.
	public static function queue($db, $event, array $data){
		PouchPlugins::queue($db, $event, $data);
		$db->where('FIND_IN_SET(?, events) > 0', array($event));
		$webhooks = $db->get('webhooks', null, array('id'));
		if(count($webhooks) === 0){
			return 0;
		}
		$payload = self::payload($event, $data);
		foreach($webhooks as $webhook){
			self::insert($db, (int)$webhook['id'], $event, $payload);
		}
		return count($webhooks);
	}

	//Queues order.created, order.paid, order.fulfilled or order.cancelled with
	//the order as it is now. Called inside the change's transaction.
	public static function orderEvent($db, $order_id, $event){
		if(!self::wanted($db, $event)){
			return;
		}
		$db->where('id', (int)$order_id);
		$order = $db->getOne('orders');
		if($order){
			self::queue($db, $event, PouchApi::order($db, $order));
		}
	}

	public static function returnEvent($db, $request_id, $event){
		if(!self::wanted($db, $event)){
			return;
		}
		$request = PouchReturns::find($db, $request_id);
		if($request !== null){
			self::queue($db, $event, PouchApi::returnRequest($db, $request));
		}
	}

	public static function reviewEvent($db, $review_id, $event){
		if(!self::wanted($db, $event)){
			return;
		}
		$review = PouchReviews::find($db, $review_id);
		if($review !== null){
			self::queue($db, $event, PouchApi::review($review));
		}
	}

	//Queues inventory.updated for a stock change, and inventory.low when it
	//took stock from above the low-stock level to it or below
	public static function stockEvent($db, $product_id, ?array $variant, $change, $after, $reason, $order_id = null){
		$low = false;
		$threshold = null;
		if(self::wanted($db, 'inventory.low')){
			$db->where('name', 'low_stock_threshold');
			$setting = $db->getValue('settings', 'value');
			$threshold = $setting === null ? (int)PouchSettings::DEFAULTS['low_stock_threshold'] : (int)$setting;
			$low = PouchInventory::crossedThreshold((int)$after - (int)$change, $after, $threshold);
		}
		$updated = self::wanted($db, 'inventory.updated');
		if(!$low && !$updated){
			return;
		}
		$db->where('id', (int)$product_id);
		$product = $db->getOne('products');
		if(!$product){
			return;
		}
		$data = PouchApi::stockItem($product, $variant);
		$data['inventory'] = (int)$after;
		$data['change'] = (int)$change;
		$data['reason'] = $reason;
		$data['order_id'] = $order_id === null ? null : (int)$order_id;
		if($updated){
			self::queue($db, 'inventory.updated', $data);
		}
		if($low){
			self::queue($db, 'inventory.low', $data + array('low_stock_threshold' => $threshold));
		}
	}

	//Queues a test event for one endpoint
	public static function queueTest($db, array $webhook){
		return self::insert($db, (int)$webhook['id'], self::TEST_EVENT, self::payload(self::TEST_EVENT, array('webhook_id' => (int)$webhook['id'])));
	}

	public static function payload($event, array $data){
		return json_encode(array(
			'id' => 'evt_'.bin2hex(random_bytes(12)),
			'type' => $event,
			'created_at' => date('c'),
			'api_version' => PouchApi::VERSION,
			'data' => $data,
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
	}

	private static function insert($db, $webhook_id, $event, $payload){
		$now = date('Y-m-d H:i:s');
		$id = (int)$db->insert('webhook_deliveries', array(
			'webhook_id' => $webhook_id,
			'event' => $event,
			'event_id' => json_decode($payload, true)['id'],
			'payload' => $payload,
			'status' => 'pending',
			'attempts' => 0,
			'next_attempt_at' => $now,
			'created_at' => $now,
		));
		self::sendLater($db, $id);
		return $id;
	}

	private static function sendLater($db, $delivery_id){
		self::$queued[] = (int)$delivery_id;
		if(self::$deliver_on_shutdown && !self::$shutdown_registered){
			self::$shutdown_registered = true;
			register_shutdown_function(array(self::class, 'deliverQueued'), $db);
		}
	}

	//Sends what this request queued, after the response has gone to the browser
	//when the server allows it. A delivery whose transaction was rolled back no
	//longer exists, so it's skipped.
	public static function deliverQueued($db){
		global $config;
		$ids = self::$queued;
		self::$queued = array();
		if(count($ids) === 0){
			return;
		}
		if(function_exists('fastcgi_finish_request')){
			fastcgi_finish_request();
		}elseif(function_exists('litespeed_finish_request')){
			litespeed_finish_request();
		}
		try{
			foreach($ids as $id){
				self::attempt($db, $id, (array)$config);
			}
		}catch(Throwable $e){
			error_log('Pouch: webhook delivery failed: '.$e->getMessage());
		}
	}

	//Retries deliveries that are due (the send_webhooks job). Returns
	//array($delivered, $failed).
	public static function retry($db, array $config, $limit = 200){
		$db->where('status', 'pending');
		$db->where('next_attempt_at', date('Y-m-d H:i:s'), '<=');
		$db->orderBy('id', 'asc');
		$delivered = 0;
		$failed = 0;
		foreach($db->get('webhook_deliveries', $limit, array('id')) as $row){
			$result = self::attempt($db, (int)$row['id'], $config);
			if($result === true){
				$delivered++;
			}elseif($result === false){
				$failed++;
			}
		}
		return array($delivered, $failed);
	}

	//Sends one pending delivery. Returns true when delivered, false when it
	//failed, or null when it wasn't due or another process took it.
	public static function attempt($db, $delivery_id, array $config, ?callable $send = null){
		$now = date('Y-m-d H:i:s');
		//Claim it, so the job and a request never send the same delivery at once
		$db->where('id', (int)$delivery_id);
		$db->where('status', 'pending');
		$db->where('next_attempt_at', $now, '<=');
		$db->update('webhook_deliveries', array('next_attempt_at' => date('Y-m-d H:i:s', time() + 300)));
		if($db->count !== 1){
			return null;
		}
		$db->join('webhooks w', 'w.id = d.webhook_id');
		$db->where('d.id', (int)$delivery_id);
		$delivery = $db->getOne('webhook_deliveries d', array('d.*', 'w.url', 'w.secret'));
		if(!$delivery){
			return null;
		}

		$send = $send ?? array(self::class, 'send');
		list($code, $error) = $send($delivery['url'], self::headers($delivery, $delivery['secret']), $delivery['payload'], !empty($config['pouch_webhooks_allow_local']));
		$ok = $error === null && $code >= 200 && $code < 300;
		$attempts = (int)$delivery['attempts'] + 1;
		$changes = array('attempts' => $attempts, 'response_code' => $code, 'last_error' => $ok ? null : mb_substr($error ?? 'Your endpoint answered '.$code.'. Pouch needs a 2xx response.', 0, 255));
		if($ok){
			$changes += array('status' => 'delivered', 'delivered_at' => date('Y-m-d H:i:s'), 'next_attempt_at' => null);
		}elseif($attempts > count(self::RETRY_DELAYS)){
			$changes += array('status' => 'failed', 'next_attempt_at' => null);
		}else{
			$changes['next_attempt_at'] = date('Y-m-d H:i:s', time() + self::RETRY_DELAYS[$attempts - 1]);
		}
		$db->where('id', (int)$delivery_id);
		$db->update('webhook_deliveries', $changes);
		return $ok;
	}

	//Sends a failed delivery again from the start
	public static function redeliver($db, array $delivery){
		$db->where('id', (int)$delivery['id']);
		$db->where('status', 'failed');
		$db->update('webhook_deliveries', array('status' => 'pending', 'attempts' => 0, 'next_attempt_at' => date('Y-m-d H:i:s')));
		if($db->count === 1){
			self::sendLater($db, $delivery['id']);
			return true;
		}
		return false;
	}

	public static function headers(array $delivery, $secret, $time = null){
		return array(
			'Content-Type' => 'application/json',
			'User-Agent' => 'Pouch-Webhooks/'.PouchApi::VERSION,
			'Pouch-Event' => $delivery['event'],
			'Pouch-Event-Id' => $delivery['event_id'],
			'Pouch-Delivery' => (string)$delivery['id'],
			'Pouch-Signature' => self::sign($delivery['payload'], $secret, $time ?? time()),
		);
	}

	//"t=<unix time>,v1=<hex HMAC-SHA256 of "<time>.<body>" with the secret>"
	public static function sign($body, $secret, $time){
		return 't='.(int)$time.',v1='.hash_hmac('sha256', (int)$time.'.'.$body, $secret);
	}

	//Checks a Pouch-Signature header, as a receiver should
	public static function verify($body, $header, $secret, $tolerance = self::SIGNATURE_TOLERANCE, $now = null){
		if(!is_string($header) || preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m) !== 1){
			return false;
		}
		if(abs(($now ?? time()) - (int)$m[1]) > $tolerance){
			return false;
		}
		return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2]);
	}

	//POSTs a delivery. Returns array($status_code or null, $error or null). The
	//host is resolved and checked first, and the connection is pinned to the
	//checked addresses; redirects aren't followed.
	public static function send($url, array $headers, $body, $allow_local){
		$parts = parse_url($url);
		$host = trim($parts['host'] ?? '', '[]');
		$scheme = strtolower($parts['scheme'] ?? '');
		$port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
		$ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? array($host) : self::resolve($host);
		if(count($ips) === 0){
			return array(null, 'Pouch couldn\'t find '.$host.'. Check the address.');
		}
		if(!$allow_local){
			if($scheme !== 'https'){
				return array(null, 'Only https:// addresses can be used.');
			}
			foreach($ips as $ip){
				if(!self::isPublicIp($ip)){
					return array(null, $host.' points to a private network address, so the event wasn\'t sent.');
				}
			}
		}
		$lines = array();
		foreach($headers as $name => $value){
			$lines[] = $name.': '.$value;
		}
		$curl = curl_init($url);
		curl_setopt_array($curl, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $body,
			CURLOPT_HTTPHEADER => $lines,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_PROTOCOLS_STR => $allow_local ? 'http,https' : 'https',
			//Every checked address, so curl can fall back between IPv4 and IPv6
			CURLOPT_RESOLVE => array($host.':'.$port.':'.implode(',', array_map(function($ip){
				return str_contains($ip, ':') ? '['.$ip.']' : $ip;
			}, $ips))),
			//Only the status matters; don't hold on to a large response
			CURLOPT_BUFFERSIZE => 4096,
			CURLOPT_MAXFILESIZE => 65536,
		));
		curl_exec($curl);
		$errno = curl_errno($curl);
		$error = curl_error($curl);
		$code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		if($errno !== 0 && !($errno === CURLE_FILESIZE_EXCEEDED && $code > 0)){
			return array($code > 0 ? $code : null, $errno === CURLE_OPERATION_TIMEDOUT ? 'Your endpoint didn\'t answer within '.self::TIMEOUT.' seconds.' : 'Couldn\'t connect: '.$error);
		}
		return array($code, null);
	}

	private static function resolve($host){
		$ips = array();
		foreach(@dns_get_record($host, DNS_A | DNS_AAAA) ?: array() as $record){
			$ips[] = $record['ip'] ?? $record['ipv6'];
		}
		if(count($ips) === 0){
			$ips = @gethostbynamel($host) ?: array();
		}
		return array_values(array_filter($ips));
	}
}
?>
