<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class InventoryTest extends DatabaseTestCase{
	private function movements(int $product_id): array{
		return PouchInventory::history($this->db, $product_id);
	}

	public function testLowStockIsReportedWhenAnOrderCrossesTheLevel(): void{
		$product = $this->product(array('name' => 'Mug', 'inventory' => 5));
		$untracked = $this->product(array('inventory' => 0, 'track_inventory' => 0));
		$items = array($product => 1, $untracked => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->assertSame(array(), $placed['low_stock'], '5 → 4 stays above 3');

		$items = array($product => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->assertSame(array(array('product_id' => $product, 'name' => 'Mug', 'variant_name' => null, 'inventory' => 2)), $placed['low_stock']);

		$items = array($product => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->assertSame(array(), $placed['low_stock'], 'only the order that crosses the level reports it');

		$moves = $this->movements($product);
		$this->assertSame(array(-1, -2, -1), array_reverse(array_map('intval', array_column($moves, 'change'))));
		$this->assertSame(array(4, 2, 1), array_reverse(array_map('intval', array_column($moves, 'quantity_after'))));
		$this->assertSame('order', $moves[0]['reason']);
		$this->assertNotNull($moves[0]['order_number']);
		$this->assertCount(0, $this->movements($untracked), 'untracked products have no history');

		//Cancelling puts the stock back and says so
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'cancelled');
		$latest = $this->movements($product)[0];
		$this->assertSame('cancelled', $latest['reason']);
		$this->assertSame(1, (int)$latest['change']);
		$this->assertSame(2, (int)$latest['quantity_after']);
	}

	public function testVariantMovementsNameTheVariant(): void{
		$options = array(array('name' => 'Size', 'values' => array('S', 'M')));
		$id = $this->product(array('name' => 'Tee', 'options_json' => json_encode($options), 'sku' => null));
		PouchVariants::sync($this->db, $id, $options, array(), array('price_cents' => 1000, 'inventory' => 4));
		$small = PouchVariants::forProduct($this->db, $id)[0];
		$items = array($id.':'.$small['id'] => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), array_merge(PouchSettings::DEFAULTS, array('low_stock_threshold' => '2')));
		$this->assertSame('S', $placed['low_stock'][0]['variant_name']);
		$move = $this->movements($id)[0];
		$this->assertSame('S', $move['variant_name']);
		$this->assertSame((int)$small['id'], (int)$move['variant_id']);
		$this->assertSame(2, (int)$move['quantity_after']);
	}

	public function testSettingsValidateTheLevel(): void{
		$base = array('store_name' => 'S', 'currency' => 'USD', 'shipping_flat' => '5', 'tax_rate' => '0', 'payment_instructions' => 'Pay us', 'store_accent' => '#3E607B');
		list($clean, $errors) = PouchSettings::validate($base + array('low_stock_threshold' => '07'));
		$this->assertSame(array(), $errors);
		$this->assertSame('7', $clean['low_stock_threshold']);
		$this->assertSame('0', $clean['low_stock_alerts']);
		list(, $errors) = PouchSettings::validate($base + array('low_stock_threshold' => '-1'));
		$this->assertArrayHasKey('low_stock_threshold', $errors);
	}
}
