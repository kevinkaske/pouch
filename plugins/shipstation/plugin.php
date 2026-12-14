<?php
//ShipStation as a "Custom Store". ShipStation calls the plugin's address,
///plugins/shipstation, signed in with the username and password set here
//(HTTP Basic, or the SS-UserName and SS-Password query parameters):
//  GET  ?action=export&start_date=MM/dd/yyyy HH:mm&end_date=...&page=N
//       Paid orders that ship and changed in that time, as XML, a page at a time
//  POST ?action=shipnotify&order_number=...&carrier=...&service=...&tracking_number=...
//       A label was made: the order is marked fulfilled with its tracking
final class ShipStationPlugin extends PouchPlugin{
	const PAGE_SIZE = 100;
	const DATE_FORMAT = 'm/d/Y H:i';
	//How Pouch's order statuses appear in ShipStation, which asks for them when connecting
	const STATUSES = array(
		'Awaiting Payment' => 'pending',
		'Awaiting Shipment' => 'paid',
		'Shipped' => 'fulfilled',
		'Cancelled' => 'cancelled',
		'On-Hold' => 'on-hold',
	);

	public function settingsFields(){
		return array(
			'username' => array('label' => 'Username', 'required' => true, 'max' => 100,
				'hint' => 'You choose this. ShipStation signs in to your store with it.'),
			'password' => array('label' => 'Password', 'type' => 'secret', 'required' => true, 'min' => 16, 'max' => 100,
				'hint' => 'At least 16 characters. Use one you don\'t use anywhere else, such as one from a password manager.'),
			'notify_customer' => array('label' => 'Email customers when ShipStation ships their order', 'type' => 'checkbox', 'default' => true,
				'hint' => 'Turn this off if ShipStation sends its own shipping emails.'),
		);
	}

	public function adminDetails(PouchPluginContext $context){
		$state = $context->state();
		$export = isset($state['last_export_at'])
			? formatDate($state['last_export_at']).' ('.(int)($state['last_export_orders'] ?? 0).' '.((int)($state['last_export_orders'] ?? 0) === 1 ? 'order' : 'orders').')'
			: 'Not yet';
		$shipped = isset($state['last_shipment_at'])
			? 'Order '.$state['last_shipment_order'].', '.formatDate($state['last_shipment_at'])
			: 'Not yet';
		return array(
			array('label' => 'URL to custom XML page', 'value' => $context->url(), 'copy' => true, 'hint' => 'Paste this into ShipStation when you connect the store.'),
			array('label' => 'Last order download', 'value' => $export),
			array('label' => 'Last shipment from ShipStation', 'value' => $shipped),
		);
	}

	public function setupSteps(PouchPluginContext $context){
		$statuses = array();
		foreach(self::STATUSES as $theirs => $ours){
			$statuses[] = $theirs.': '.$ours;
		}
		return array(
			'Choose a username and password below, save them, and turn the plugin on.',
			'In ShipStation, open Settings → Selling Channels → Store Setup, choose Connect a Store, then Custom Store.',
			'Paste the URL to custom XML page from this page, and enter the same username and password.',
			'Enter the order statuses as Pouch names them: '.implode(' · ', $statuses).'. Pouch doesn\'t use the last one.',
			'Test the connection, then connect. ShipStation downloads paid orders on its own schedule. Choose Update All Stores in ShipStation to fetch them now.',
		);
	}

	public function handleRequest(PouchPluginRequest $request, PouchPluginContext $context){
		if(!$this->signedIn($request)){
			return PouchPluginResponse::text(401, 'Sign in with the username and password from the ShipStation plugin in your Pouch admin.')
				->withHeader('WWW-Authenticate', 'Basic realm="ShipStation", charset="UTF-8"');
		}
		$action = strtolower((string)$request->query('action'));
		if($action === 'export' && in_array($request->method, array('GET', 'HEAD'), true)){
			return $this->export($request, $context);
		}
		if($action === 'shipnotify' && $request->method === 'POST'){
			return $this->shipNotify($request, $context);
		}
		return PouchPluginResponse::text(400, 'ShipStation asks for action=export (GET) or action=shipnotify (POST).');
	}

	//The request signed in with this plugin's username and password
	public function signedIn(PouchPluginRequest $request){
		$username = (string)$this->setting('username');
		$password = (string)$this->setting('password');
		if($username === '' || $password === ''){
			return false;
		}
		if($request->username !== null){
			$given = array($request->username, (string)$request->password);
		}else{
			$given = array((string)$request->query('SS-UserName'), (string)$request->query('SS-Password'));
		}
		//Both are checked, so a wrong username takes as long as a wrong password
		$user_ok = hash_equals($username, $given[0]);
		$password_ok = hash_equals($password, $given[1]);
		return $user_ok && $password_ok;
	}

	//GET ?action=export
	private function export(PouchPluginRequest $request, PouchPluginContext $context){
		$start = self::parseDate($request->query('start_date'));
		$end = self::parseDate($request->query('end_date'));
		if($start === null || $end === null || $end < $start){
			return PouchPluginResponse::text(400, 'Send start_date and end_date as MM/dd/yyyy HH:mm.');
		}
		$page = (string)($request->query('page') ?? '1');
		$page = ctype_digit($page) && (int)$page > 0 ? (int)$page : 1;
		list($orders, $total) = self::changedOrders($context->db, $start, $end, $page);
		if($page === 1){
			$context->saveState(array('last_export_at' => date('Y-m-d H:i:s'), 'last_export_orders' => $total));
		}
		return PouchPluginResponse::xml(self::ordersXml($context->db, $orders, max(1, (int)ceil($total / self::PAGE_SIZE))));
	}

	//Paid orders that ship and changed between $start and $end (Unix times), a
	//page at a time. Returns array($orders, $total).
	public static function changedOrders($db, $start, $end, $page){
		//ShipStation doesn't say which time zone its dates are in, so look a day
		//either side. It matches orders by OrderID, so it updates an order it
		//already has instead of adding it twice.
		$from = date('Y-m-d H:i:s', $start - 86400);
		$to = date('Y-m-d H:i:s', $end + 86400 + 59);
		$where = function() use ($db, $from, $to){
			$db->where('requires_shipping', 1);
			$db->where('paid_at', null, 'IS NOT');
			$db->where('updated_at', array($from, $to), 'BETWEEN');
		};
		$where();
		$total = (int)$db->getValue('orders', 'COUNT(*)');
		$where();
		$db->orderBy('id', 'asc');
		return array($db->get('orders', array(($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE)), $total);
	}

	//"12/31/2026 17:05" (seconds and AM/PM allowed) as a Unix time in the store's time zone, or null
	public static function parseDate($value){
		if(!is_string($value) || preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?\s*([AaPp][Mm])?)?$#', trim($value), $m) !== 1){
			return null;
		}
		$hour = (int)($m[4] ?? 0);
		$minute = (int)($m[5] ?? 0);
		$second = (int)($m[6] ?? 0);
		$meridiem = strtolower($m[7] ?? '');
		if($meridiem !== ''){
			if($hour < 1 || $hour > 12){
				return null;
			}
			$hour = $hour % 12 + ($meridiem === 'pm' ? 12 : 0);
		}
		if(!checkdate((int)$m[1], (int)$m[2], (int)$m[3]) || $hour > 23 || $minute > 59 || $second > 59){
			return null;
		}
		return mktime($hour, $minute, $second, (int)$m[1], (int)$m[2], (int)$m[3]);
	}

	//The <Orders> document ShipStation reads
	public static function ordersXml($db, array $orders, $pages){
		$items = self::items($db, array_column($orders, 'id'));
		$xml = new XMLWriter();
		$xml->openMemory();
		$xml->setIndent(true);
		$xml->startDocument('1.0', 'UTF-8');
		$xml->startElement('Orders');
		$xml->writeAttribute('pages', (string)(int)$pages);
		foreach($orders as $order){
			self::writeOrder($xml, $order, $items[(int)$order['id']] ?? array());
		}
		$xml->endElement();
		$xml->endDocument();
		return $xml->outputMemory();
	}

	private static function writeOrder(XMLWriter $xml, array $order, array $items){
		$xml->startElement('Order');
		self::element($xml, 'OrderID', $order['id'], 50);
		self::element($xml, 'OrderNumber', $order['number'], 50);
		self::element($xml, 'OrderDate', self::date($order['created_at']));
		self::element($xml, 'OrderStatus', $order['status'], 50);
		self::element($xml, 'LastModified', self::date($order['updated_at']));
		self::optional($xml, 'ShippingMethod', $order['shipping_rate_name'], 100);
		self::optional($xml, 'PaymentMethod', $order['payment_method'], 50);
		self::element($xml, 'OrderTotal', self::money($order['total_cents']));
		self::element($xml, 'TaxAmount', self::money($order['tax_cents']));
		self::element($xml, 'ShippingAmount', self::money($order['shipping_cents']));
		self::optional($xml, 'CustomerNotes', $order['notes'], 1000);

		$xml->startElement('Customer');
		self::element($xml, 'CustomerCode', $order['email'], 100);
		$xml->startElement('BillTo');
		self::element($xml, 'Name', $order['customer_name'], 100);
		self::optional($xml, 'Phone', $order['phone'], 50);
		self::optional($xml, 'Email', $order['email'], 100);
		$xml->endElement();
		$xml->startElement('ShipTo');
		self::element($xml, 'Name', $order['customer_name'], 100);
		self::element($xml, 'Address1', $order['address_line1'], 200);
		self::optional($xml, 'Address2', $order['address_line2'], 200);
		self::element($xml, 'City', $order['city'], 100);
		self::optional($xml, 'State', $order['region'], 100);
		self::element($xml, 'PostalCode', $order['postal_code'], 50);
		self::element($xml, 'Country', $order['country'], 2);
		self::optional($xml, 'Phone', $order['phone'], 50);
		$xml->endElement();
		$xml->endElement();

		$xml->startElement('Items');
		foreach($items as $item){
			$xml->startElement('Item');
			self::element($xml, 'LineItemID', $item['id'], 50);
			self::element($xml, 'SKU', $item['sku'], 100);
			self::element($xml, 'Name', $item['name'], 200);
			self::optional($xml, 'ImageUrl', $item['image_url']);
			if($item['weight_grams'] !== null){
				self::element($xml, 'Weight', (string)(int)$item['weight_grams']);
				self::element($xml, 'WeightUnits', 'Grams');
			}
			self::element($xml, 'Quantity', (string)(int)$item['quantity']);
			self::element($xml, 'UnitPrice', self::money($item['unit_price_cents']));
			if(count($item['options']) > 0){
				$xml->startElement('Options');
				foreach($item['options'] as list($name, $value)){
					$xml->startElement('Option');
					self::element($xml, 'Name', $name, 100);
					self::element($xml, 'Value', $value, 100);
					$xml->endElement();
				}
				$xml->endElement();
			}
			$xml->endElement();
		}
		//A discount is a line of its own, so the items still add up to the total
		if((int)$order['discount_cents'] > 0){
			$xml->startElement('Item');
			self::element($xml, 'SKU', '');
			self::element($xml, 'Name', 'Discount'.($order['discount_code'] !== null ? ' ('.$order['discount_code'].')' : ''), 200);
			self::element($xml, 'Quantity', '1');
			self::element($xml, 'UnitPrice', self::money(-(int)$order['discount_cents']));
			self::element($xml, 'Adjustment', 'true');
			$xml->endElement();
		}
		$xml->endElement();
		$xml->endElement();
	}

	//The items that ship for each order, by order id, with their weight (per
	//unit, as the product is now), picture and options
	private static function items($db, array $order_ids){
		if(count($order_ids) === 0){
			return array();
		}
		$db->where('order_id', $order_ids, 'IN');
		$db->where('is_digital', 0);
		$db->where('is_gift_card', 0);
		$db->orderBy('id', 'asc');
		$rows = $db->get('order_items');

		$products = array();
		$product_ids = array_values(array_unique(array_filter(array_column($rows, 'product_id'))));
		if(count($product_ids) > 0){
			$db->where('id', $product_ids, 'IN');
			foreach($db->get('products', null, array('id', 'weight_grams', 'options_json')) as $product){
				$products[(int)$product['id']] = $product;
			}
			$db->where('product_id', $product_ids, 'IN');
			$db->orderBy('position', 'asc');
			$db->orderBy('id', 'asc');
			foreach($db->get('product_images', null, array('id', 'product_id', 'path')) as $image){
				$products[(int)$image['product_id']]['images'][(int)$image['id']] = $image['path'];
			}
		}
		$variants = array();
		$variant_ids = array_values(array_unique(array_filter(array_column($rows, 'variant_id'))));
		if(count($variant_ids) > 0){
			$db->where('id', $variant_ids, 'IN');
			foreach($db->get('product_variants', null, array('id', 'weight_grams', 'image_id')) as $variant){
				$variants[(int)$variant['id']] = $variant;
			}
		}

		$items = array();
		foreach($rows as $row){
			$product = $row['product_id'] !== null ? ($products[(int)$row['product_id']] ?? null) : null;
			$variant = $row['variant_id'] !== null ? ($variants[(int)$row['variant_id']] ?? null) : null;
			$weight = $variant['weight_grams'] ?? null;
			$weight = $weight ?? ($product['weight_grams'] ?? null);
			$images = $product['images'] ?? array();
			$image = $variant !== null && $variant['image_id'] !== null && isset($images[(int)$variant['image_id']]) ? $images[(int)$variant['image_id']] : (count($images) > 0 ? reset($images) : null);
			$items[(int)$row['order_id']][] = array(
				'id' => (int)$row['id'],
				'sku' => (string)$row['sku'],
				'name' => $row['name'],
				'image_url' => $image === null ? null : appUrl('/'.$image),
				'weight_grams' => $weight === null ? null : (int)$weight,
				'quantity' => (int)$row['quantity'],
				'unit_price_cents' => (int)$row['unit_price_cents'],
				'options' => self::options($product, $row['variant_name']),
			);
		}
		return $items;
	}

	//array(array('Size', 'Small'), ...) from an item's "Small / Blue". The
	//names come from the product's options; without them, it's one "Variant".
	private static function options(?array $product, $variant_name){
		if(!is_string($variant_name) || trim($variant_name) === ''){
			return array();
		}
		$values = explode(' / ', $variant_name);
		$names = array_column($product === null ? array() : PouchVariants::options($product), 'name');
		if(count($names) !== count($values)){
			return array(array('Variant', $variant_name));
		}
		return array_map(null, $names, $values);
	}

	//POST ?action=shipnotify
	private function shipNotify(PouchPluginRequest $request, PouchPluginContext $context){
		$db = $context->db;
		$notice = self::parseShipNotice($request->body);
		$pick = function($param, $element) use ($request, $notice){
			$value = trim((string)$request->query($param));
			return $value !== '' ? $value : ($notice[$element] ?? '');
		};
		$number = $pick('order_number', 'OrderNumber');
		$carrier = $pick('carrier', 'Carrier');
		$service = $pick('service', 'Service');
		$tracking_number = $pick('tracking_number', 'TrackingNumber');
		if($number === ''){
			return PouchPluginResponse::text(400, 'Send the order_number.');
		}
		$db->where('number', $number);
		$order = $db->getOne('orders');
		if(!$order){
			return PouchPluginResponse::text(404, 'This store has no order '.$number.'.');
		}

		$tracking = self::tracking($carrier, $tracking_number);
		$via = 'ShipStation'.($service !== '' ? ' ('.$service.')' : '');
		if($order['status'] === 'paid'){
			if(!PouchOrders::changeStatus($db, $order, 'fulfilled', null, $tracking, 'Marked as fulfilled by '.$via.'.')){
				return PouchPluginResponse::text(409, 'Order '.$number.' changed while this was saved. Send it again.');
			}
			if($this->setting('notify_customer')){
				$context->notify('orderShipped', $order['id']);
			}
		}elseif($order['status'] === 'fulfilled'){
			//Another label for an order that already shipped, such as a reprint
			if($tracking['tracking_number'] !== '' && $tracking['tracking_number'] !== (string)$order['tracking_number']){
				PouchOrders::updateTracking($db, $order, $tracking);
			}
		}else{
			PouchOrders::addNote($db, $order, $via.' reported that it shipped this order, but the order is '.strtolower(PouchOrders::label($order['status'])).', so Pouch left it as it is.');
			return PouchPluginResponse::text(409, 'Order '.$number.' is '.strtolower(PouchOrders::label($order['status'])).', so it can\'t be marked as shipped.');
		}
		$context->saveState(array('last_shipment_at' => date('Y-m-d H:i:s'), 'last_shipment_order' => $order['number']));
		return PouchPluginResponse::text(200, 'OK');
	}

	//The top-level fields of a <ShipNotice> body, by element name
	public static function parseShipNotice($body){
		if(!is_string($body) || trim($body) === ''){
			return array();
		}
		$errors = libxml_use_internal_errors(true);
		$xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($errors);
		if($xml === false){
			return array();
		}
		$fields = array();
		foreach(array('OrderNumber', 'OrderID', 'Carrier', 'Service', 'TrackingNumber', 'ShipDate') as $name){
			if(isset($xml->$name)){
				$fields[$name] = trim((string)$xml->$name);
			}
		}
		return $fields;
	}

	//Tracking details for PouchOrders, with a link for the common carriers
	public static function tracking($carrier, $number){
		$number = mb_substr(trim((string)$number), 0, 120);
		$carrier = $number === '' ? '' : mb_substr(trim((string)$carrier), 0, 60);
		$name = strtolower($carrier);
		$code = rawurlencode($number);
		$url = '';
		if($number !== ''){
			if(strpos($name, 'usps') !== false || strpos($name, 'stamps') !== false){
				$url = 'https://tools.usps.com/go/TrackConfirmAction?tLabels='.$code;
			}elseif(strpos($name, 'ups') !== false){
				$url = 'https://www.ups.com/track?tracknum='.$code;
			}elseif(strpos($name, 'fedex') !== false){
				$url = 'https://www.fedex.com/fedextrack/?trknbr='.$code;
			}elseif(strpos($name, 'dhl') !== false){
				$url = 'https://www.dhl.com/global-en/home/tracking/tracking-express.html?tracking-id='.$code;
			}
		}
		return array('tracking_carrier' => $carrier, 'tracking_number' => $number, 'tracking_url' => $url);
	}

	//1999 => "19.99", -500 => "-5.00"
	public static function money($cents){
		$cents = (int)$cents;
		return ($cents < 0 ? '-' : '').PouchMoney::toDecimalString(abs($cents));
	}

	private static function date($datetime){
		return $datetime === null ? '' : date(self::DATE_FORMAT, strtotime($datetime));
	}

	private static function element(XMLWriter $xml, $name, $value, $max = null){
		$xml->writeElement($name, self::text($value, $max));
	}

	private static function optional(XMLWriter $xml, $name, $value, $max = null){
		if($value !== null && trim((string)$value) !== ''){
			self::element($xml, $name, $value, $max);
		}
	}

	//Text XML can hold, cut to ShipStation's limit
	private static function text($value, $max){
		$text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$value) ?? '';
		return $max === null ? $text : mb_substr($text, 0, $max);
	}
}
?>
