<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class ApiWebhooksTest extends DatabaseTestCase{
	private function endpoint(array $events): int{
		return PouchWebhooks::create($this->db, array('url' => 'https://hooks.example.com/pouch', 'events' => $events), null);
	}

	private function deliveries(?string $event = null): array{
		if($event !== null){
			$this->db->where('event', $event);
		}
		$this->db->orderBy('id', 'asc');
		return $this->db->get('webhook_deliveries');
	}

	public function testKeysAreHashedAndChecked(): void{
		list($id, $token) = PouchApiKeys::create($this->db, array('name' => 'Sync', 'access' => 'read'), null);
		$this->assertMatchesRegularExpression('/^pouch_[a-f0-9]{48}$/', $token);
		$this->db->where('id', $id);
		$row = $this->db->getOne('api_keys');
		$this->assertSame(hash('sha256', $token), $row['token_hash']);
		$this->assertStringNotContainsString(substr($token, 12), json_encode($row), 'only the prefix is stored');

		$key = PouchApiKeys::authenticate($this->db, 'Bearer '.$token);
		$this->assertSame($id, (int)$key['id']);
		$this->assertNotNull($key['last_used_at'] ?? PouchApiKeys::authenticate($this->db, 'Bearer '.$token)['last_used_at']);
		$this->assertNull(PouchApiKeys::authenticate($this->db, $token), 'needs the Bearer scheme');
		$this->assertNull(PouchApiKeys::authenticate($this->db, 'Bearer pouch_'.str_repeat('0', 48)));
		$this->assertNull(PouchApiKeys::authenticate($this->db, null));

		$this->assertTrue(PouchApiKeys::delete($this->db, $id));
		$this->assertNull(PouchApiKeys::authenticate($this->db, 'Bearer '.$token), 'deleted keys stop working');
	}

	public function testOrderEventsAreQueuedForEndpointsThatListen(): void{
		$this->endpoint(array('order.created', 'order.paid', 'order.fulfilled'));
		$this->endpoint(array('inventory.low'));
		$product = $this->product(array('name' => 'Mug', 'inventory' => 5));
		$items = array($product => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);

		$created = $this->deliveries('order.created');
		$this->assertCount(1, $created, 'only the endpoint that listens gets it');
		$payload = json_decode($created[0]['payload'], true);
		$this->assertSame('order.created', $payload['type']);
		$this->assertSame($payload['id'], $created[0]['event_id']);
		$this->assertSame((int)$placed['number'], $payload['data']['number']);
		$this->assertSame('pending', $payload['data']['status']);
		$this->assertSame('Mug', $payload['data']['items'][0]['name']);
		$this->assertArrayNotHasKey('access_token', $payload['data']);

		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'fulfilled', null, array('tracking_carrier' => 'UPS', 'tracking_number' => '1Z', 'tracking_url' => ''));
		$this->assertSame('paid', json_decode($this->deliveries('order.paid')[0]['payload'], true)['data']['status']);
		$fulfilled = json_decode($this->deliveries('order.fulfilled')[0]['payload'], true)['data'];
		$this->assertSame('1Z', $fulfilled['tracking']['number']);
		$this->assertCount(0, $this->deliveries('inventory.low'), '5 → 4 stays above the level');
	}

	public function testNothingIsQueuedWhenTheChangeIsRolledBack(): void{
		$this->endpoint(array('order.created', 'inventory.updated'));
		$product = $this->product(array('inventory' => 5));
		$this->db->startTransaction();
		PouchInventory::record($this->db, $product, null, -1, 'adjusted', null, null, 4);
		$this->assertCount(1, $this->deliveries(), 'queued inside the transaction');
		$this->db->rollback();
		$this->assertCount(0, $this->deliveries(), 'and gone with it');
	}

	public function testStockChangesAndLowStock(): void{
		$this->endpoint(array('inventory.updated', 'inventory.low'));
		$product = $this->product(array('name' => 'Cup', 'sku' => 'CUP-1', 'inventory' => 6));
		$this->db->where('id', $product);
		$row = $this->db->getOne('products');

		list($after, $error) = PouchInventory::change($this->db, $row, null, null, -2, 'api');
		$this->assertNull($error);
		$this->assertSame(4, $after);
		list($after) = PouchInventory::change($this->db, $row, null, 2, null, 'api');
		$this->assertSame(2, $after);
		list($after, $error) = PouchInventory::change($this->db, $row, null, null, -5, 'api');
		$this->assertNull($after);
		$this->assertStringContainsString('-3', $error);
		$this->assertSame(2, $this->inventory($product), 'a refused change changes nothing');

		$updates = array_map(function($d){ return json_decode($d['payload'], true)['data']; }, $this->deliveries('inventory.updated'));
		$this->assertSame(array(-2, -2), array_column($updates, 'change'));
		$this->assertSame(array(4, 2), array_column($updates, 'inventory'));
		$this->assertSame('CUP-1', $updates[0]['sku']);
		$this->assertSame('api', $updates[0]['reason']);
		$low = $this->deliveries('inventory.low');
		$this->assertCount(1, $low, 'only the change that crossed the level');
		$this->assertSame(3, json_decode($low[0]['payload'], true)['data']['low_stock_threshold']);

		$untracked = $this->product(array('track_inventory' => 0));
		$this->db->where('id', $untracked);
		list(, $error) = PouchInventory::change($this->db, $this->db->getOne('products'), null, 3, null, 'api');
		$this->assertStringContainsString('doesn\'t track stock', $error);
	}

	public function testDeliveriesAreRetriedThenFail(): void{
		$this->endpoint(array('order.created'));
		$id = PouchWebhooks::queueTest($this->db, array('id' => $this->db->getValue('webhooks', 'MAX(id)')));
		$sent = array();
		PoochHttp::fake(function($request) use (&$sent){
			$sent[] = $request['headers'];
			return array(500, '');
		});

		$this->assertFalse(PouchWebhooks::attempt($this->db, $id, array()));
		$this->assertSame('ping', $sent[0]['Pouch-Event']);
		$this->assertSame((string)$id, $sent[0]['Pouch-Delivery']);
		$this->db->where('id', $id);
		$row = $this->db->getOne('webhook_deliveries');
		$this->assertTrue(PouchWebhooks::verify($row['payload'], $sent[0]['Pouch-Signature'], $this->db->getValue('webhooks', 'secret')));
		$this->assertSame('pending', $row['status']);
		$this->assertSame(500, (int)$row['response_code']);
		$this->assertStringContainsString('2xx', $row['last_error']);
		$this->assertNull(PouchWebhooks::attempt($this->db, $id, array()), 'not due again yet');

		//Use up the remaining attempts
		for($i = 0; $i < count(PouchWebhooks::RETRY_DELAYS); $i++){
			$this->db->where('id', $id);
			$this->db->update('webhook_deliveries', array('next_attempt_at' => date('Y-m-d H:i:s', time() - 1)));
			PouchWebhooks::attempt($this->db, $id, array());
		}
		$this->db->where('id', $id);
		$row = $this->db->getOne('webhook_deliveries');
		$this->assertSame('failed', $row['status']);
		$this->assertSame(6, (int)$row['attempts']);

		$this->assertTrue(PouchWebhooks::redeliver($this->db, $row));
		PoochHttp::fake(function(){ return array(204, ''); });
		$this->assertTrue(PouchWebhooks::attempt($this->db, $id, array()));
		PoochHttp::fake(null);
		$this->db->where('id', $id);
		$row = $this->db->getOne('webhook_deliveries');
		$this->assertSame('delivered', $row['status']);
		$this->assertNotNull($row['delivered_at']);
		$this->assertFalse(PouchWebhooks::redeliver($this->db, $row), 'delivered events aren\'t resent');
	}

	public function testRemovingAnEndpointRemovesItsDeliveries(): void{
		$id = $this->endpoint(array('order.created'));
		PouchWebhooks::queueTest($this->db, array('id' => $id));
		$this->assertTrue(PouchWebhooks::delete($this->db, $id));
		$this->assertCount(0, $this->deliveries());
	}

	public function testApiShapes(): void{
		$options = array(array('name' => 'Size', 'values' => array('S', 'M')));
		$id = $this->product(array('name' => 'Tee', 'slug' => 'tee', 'options_json' => json_encode($options), 'sku' => null));
		PouchVariants::sync($this->db, $id, $options, array(), array('price_cents' => 1500, 'inventory' => 2));
		PouchVariants::syncProduct($this->db, $id);
		$this->db->where('id', $id);
		$product = PouchApi::product($this->db, $this->db->getOne('products'), 'https://shop.test');
		$this->assertSame('https://shop.test/products/tee', $product['url']);
		$this->assertSame(array('Size'), $product['options']);
		$this->assertSame(array('S'), $product['variants'][0]['options']);
		$this->assertSame(1500, $product['variants'][0]['price_cents']);
		$this->assertSame(4, $product['inventory']);

		$customer = PouchCustomers::findOrCreate($this->db, 'pat@example.com');
		$shown = PouchApi::customer($this->db, $customer);
		$this->assertSame('pat@example.com', $shown['email']);
		$this->assertNull($shown['address']);
		$this->assertSame(0, $shown['orders_count']);
	}
}
