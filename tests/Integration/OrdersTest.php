<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class OrdersTest extends DatabaseTestCase{
	public function testPlacingAnOrderSavesItAndTakesStock(): void{
		$a = $this->product(array('price_cents' => 2500, 'inventory' => 5));
		$b = $this->product(array('price_cents' => 1000, 'track_inventory' => 0, 'inventory' => 0));
		$items = array();
		$cart = new PouchCart($items);
		$cart->add($a, 2);
		$cart->add($b, 1);
		$settings = array_merge(PouchSettings::DEFAULTS, array('shipping_flat_cents' => '500', 'tax_rate_bps' => '1000'));

		$placed = PouchOrders::place($this->db, $cart, $this->customer(), $settings);

		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		$this->assertSame('pending', $order['status']);
		$this->assertSame((string)(1000 + $placed['id']), $order['number']);
		$this->assertSame(6000, (int)$order['subtotal_cents']);
		$this->assertSame(600, (int)$order['tax_cents']);
		$this->assertSame(7100, (int)$order['total_cents']);
		$this->assertSame(64, strlen($order['access_token']));
		$this->assertSame(3, $this->inventory($a));
		$this->assertSame(0, $this->inventory($b), 'untracked products are not decremented');
		$this->db->where('order_id', $placed['id']);
		$this->assertSame(2, $this->db->getValue('order_items', 'COUNT(*)'));
		$this->assertTrue($cart->isEmpty());
	}

	public function testCartAboveStockIsRefusedAndNothingIsSaved(): void{
		$a = $this->product(array('inventory' => 1));
		$items = array($a => 3);
		$cart = new PouchCart($items);
		try{
			PouchOrders::place($this->db, $cart, $this->customer(), PouchSettings::DEFAULTS);
			$this->fail('Expected a checkout exception');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('Only 1', $e->getMessage());
		}
		$this->assertSame(0, $this->db->getValue('orders', 'COUNT(*)'));
		$this->assertSame(1, $this->inventory($a));
		$this->assertSame(array($a => 1), $items, 'the cart is reduced to what is in stock');
	}

	public function testStockTakenByAnotherShopperRollsBackTheWholeOrder(): void{
		$a = $this->product(array('inventory' => 5));
		$b = $this->product(array('inventory' => 5));
		$items = array($a => 1, $b => 2);
		$cart = new PouchCart($items);
		//Another checkout takes the stock for $b after this cart was read: simulate
		//it by emptying $b's stock just before Pouch takes it.
		$db = new class($this->db, $b) {
			public function __construct(private $db, private $steal){}
			public function __get($name){ return $this->db->$name; }
			public function __set($name, $value){ $this->db->$name = $value; }
			public function __call($name, $args){
				if($name === 'update' && $args[0] === 'products'){
					//Right before stock is taken, another shopper buys all of $b
					$this->db->rawQuery('UPDATE products SET inventory = 0 WHERE id = ?', array($this->steal));
				}
				return $this->db->$name(...$args);
			}
		};
		try{
			PouchOrders::place($db, $cart, $this->customer(), PouchSettings::DEFAULTS);
			$this->fail('Expected a checkout exception');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('sold out', $e->getMessage());
		}
		$this->assertSame(0, $this->db->getValue('orders', 'COUNT(*)'), 'the order was rolled back');
		$this->assertSame(5, $this->inventory($a), 'stock taken earlier in the order was put back by the rollback');
		$this->assertFalse($cart->isEmpty(), 'the cart is kept so the shopper can review it');
	}

	public function testCancellingReturnsStockOnce(): void{
		$a = $this->product(array('inventory' => 4));
		$items = array($a => 3);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->assertSame(1, $this->inventory($a));

		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		$this->assertTrue(PouchOrders::changeStatus($this->db, $order, 'cancelled'));
		$this->assertSame(4, $this->inventory($a));

		//The same stale row can't cancel (and restock) twice
		$this->assertFalse(PouchOrders::changeStatus($this->db, $order, 'cancelled'));
		$this->assertSame(4, $this->inventory($a));
	}

	public function testDisallowedTransitionChangesNothing(): void{
		$a = $this->product();
		$items = array($a => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		$this->assertFalse(PouchOrders::changeStatus($this->db, $order, 'fulfilled'));
		$this->db->where('id', $placed['id']);
		$this->assertSame('pending', $this->db->getValue('orders', 'status'));
	}

	public function testSampleDataLoadsOnceAndDeletesSafely(): void{
		$this->assertSame(count(PouchSampleData::PRODUCTS), PouchSampleData::load($this->db));
		$this->assertSame(0, PouchSampleData::load($this->db), 'loading again adds nothing');
		$this->assertTrue(PouchSampleData::exists($this->db));

		//A sample product on an order is archived, not deleted
		$this->db->where('sku', 'SAMPLE-TOTE');
		$tote = (int)$this->db->getValue('products', 'id');
		$items = array($tote => 1);
		PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);

		$deleted = PouchSampleData::delete($this->db);
		$this->assertSame(count(PouchSampleData::PRODUCTS) - 1, $deleted);
		$this->db->where('id', $tote);
		$this->assertSame('archived', $this->db->getValue('products', 'status'));
		$this->assertSame(0, $this->db->getValue('categories', 'COUNT(*)'));
	}

	public function testFulfillingRecordsTrackingTimestampsAndTimeline(): void{
		$admin_id = $this->db->insert('admin_users', array('name' => 'Pat Admin', 'email' => 'pat@example.com', 'password_hash' => 'x', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		$this->db->where('id', $admin_id);
		$admin = $this->db->getOne('admin_users');
		$a = $this->product();
		$items = array($a => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$order = $this->order($placed['id']);

		$this->assertTrue(PouchOrders::changeStatus($this->db, $order, 'paid', $admin));
		list($tracking) = PouchOrders::validateTracking(array('tracking_carrier' => 'UPS', 'tracking_number' => '1Z999'));
		$this->assertTrue(PouchOrders::changeStatus($this->db, $this->order($placed['id']), 'fulfilled', $admin, $tracking));

		$order = $this->order($placed['id']);
		$this->assertNotNull($order['paid_at']);
		$this->assertNotNull($order['fulfilled_at']);
		$this->assertSame('UPS', $order['tracking_carrier']);
		$this->assertSame('1Z999', $order['tracking_number']);
		$this->assertNull($order['tracking_url']);

		$this->assertNull(PouchOrders::addNote($this->db, $order, 'Customer asked for gift wrap.', $admin));
		$this->assertNotNull(PouchOrders::addNote($this->db, $order, '   ', $admin), 'empty notes are refused');

		$events = PouchOrders::events($this->db, $placed['id']);
		$this->assertSame(array('note', 'status', 'status', 'placed'), array_column($events, 'kind'));
		$this->assertSame('Marked as fulfilled. UPS 1Z999', $events[1]['message']);
		$this->assertSame('Pat Admin', $events[0]['admin_name']);
		$this->assertNull($events[3]['admin_name']);

		PouchOrders::updateTracking($this->db, $order, array('tracking_number' => ''), $admin);
		$order = $this->order($placed['id']);
		$this->assertNull($order['tracking_number']);
		$this->assertNull($order['tracking_carrier'], 'clearing the number clears the carrier too');
	}

	private function order(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}
}
