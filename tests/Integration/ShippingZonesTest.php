<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class ShippingZonesTest extends DatabaseTestCase{
	private function customerIn(string $country, string $region = ''): array{
		list($clean, $errors) = PouchOrders::validateCustomer(array(
			'email' => 'shopper@example.com', 'customer_name' => 'Sam Shopper', 'address_line1' => '1 Main St',
			'city' => 'Springfield', 'postal_code' => '12345', 'country' => $country, 'region' => $region,
		));
		$this->assertSame(array(), $errors);
		return $clean;
	}

	private function order(array $placed): array{
		$this->db->where('id', $placed['id']);
		return $this->db->getOne('orders');
	}

	private function cart(int $product, int $quantity = 1): PouchCart{
		$items = array($product => $quantity);
		return new PouchCart($items);
	}

	public function testTheMostSpecificZoneAndRateApply(): void{
		$this->db->delete('shipping_zones');
		list($standard, $express) = $this->zone('Domestic', 'US', array(array('Standard', 500, 5000), array('Express', 1500, null)));
		list($remote) = $this->zone('Remote', 'US-AK,US-HI', array(array('Island', 2500, null)));
		$this->zone('Canada', 'CA', array(array('Standard', 1200, null)));

		$this->assertSame('Domestic', PouchShipping::zoneFor($this->db, 'US', 'CA')['name']);
		$this->assertSame('Remote', PouchShipping::zoneFor($this->db, 'US', 'HI')['name']);
		$this->assertSame('Canada', PouchShipping::zoneFor($this->db, 'CA', 'ON')['name']);
		$this->assertNull(PouchShipping::zoneFor($this->db, 'GB', ''), 'no zone, no shipping');

		$product = $this->product(array('price_cents' => 2000));
		$order = $this->order(PouchOrders::place($this->db, $this->cart($product), $this->customerIn('US', 'California'), PouchSettings::DEFAULTS, 'manual', null, $express));
		$this->assertSame('CA', $order['region'], 'state names are stored as codes');
		$this->assertSame('Express', $order['shipping_rate_name']);
		$this->assertSame(1500, (int)$order['shipping_cents']);

		$order = $this->order(PouchOrders::place($this->db, $this->cart($product, 3), $this->customerIn('US', 'TX'), PouchSettings::DEFAULTS));
		$this->assertSame('Standard', $order['shipping_rate_name'], 'the first rate when none is chosen');
		$this->assertSame(0, (int)$order['shipping_cents'], 'free over 50.00');

		try{
			PouchOrders::place($this->db, $this->cart($product), $this->customerIn('US', 'HI'), PouchSettings::DEFAULTS, 'manual', null, $standard);
			$this->fail('A rate from another zone should be refused');
		}catch(PouchCheckoutException $e){
			$this->assertSame('Choose a shipping method.', $e->getMessage());
		}
		try{
			PouchOrders::place($this->db, $this->cart($product), $this->customerIn('GB', 'Kent'), PouchSettings::DEFAULTS);
			$this->fail('Places outside every zone should be refused');
		}catch(PouchCheckoutException $e){
			$this->assertSame('Sorry, we don\'t ship to United Kingdom yet.', $e->getMessage());
		}
		$this->assertSame(2, (int)$this->db->getValue('orders', 'COUNT(*)'), 'refused orders save nothing');
		$this->assertNotNull($remote);
	}

	public function testRegionsAreCheckedForCountriesWithAList(): void{
		list(, $errors) = PouchOrders::validateCustomer(array('email' => 'a@example.com', 'customer_name' => 'A', 'address_line1' => '1 St', 'city' => 'X', 'postal_code' => '1', 'country' => 'US', 'region' => 'Narnia'));
		$this->assertSame('Choose a state.', $errors['region']);
		list($clean, $errors) = PouchOrders::validateCustomer(array('email' => 'a@example.com', 'customer_name' => 'A', 'address_line1' => '1 St', 'city' => 'X', 'postal_code' => '1', 'country' => 'GB', 'region' => 'Kent'));
		$this->assertSame(array(), $errors);
		$this->assertSame('Kent', $clean['region']);
	}

	public function testTaxUsesTheAddresssRate(): void{
		$this->taxRate('US', null, 'Sales tax', 0);
		$this->taxRate('US', 'CA', 'Sales tax', 725);
		$this->taxRate('*', null, 'VAT', 2000);
		$product = $this->product(array('price_cents' => 10000));

		$order = $this->order(PouchOrders::place($this->db, $this->cart($product), $this->customerIn('US', 'CA'), PouchSettings::DEFAULTS));
		$this->assertSame(725, (int)$order['tax_cents']);
		$this->assertSame('Sales tax', $order['tax_name']);
		$this->assertSame(725, (int)$order['tax_rate_bps']);
		$this->assertSame(10000 + 500 + 725, (int)$order['total_cents']);
		$this->assertSame('Sales tax (7.25%)', PouchOrders::taxLabel($order));

		$order = $this->order(PouchOrders::place($this->db, $this->cart($product), $this->customerIn('US', 'OR'), PouchSettings::DEFAULTS));
		$this->assertSame(0, (int)$order['tax_cents'], 'the US rate of 0 beats Everywhere else');
		$this->assertNull($order['tax_name']);

		$settings = array_merge(PouchSettings::DEFAULTS, array('prices_include_tax' => '1', 'tax_shipping' => '1'));
		$order = $this->order(PouchOrders::place($this->db, $this->cart($product), $this->customerIn('FR'), $settings));
		$this->assertSame(1750, (int)$order['tax_cents'], '20% inside 105.00');
		$this->assertSame(1, (int)$order['tax_included']);
		$this->assertSame(10500, (int)$order['total_cents']);
		$this->assertSame('Includes VAT (20%)', PouchOrders::taxLabel($order));
	}

	public function testZonesValidateAndSave(): void{
		list($zone, $rates, $errors) = PouchShipping::validateZone($this->db, array(
			'name' => 'North America', 'places' => 'United States, canada, Hawaii',
			'rates' => array(array('name' => 'Standard', 'price' => '5', 'free_over' => '75'), array('name' => '', 'price' => '', 'free_over' => ''), array('name' => 'Express', 'price' => '15.00')),
		));
		$this->assertSame(array(), $errors);
		$this->assertSame('US,CA,US-HI', $zone['places']);
		$id = PouchShipping::saveZone($this->db, $zone, $rates);
		$saved = PouchShipping::zoneFor($this->db, 'US', 'NY');
		$this->assertSame($id, (int)$saved['id']);
		$this->assertSame(array('Standard', 'Express'), array_column($saved['rates'], 'name'));
		$this->assertSame(7500, (int)$saved['rates'][0]['free_over_cents']);

		//Editing keeps rate ids, and rates left out are removed
		$standard = $saved['rates'][0]['id'];
		list($zone, $rates, $errors) = PouchShipping::validateZone($this->db, array(
			'name' => 'North America', 'places' => 'United States, Canada',
			'rates' => array(array('id' => $standard, 'name' => 'Ground', 'price' => '6', 'free_over' => '')),
		), $id);
		$this->assertSame(array(), $errors);
		PouchShipping::saveZone($this->db, $zone, $rates, $id);
		$saved = PouchShipping::zoneFor($this->db, 'CA', 'BC');
		$this->assertSame(array(array($standard, 'Ground', 600)), array_map(function($r){ return array($r['id'], $r['name'], (int)$r['price_cents']); }, $saved['rates']));

		list(, , $errors) = PouchShipping::validateZone($this->db, array('name' => 'Overlap', 'places' => 'Canada, Neverland', 'rates' => array()));
		$this->assertStringContainsString('"Neverland"', $errors['places']);
		list(, , $errors) = PouchShipping::validateZone($this->db, array('name' => '', 'places' => 'Canada', 'rates' => array(array('name' => 'Std', 'price' => 'x'), array('name' => 'std', 'price' => '1'))));
		$this->assertSame(array('name', 'places', 'rates_0_price', 'rates_1_name'), array_keys($errors));
		$this->assertStringContainsString('Canada (in North America)', $errors['places']);
		list(, , $errors) = PouchShipping::validateZone($this->db, array('name' => 'Empty', 'places' => 'Mexico', 'rates' => array()));
		$this->assertArrayHasKey('rates_0_name', $errors);
	}
}
