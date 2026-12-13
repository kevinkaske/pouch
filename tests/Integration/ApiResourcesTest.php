<?php
require_once __DIR__.'/DatabaseTestCase.php';

//The API's categories, discounts, refunds, returns and rate limit (the parts
//that don't need an HTTP request)
final class ApiResourcesTest extends DatabaseTestCase{
	public function testCategoryBodies(): void{
		list($input, $errors) = PouchApi::categoryInput(array('name' => 'Bags', 'position' => 2), null);
		$this->assertSame(array(), $errors);
		list($clean, $errors) = PouchCatalog::validateCategory($this->db, $input);
		$this->assertSame(array(), $errors);
		$this->assertSame('bags', $clean['slug']);
		$this->assertSame(2, $clean['position']);
		$id = $this->db->insert('categories', $clean + array('created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		$this->product(array('category_id' => $id));
		$this->db->where('id', $id);
		$category = $this->db->getOne('categories');
		$shown = PouchApi::category($this->db, $category, 'https://shop.example.com');
		$this->assertSame('bags', $shown['handle']);
		$this->assertSame(1, $shown['products_count']);
		$this->assertSame('https://shop.example.com/category/bags', $shown['url']);

		//An update keeps what isn't sent
		list($input) = PouchApi::categoryInput(array('description' => 'Totes and more'), $category);
		$this->assertSame('Bags', $input['name']);
		$this->assertSame('2', $input['position']);

		list(, $errors) = PouchApi::categoryInput(array('name' => 5, 'position' => '1', 'colour' => 'red'), null);
		$this->assertSame(array('name', 'position', 'colour'), array_keys($errors));
	}

	public function testDiscountBodiesRoundTrip(): void{
		list($input, $errors) = PouchApi::discountInput(array('code' => 'spring15', 'kind' => 'percent', 'percent_bps' => 1550, 'ends_on' => '2027-01-31', 'usage_limit' => 100), null);
		$this->assertSame(array(), $errors);
		list($clean, $errors) = PouchDiscounts::validate($this->db, $input);
		$this->assertSame(array(), $errors);
		$this->assertSame(1550, $clean['value']);
		$this->assertSame(1, $clean['active'], 'new discounts are active unless told otherwise');
		$id = $this->db->insert('discounts', $clean + array('created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		$this->db->where('id', $id);
		$discount = $this->db->getOne('discounts');
		$shown = PouchApi::discount($discount);
		$this->assertSame('SPRING15', $shown['code']);
		$this->assertSame(1550, $shown['percent_bps']);
		$this->assertNull($shown['amount_cents']);
		$this->assertSame('2027-01-31', $shown['ends_on']);

		//Turning it off keeps everything else
		list($input) = PouchApi::discountInput(array('active' => false), $discount);
		list($clean, $errors) = PouchDiscounts::validate($this->db, $input, $id);
		$this->assertSame(array(), $errors);
		$this->assertSame(0, $clean['active']);
		$this->assertSame(1550, $clean['value']);
		$this->assertSame('2027-01-31 23:59:59', $clean['ends_at']);
		$this->assertSame(100, $clean['usage_limit']);

		list($input) = PouchApi::discountInput(array('code' => 'X', 'kind' => 'fixed'), null);
		$errors = PouchApi::discountErrors(PouchDiscounts::validate($this->db, $input)[1]);
		$this->assertSame(array('code', 'amount_cents'), array_keys($errors));
	}

	public function testRefundBodies(): void{
		list($input, $errors) = PouchApi::refundInput(array('amount_cents' => 1250, 'items' => array(array('order_item_id' => 3, 'quantity' => 1)), 'restock' => true));
		$this->assertSame(array(), $errors);
		$this->assertSame('12.50', $input['amount']);
		$this->assertSame(array(3 => '1'), $input['quantity']);
		$this->assertSame('1', $input['notify'], 'customers are emailed by default');
		$this->assertSame('original', $input['to']);

		list(, $errors) = PouchApi::refundInput(array('amount_cents' => '12', 'to' => 'cash', 'items' => array(array('id' => 3))));
		$this->assertSame(array('amount_cents', 'to', 'items'), array_keys($errors));
	}

	public function testRateLimitPerKeyPerMinute(): void{
		list($id) = PouchApiKeys::create($this->db, array('name' => 'Sync', 'access' => 'read'), null);
		list($other) = PouchApiKeys::create($this->db, array('name' => 'Other', 'access' => 'read'), null);
		$key = array('id' => $id);
		$now = 1800000000; //a minute boundary
		$this->assertSame(array(true, 2, 60), PouchApiKeys::hit($this->db, $key, 3, $now));
		$this->assertSame(array(true, 1, 50), PouchApiKeys::hit($this->db, $key, 3, $now + 10));
		$this->assertSame(array(true, 0, 50), PouchApiKeys::hit($this->db, $key, 3, $now + 10));
		$this->assertSame(array(false, 0, 1), PouchApiKeys::hit($this->db, $key, 3, $now + 59));
		$this->assertTrue(PouchApiKeys::hit($this->db, array('id' => $other), 3, $now + 59)[0], 'each key has its own count');
		$this->assertSame(array(true, 2, 60), PouchApiKeys::hit($this->db, $key, 3, $now + 60), 'a new minute starts again');
		$this->assertSame(array(true, null, 60), PouchApiKeys::hit($this->db, $key, 0, $now), '0 is no limit');
	}

	public function testReturnRequestEvents(): void{
		PouchWebhooks::create($this->db, array('url' => 'https://hooks.example.com/pouch', 'events' => array('return.requested', 'return.updated')), null);
		$product = $this->product(array('name' => 'Mug'));
		$items = array($product => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, 'manual');
		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		$this->db->where('order_id', $order['id']);
		$item_id = (int)$this->db->getValue('order_items', 'id');

		$id = PouchReturns::create($this->db, $order, array('items' => array($item_id => 1), 'reason' => 'Too big', 'refund_to' => 'original'));
		$request = PouchReturns::find($this->db, $id);
		$this->assertTrue(PouchReturns::decide($this->db, $request, 'approved', 'Send it back', null));

		$this->db->orderBy('id', 'asc');
		$deliveries = $this->db->get('webhook_deliveries');
		$this->assertSame(array('return.requested', 'return.updated'), array_column($deliveries, 'event'));
		$data = json_decode($deliveries[1]['payload'], true)['data'];
		$this->assertSame('approved', $data['status']);
		$this->assertSame($order['number'], $data['order_number']);
		$this->assertSame(array(array('order_item_id' => $item_id, 'name' => 'Mug', 'variant_name' => null, 'quantity' => 1, 'exchange_variant_id' => null)), $data['items']);
	}
}
