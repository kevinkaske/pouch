<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class TaxClassesWeightsTest extends DatabaseTestCase{
	private function taxClass(string $name): int{
		$now = date('Y-m-d H:i:s');
		return (int)$this->db->insert('tax_classes', array('name' => $name, 'created_at' => $now, 'updated_at' => $now));
	}

	private function classRate(int $class, string $country, ?string $region, string $name, int $bps): void{
		$now = date('Y-m-d H:i:s');
		$this->db->insert('tax_rates', array('tax_class_id' => $class, 'country' => $country, 'region' => $region, 'name' => $name, 'rate_bps' => $bps, 'created_at' => $now, 'updated_at' => $now));
	}

	public function testAClassUsesItsOwnRateAndFallsBackToTheStandardRate(): void{
		$this->taxRate('US', 'IL', 'Sales tax', 1000);
		$this->taxRate('*', null, 'Tax', 500);
		$food = $this->taxClass('Food');
		$exempt = $this->taxClass('Exempt');
		$this->classRate($food, 'US', 'IL', 'Food tax', 100);
		$this->classRate($exempt, '*', null, 'Exempt', 0);

		$il = PouchTaxes::ratesFor($this->db, 'US', 'IL', array($food, $exempt, null));
		$this->assertSame(1000, (int)$il[0]['rate_bps']);
		$this->assertSame(100, (int)$il[$food]['rate_bps']);
		$this->assertSame(0, (int)$il[$exempt]['rate_bps']);
		//Food has no rate in Canada: the standard one applies
		$ca = PouchTaxes::ratesFor($this->db, 'CA', 'ON', array($food));
		$this->assertSame(500, (int)$ca[$food]['rate_bps']);
		$this->assertSame(1000, (int)PouchTaxes::rateFor($this->db, 'US', 'IL')['rate_bps'], 'the standard rate ignores classes');
	}

	public function testOrdersKeepEachLinesTaxAndRefundsUseIt(): void{
		$this->taxRate('US', null, 'Sales tax', 1000);
		$food = $this->taxClass('Food');
		$this->classRate($food, 'US', null, 'Sales tax', 0);
		$mug = $this->product(array('price_cents' => 2000, 'inventory' => 5, 'weight_grams' => 400));
		$jam = $this->product(array('price_cents' => 1000, 'inventory' => 5, 'tax_class_id' => $food, 'weight_grams' => 250));
		$items = array($mug => 1, $jam => 2);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);

		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		$this->assertSame(200, (int)$order['tax_cents'], 'only the mug is taxed');
		$this->assertSame('Sales tax', $order['tax_name']);
		$this->assertSame(1000, (int)$order['tax_rate_bps'], 'the one rate that charged tax');
		$this->assertSame(900, (int)$order['weight_grams']);
		$this->assertSame(4000 + 500 + 200, (int)$order['total_cents']);

		$this->db->where('order_id', $order['id']);
		$this->db->orderBy('id', 'asc');
		$items = $this->db->get('order_items');
		$this->assertSame(array(200, 0), array_map('intval', array_column($items, 'tax_cents')));
		$this->assertSame(array(1000, 0), array_map('intval', array_column($items, 'tax_rate_bps')));
		$this->assertEquals(2200, PouchRefunds::unitPaid($order, $items[0]));
		$this->assertEquals(1000, PouchRefunds::unitPaid($order, $items[1]));
	}

	public function testRatesByWeight(): void{
		$this->db->delete('shipping_rates');
		$this->db->delete('shipping_zones');
		list($light, $heavy, $any) = $this->zone('US', 'US', array(array('Light', 500, null), array('Heavy', 1500, null), array('Pickup', 0, null)));
		$this->db->where('id', $light);
		$this->db->update('shipping_rates', array('max_weight_grams' => 1000));
		$this->db->where('id', $heavy);
		$this->db->update('shipping_rates', array('min_weight_grams' => 1001, 'max_weight_grams' => 20000));

		$rates = PouchShipping::zoneFor($this->db, 'US', 'IL')['rates'];
		$this->assertSame(array('Light', 'Pickup'), array_column(PouchShipping::available($rates, 1000), 'name'));
		$this->assertSame(array('Heavy', 'Pickup'), array_column(PouchShipping::available($rates, 1001), 'name'));
		$this->assertSame('up to 1 kg', PouchShipping::weightRange($rates[0], 'kg'));
		$this->assertSame('1.001 kg to 20 kg', PouchShipping::weightRange($rates[1], 'kg'));

		$this->db->where('id', $any);
		$this->db->delete('shipping_rates');
		$anvil = $this->product(array('price_cents' => 5000, 'inventory' => 5, 'weight_grams' => 30000));
		$items = array($anvil => 1);
		try{
			PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
			$this->fail('An order heavier than every rate should not be placed');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('of this weight', $e->getMessage());
		}

		//A variant's own weight wins over its product's
		$tote = $this->product(array('price_cents' => 1000, 'inventory' => 0, 'weight_grams' => 300, 'options_json' => json_encode(array(array('name' => 'Size', 'values' => array('S', 'L'))))));
		$now = date('Y-m-d H:i:s');
		$small = (int)$this->db->insert('product_variants', array('product_id' => $tote, 'option1' => 'S', 'price_cents' => 1000, 'inventory' => 5, 'position' => 0, 'created_at' => $now, 'updated_at' => $now));
		$large = (int)$this->db->insert('product_variants', array('product_id' => $tote, 'option1' => 'L', 'price_cents' => 1000, 'inventory' => 5, 'weight_grams' => 900, 'position' => 1, 'created_at' => $now, 'updated_at' => $now));
		$items = array($tote.':'.$small => 1, $tote.':'.$large => 1);
		list($lines) = (new PouchCart($items))->lines($this->db);
		$this->assertSame(1200, PouchCart::weight($lines));
	}

	public function testWeightAndClassValidation(): void{
		$this->assertSame(454, PouchWeight::parse('1', 'lb'));
		$this->assertSame(1500, PouchWeight::parse('1.5 kg', 'kg'));
		$this->assertNull(PouchWeight::parse('', 'kg'));
		$this->assertFalse(PouchWeight::parse('-1', 'kg'));
		$this->assertFalse(PouchWeight::parse('heavy', 'kg'));
		$this->assertSame('1', PouchWeight::toInput(454, 'lb'));
		$this->assertSame('1,500 g', PouchWeight::format(1500, 'g'));

		list(, $rates, $errors) = PouchShipping::validateZone($this->db, array('name' => 'Canada', 'places' => 'Canada', 'rates' => array(
			array('name' => 'Small', 'price' => '5', 'max_weight' => '2'),
			array('name' => 'Big', 'price' => '9', 'min_weight' => '5', 'max_weight' => '3'),
			array('name' => 'Odd', 'price' => '9', 'min_weight' => 'lots'),
		)), null, 'kg');
		$this->assertSame(2000, $rates[0]['max_weight_grams']);
		$this->assertArrayHasKey('rates_1_max_weight', $errors);
		$this->assertArrayHasKey('rates_2_min_weight', $errors);

		$existing = array($this->taxClass('Books') => 'Books');
		list($classes, $errors) = PouchTaxes::validateClasses(array(array('id' => (string)array_key_first($existing), 'name' => 'Books'), array('name' => 'standard'), array('name' => 'BOOKS'), array('name' => '')), $existing);
		$this->assertCount(3, $classes);
		$this->assertArrayHasKey('class_1_name', $errors);
		$this->assertArrayHasKey('class_2_name', $errors);

		//Two classes can swap names in one save
		$a = $this->taxClass('A');
		$b = $this->taxClass('B');
		PouchTaxes::saveClasses($this->db, array(array('id' => $a, 'name' => 'B'), array('id' => $b, 'name' => 'A'), array('id' => null, 'name' => 'C')));
		$this->assertSame(array($b => 'A', $a => 'B'), array_slice(PouchTaxes::classes($this->db), 0, 2, true));
		$this->assertCount(3, PouchTaxes::classes($this->db), 'Books was left out, so it was removed');

		list($rates, $errors) = PouchTaxes::validate(array(
			array('place' => 'Canada', 'name' => 'GST', 'rate' => '5'),
			array('place' => 'Canada', 'class' => (string)$a, 'name' => 'GST', 'rate' => '0'),
			array('place' => 'Canada', 'class' => (string)$a, 'name' => 'GST', 'rate' => '1'),
			array('place' => 'Canada', 'class' => '999', 'name' => 'Gone', 'rate' => '1'),
		), PouchTaxes::classes($this->db));
		$this->assertCount(3, $rates, 'the removed class\'s row is dropped');
		$this->assertSame(array('tax_2_place'), array_keys($errors));

		$product_id = $this->product(array('weight_grams' => 500, 'tax_class_id' => $a));
		list($clean, $errors) = PouchCatalog::validateProduct($this->db, array('name' => 'Thing', 'price' => '5', 'status' => 'active'), $product_id);
		$this->assertArrayNotHasKey('weight_grams', $clean, 'left out, so kept');
		$this->assertArrayNotHasKey('tax_class_id', $clean);
		list($clean, $errors) = PouchCatalog::validateProduct($this->db, array('name' => 'Thing', 'price' => '5', 'status' => 'active', 'weight' => '2', 'tax_class_id' => '999'), $product_id, false, 'kg');
		$this->assertSame(2000, $clean['weight_grams']);
		$this->assertArrayHasKey('tax_class_id', $errors);
	}
}
