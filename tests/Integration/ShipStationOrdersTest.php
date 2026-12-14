<?php
require_once __DIR__.'/DatabaseTestCase.php';

//The ShipStation plugin against a real database: the orders it exports (checked
//against ShipStation's schema) and the shipment notices it receives
final class ShipStationOrdersTest extends DatabaseTestCase{
	const USERNAME = 'ss-user';
	const PASSWORD = 'a-long-password-123';

	private $plugin;
	private $address;

	protected function setUp(): void{
		global $config;
		parent::setUp();
		PouchPlugins::forget();
		PouchMail::$transport = new \Symfony\Component\Mailer\Transport\NullTransport();
		$this->address = $config['address'] ?? null;
		$config['address'] = 'https://shop.example.com';
		PouchPlugins::saveSettings($this->db, 'shipstation', array('username' => self::USERNAME, 'password' => self::PASSWORD, 'notify_customer' => true));
		PouchPlugins::setEnabled($this->db, 'shipstation', true);
		$this->plugin = PouchPlugins::enabledPlugin($this->db, 'shipstation');
	}

	protected function tearDown(): void{
		global $config;
		$config['address'] = $this->address;
		PouchMail::$transport = null;
		PouchPlugins::forget();
	}

	private function call(string $method, array $query, string $body = ''): PouchPluginResponse{
		$context = new PouchPluginContext($this->db, 'shipstation', PouchSettings::all($this->db), array('mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test'));
		return $this->plugin->handleRequest(new PouchPluginRequest($method, $query, array(), $body, self::USERNAME, self::PASSWORD), $context);
	}

	private function export(int $page = 1): PouchPluginResponse{
		return $this->call('GET', array('action' => 'export', 'start_date' => date('m/d/Y H:i', time() - 3600), 'end_date' => date('m/d/Y H:i'), 'page' => (string)$page));
	}

	private function place(array $lines, string $status = 'paid'): array{
		$items = array();
		$cart = new PouchCart($items);
		foreach($lines as $line){
			$this->assertTrue($cart->add($line[0], $line[1], $line[2] ?? null));
		}
		$placed = PouchOrders::place($this->db, $cart, array_merge($this->customer(), array('phone' => '555-0100', 'notes' => 'Leave it at the door')), PouchSettings::DEFAULTS);
		if($status !== 'pending'){
			$this->db->where('id', $placed['id']);
			PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		}
		return $this->order($placed['id']);
	}

	private function order(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function timeline(array $order): string{
		return implode("\n", array_column(PouchOrders::events($this->db, $order['id']), 'message'));
	}

	private function xml(PouchPluginResponse $response): SimpleXMLElement{
		$this->assertSame(200, $response->status, $response->body);
		$this->assertStringStartsWith('application/xml', $response->headers['Content-Type']);
		$dom = new DOMDocument();
		$dom->loadXML($response->body);
		$this->assertTrue($dom->schemaValidate(ROOT.'/tests/fixtures/shipstation-orders.xsd'), 'ShipStation\'s schema accepts it');
		return simplexml_load_string($response->body);
	}

	public function testPaidOrdersThatShipAreExported(): void{
		$options = array(array('name' => 'Color', 'values' => array('Natural')), array('name' => 'Size', 'values' => array('Small', 'Large')));
		$tote = $this->product(array('name' => 'Canvas & Co. tote', 'price_cents' => 2500, 'weight_grams' => 400, 'options_json' => json_encode($options), 'sku' => null));
		PouchVariants::sync($this->db, $tote, $options, array(), array('price_cents' => 2500, 'inventory' => 5));
		$large = PouchVariants::forProduct($this->db, $tote)[1];
		$this->db->where('id', $large['id']);
		$this->db->update('product_variants', array('sku' => 'TOTE-NAT-L', 'weight_grams' => 450));
		$image = $this->db->insert('product_images', array('product_id' => $tote, 'path' => 'uploads/products/tote.jpg', 'position' => 0, 'created_at' => date('Y-m-d H:i:s')));
		$mug = $this->product(array('name' => 'Mug', 'sku' => 'MUG', 'price_cents' => 1200));
		$pattern = $this->product(array('name' => 'Pattern', 'is_digital' => 1, 'track_inventory' => 0, 'price_cents' => 800));

		$order = $this->place(array(array($tote, 1, $large['id']), array($mug, 2), array($pattern, 1)));
		$this->db->where('id', $order['id']);
		$this->db->update('orders', array('discount_code' => 'SAVE5', 'discount_cents' => 500));
		$this->place(array(array($mug, 1)), 'pending');
		$digital_only = $this->place(array(array($pattern, 1)));
		$this->assertSame('fulfilled', $digital_only['status'], 'nothing to ship');

		$xml = $this->xml($this->export());
		$this->assertSame('1', (string)$xml['pages']);
		$this->assertCount(1, $xml->Order, 'unpaid orders and orders with nothing to ship are left out');
		$o = $xml->Order[0];
		$this->assertSame((string)$order['id'], (string)$o->OrderID);
		$this->assertSame((string)$order['number'], (string)$o->OrderNumber);
		$this->assertSame('paid', (string)$o->OrderStatus);
		$this->assertSame(date('m/d/Y H:i', strtotime($order['created_at'])), (string)$o->OrderDate);
		$this->assertSame(PouchMoney::toDecimalString($order['total_cents']), (string)$o->OrderTotal);
		$this->assertSame('5.00', (string)$o->ShippingAmount);
		$this->assertSame('Standard', (string)$o->ShippingMethod);
		$this->assertSame('Leave it at the door', (string)$o->CustomerNotes);
		$this->assertSame('shopper@example.com', (string)$o->Customer->CustomerCode);
		$this->assertSame('Sam Shopper', (string)$o->Customer->ShipTo->Name);
		$this->assertSame('1 Main St', (string)$o->Customer->ShipTo->Address1);
		$this->assertSame('IL', (string)$o->Customer->ShipTo->State);
		$this->assertSame('US', (string)$o->Customer->ShipTo->Country);
		$this->assertSame('555-0100', (string)$o->Customer->ShipTo->Phone);

		$items = $o->Items->Item;
		$this->assertCount(3, $items, 'the tote, the mug and the discount; not the download');
		$this->assertSame('TOTE-NAT-L', (string)$items[0]->SKU);
		$this->assertSame('Canvas & Co. tote', (string)$items[0]->Name);
		$this->assertSame('450', (string)$items[0]->Weight, 'the variant\'s weight');
		$this->assertSame('Grams', (string)$items[0]->WeightUnits);
		$this->assertSame('https://shop.example.com/uploads/products/tote.jpg', (string)$items[0]->ImageUrl);
		$this->assertSame('25.00', (string)$items[0]->UnitPrice);
		$this->assertSame(array('Color' => 'Natural', 'Size' => 'Large'), array_combine(
			array_map('strval', iterator_to_array($items[0]->Options->xpath('Option/Name'), false)),
			array_map('strval', iterator_to_array($items[0]->Options->xpath('Option/Value'), false))
		));
		$this->assertSame('MUG', (string)$items[1]->SKU);
		$this->assertSame('2', (string)$items[1]->Quantity);
		$this->assertSame(0, count($items[1]->Weight), 'no weight set');
		$this->assertSame('true', (string)$items[2]->Adjustment);
		$this->assertSame('-5.00', (string)$items[2]->UnitPrice);
		$this->assertSame('Discount (SAVE5)', (string)$items[2]->Name);
		$this->assertSame(1, (int)PouchPlugins::state($this->db, 'shipstation')['last_export_orders']);
		$this->assertNotNull($image);
	}

	public function testOrdersComeAPageAtATimeAndOnlyWhenTheyChanged(): void{
		$mug = $this->product(array('price_cents' => 1000, 'inventory' => 500));
		for($i = 0; $i < ShipStationPlugin::PAGE_SIZE + 1; $i++){
			$this->place(array(array($mug, 1)));
		}
		$first = $this->xml($this->export());
		$this->assertSame('2', (string)$first['pages']);
		$this->assertCount(ShipStationPlugin::PAGE_SIZE, $first->Order);
		$second = $this->xml($this->export(2));
		$this->assertCount(1, $second->Order);
		$this->assertCount(0, $this->xml($this->export(3))->Order);

		$this->db->update('orders', array('updated_at' => date('Y-m-d H:i:s', time() - 3 * 86400)));
		$this->assertCount(0, $this->xml($this->export())->Order, 'changed before the window');
		$this->db->update('orders', array('updated_at' => date('Y-m-d H:i:s', time() - 3600 - 80000)));
		$this->assertCount(ShipStationPlugin::PAGE_SIZE, $this->xml($this->export())->Order, 'a day either side, for ShipStation\'s time zone');

		$this->assertSame(400, $this->call('GET', array('action' => 'export', 'start_date' => '2026-01-01', 'end_date' => '01/02/2026 00:00'))->status);
		$this->assertSame(400, $this->call('GET', array('action' => 'export', 'start_date' => '01/02/2026 00:00', 'end_date' => '01/01/2026 00:00'))->status, 'the end comes after the start');
	}

	public function testAShipmentMarksTheOrderFulfilledWithTracking(): void{
		$order = $this->place(array(array($this->product(), 1)));
		$body = '<?xml version="1.0" encoding="utf-8"?><ShipNotice><OrderNumber>'.$order['number'].'</OrderNumber><Carrier>USPS</Carrier><Service>Priority Mail</Service><TrackingNumber>9400111</TrackingNumber></ShipNotice>';
		$response = $this->call('POST', array('action' => 'shipnotify', 'order_number' => (string)$order['number'], 'carrier' => 'USPS', 'service' => 'USPS Priority Mail', 'tracking_number' => '9400111'), $body);
		$this->assertSame(200, $response->status, $response->body);

		$order = $this->order($order['id']);
		$this->assertSame('fulfilled', $order['status']);
		$this->assertSame('USPS', $order['tracking_carrier']);
		$this->assertSame('9400111', $order['tracking_number']);
		$this->assertSame('https://tools.usps.com/go/TrackConfirmAction?tLabels=9400111', $order['tracking_url']);
		$this->assertStringContainsString('Marked as fulfilled by ShipStation (USPS Priority Mail). USPS 9400111', $this->timeline($order));
		$this->db->where('to_email', 'shopper@example.com');
		$this->db->where('subject', '%has shipped', 'LIKE');
		$this->assertSame(1, (int)$this->db->getValue('email_messages', 'COUNT(*)'), 'the customer is told');
		$this->assertSame((string)$order['number'], (string)PouchPlugins::state($this->db, 'shipstation')['last_shipment_order']);

		//A second label for it updates the tracking without emailing again
		$this->assertSame(200, $this->call('POST', array('action' => 'shipnotify', 'order_number' => (string)$order['number'], 'carrier' => 'UPS', 'tracking_number' => '1Z999'))->status);
		$order = $this->order($order['id']);
		$this->assertSame('1Z999', $order['tracking_number']);
		$this->assertSame('https://www.ups.com/track?tracknum=1Z999', $order['tracking_url']);
		$this->assertSame(1, (int)$this->db->getValue('email_messages', 'COUNT(*)'));
		$this->assertSame(200, $this->call('POST', array('action' => 'shipnotify', 'order_number' => (string)$order['number'], 'carrier' => 'UPS', 'tracking_number' => '1Z999'))->status, 'the same notice again changes nothing');
	}

	public function testTheNoticeBodyIsUsedWhenTheQueryLeavesThingsOut(): void{
		PouchPlugins::saveSettings($this->db, 'shipstation', array('username' => self::USERNAME, 'password' => self::PASSWORD, 'notify_customer' => false));
		$this->plugin = PouchPlugins::enabledPlugin($this->db, 'shipstation');
		$order = $this->place(array(array($this->product(), 1)));
		$body = '<ShipNotice><OrderNumber>'.$order['number'].'</OrderNumber><Carrier>FedEx</Carrier><TrackingNumber>7777</TrackingNumber></ShipNotice>';
		$this->assertSame(200, $this->call('POST', array('action' => 'shipnotify'), $body)->status);
		$order = $this->order($order['id']);
		$this->assertSame('fulfilled', $order['status']);
		$this->assertSame('FedEx', $order['tracking_carrier']);
		$this->assertSame(0, (int)$this->db->getValue('email_messages', 'COUNT(*)'), 'emails turned off');
	}

	public function testShipmentsForOrdersThatCantShipAreRefused(): void{
		$this->assertSame(404, $this->call('POST', array('action' => 'shipnotify', 'order_number' => '999999'))->status);
		$this->assertSame(400, $this->call('POST', array('action' => 'shipnotify'))->status);

		$order = $this->place(array(array($this->product(), 1)));
		PouchOrders::changeStatus($this->db, $order, 'cancelled');
		$response = $this->call('POST', array('action' => 'shipnotify', 'order_number' => (string)$order['number'], 'tracking_number' => '1'));
		$this->assertSame(409, $response->status);
		$this->assertStringContainsString('cancelled', $response->body);
		$this->assertSame('cancelled', $this->order($order['id'])['status']);
		$this->assertStringContainsString('ShipStation reported that it shipped this order, but the order is cancelled', $this->timeline($order), 'noted on the order for the merchant');
	}
}
