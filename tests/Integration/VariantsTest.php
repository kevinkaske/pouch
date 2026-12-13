<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class VariantsTest extends DatabaseTestCase{
	private function options(): array{
		return array(
			array('name' => 'Size', 'values' => array('S', 'M')),
			array('name' => 'Color', 'values' => array('Natural', 'Black')),
		);
	}

	//A product with Size × Color variants, each with 5 in stock
	private function productWithVariants(): array{
		$id = $this->product(array('name' => 'Tote', 'price_cents' => 2000, 'options_json' => json_encode($this->options()), 'sku' => null));
		PouchVariants::sync($this->db, $id, $this->options(), array(), array('price_cents' => 2000, 'inventory' => 5));
		$variants = PouchVariants::forProduct($this->db, $id);
		return array($id, $variants);
	}

	private function variant(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('product_variants');
	}

	private function productRow(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('products');
	}

	public function testOptionsAreValidated(): void{
		list($options, $errors) = PouchVariants::validateOptions(array(
			'option_name' => array(' Size ', 'Color', ''),
			'option_values' => array('S, M, m, , L', 'Red', ''),
		));
		$this->assertSame(array(), $errors);
		$this->assertSame(array(array('name' => 'Size', 'values' => array('S', 'M', 'L')), array('name' => 'Color', 'values' => array('Red'))), $options, 'blanks and repeats are dropped');

		list(, $errors) = PouchVariants::validateOptions(array('option_name' => array('Size', 'size'), 'option_values' => array('S', 'M')));
		$this->assertSame('Each option needs a different name.', $errors['option_1']);
		list(, $errors) = PouchVariants::validateOptions(array('option_name' => array(''), 'option_values' => array('S')));
		$this->assertArrayHasKey('option_0', $errors);
		list(, $errors) = PouchVariants::validateOptions(array('option_name' => array('Size'), 'option_values' => array(' , ')));
		$this->assertArrayHasKey('option_0', $errors);

		$many = implode(',', range(1, 11));
		list(, $errors) = PouchVariants::validateOptions(array('option_name' => array('A', 'B'), 'option_values' => array($many, $many)));
		$this->assertStringContainsString('121 variants', $errors['option_0']);
	}

	public function testCombinations(): void{
		$this->assertSame(array(array('S', 'Natural'), array('S', 'Black'), array('M', 'Natural'), array('M', 'Black')), PouchVariants::combinations($this->options()));
		$this->assertSame(array(), PouchVariants::combinations(array()));
	}

	public function testSyncKeepsMatchingVariantsAndListingValues(): void{
		list($id, $variants) = $this->productWithVariants();
		$this->assertCount(4, $variants);
		$this->assertSame('S / Natural', PouchVariants::label($variants[0]));
		$product = $this->productRow($id);
		$this->assertSame(20, (int)$product['inventory'], 'the product keeps the total stock');
		$this->assertSame(2000, (int)$product['max_price_cents']);

		//Edit one variant, add a size, drop a color
		$medium_natural = $variants[2];
		$options = array(array('name' => 'Size', 'values' => array('S', 'M', 'L')), array('name' => 'Color', 'values' => array('Natural')));
		$added = PouchVariants::sync($this->db, $id, $options, array($medium_natural['id'] => array('price_cents' => 2400, 'compare_at_cents' => 3000, 'sku' => 'TOTE-MN', 'inventory' => 7, 'image_id' => null)), array('price_cents' => 1800, 'inventory' => 0));
		$this->assertSame(1, $added);
		$after = PouchVariants::forProduct($this->db, $id);
		$this->assertSame(array('S / Natural', 'M / Natural', 'L / Natural'), array_map(array('PouchVariants', 'label'), $after));
		$this->assertSame((int)$medium_natural['id'], (int)$after[1]['id'], 'a matching variant keeps its id');
		$this->assertSame(7, (int)$after[1]['inventory']);
		$this->assertSame(1800, (int)$after[2]['price_cents']);

		$product = $this->productRow($id);
		$this->assertSame(1800, (int)$product['price_cents'], 'listings show the lowest price');
		$this->assertSame(2400, (int)$product['max_price_cents']);
		$this->assertSame(12, (int)$product['inventory']);

		//Removing every option removes the variants
		PouchVariants::sync($this->db, $id, array(), array(), array('price_cents' => 0));
		$this->assertCount(0, PouchVariants::forProduct($this->db, $id));
		$this->assertNull($this->productRow($id)['max_price_cents']);
	}

	public function testRenamingAChoiceKeepsItsVariants(): void{
		list($id, $variants) = $this->productWithVariants();
		$this->db->where('id', $variants[0]['id']);
		$this->db->update('product_variants', array('sku' => 'TOTE-SN', 'price_cents' => 2500, 'inventory' => 9));
		$ids = array_map('intval', array_column($variants, 'id'));

		//"S" to "Small", "M" to "Medium", and "natural" only changes case
		$new = array(array('name' => 'Size', 'values' => array('Small', 'Medium')), array('name' => 'Colour', 'values' => array('NATURAL', 'Black')));
		$this->assertSame(3, PouchVariants::carryOver($this->db, $id, $this->options(), $new));
		$this->assertSame(0, PouchVariants::sync($this->db, $id, $new, array(), array('price_cents' => 0, 'inventory' => 0)));
		$after = PouchVariants::forProduct($this->db, $id);
		$this->assertSame($ids, array_map('intval', array_column($after, 'id')), 'the same variants');
		$this->assertSame('Small / NATURAL', PouchVariants::label($after[0]));
		$this->assertSame('TOTE-SN', $after[0]['sku']);
		$this->assertSame(9, (int)$after[0]['inventory']);
		$this->assertSame(2500, (int)$after[0]['price_cents']);

		//A choice added and another removed in different numbers isn't a rename
		$fewer = array(array('name' => 'Size', 'values' => array('Large')), $new[1]);
		$this->assertSame(0, PouchVariants::carryOver($this->db, $id, $new, array(array('name' => 'Size', 'values' => array('Small', 'Medium', 'Large', 'XL')), $new[1])));
		$this->assertSame(0, PouchVariants::carryOver($this->db, $id, $new, array(array('name' => 'Size', 'values' => array('Small')), $new[1])));
		unset($fewer);
	}

	public function testAddingAnOptionKeepsTheVariants(): void{
		$one = array(array('name' => 'Size', 'values' => array('S', 'M')));
		$id = $this->product(array('name' => 'Cap', 'options_json' => json_encode($one), 'sku' => null));
		PouchVariants::sync($this->db, $id, $one, array(), array('price_cents' => 2000, 'inventory' => 4));
		$before = array_map('intval', array_column(PouchVariants::forProduct($this->db, $id), 'id'));

		$two = array($one[0], array('name' => 'Color', 'values' => array('Red', 'Blue')));
		PouchVariants::carryOver($this->db, $id, $one, $two);
		$this->assertSame(2, PouchVariants::sync($this->db, $id, $two, array(), array('price_cents' => 2000, 'inventory' => 0)), 'only the blue ones are new');
		$after = PouchVariants::forProduct($this->db, $id);
		$this->assertSame(array('S / Red', 'S / Blue', 'M / Red', 'M / Blue'), array_map(array('PouchVariants', 'label'), $after));
		$this->assertSame($before, array((int)$after[0]['id'], (int)$after[2]['id']), 'the old variants became red');
		$this->assertSame(4, (int)$after[0]['inventory']);
	}

	public function testVariantFieldsAreValidated(): void{
		list($id, $variants) = $this->productWithVariants();
		$this->product(array('sku' => 'TAKEN'));
		$a = $variants[0]['id'];
		$b = $variants[1]['id'];
		list($clean, $errors) = PouchVariants::validateVariants($this->db, $variants, array('variants' => array(
			$a => array('price' => '12.50', 'compare_at' => '', 'sku' => 'NEW-1', 'inventory' => '3', 'image_id' => '999'),
			$b => array('price' => 'abc', 'compare_at' => '1.00', 'sku' => 'TAKEN', 'inventory' => '-1'),
		)), $id);
		$this->assertSame(array('price_cents' => 1250, 'compare_at_cents' => null, 'sku' => 'NEW-1', 'inventory' => 3, 'image_id' => null), $clean[$a], 'another product\'s image is ignored');
		$this->assertArrayHasKey('variant_'.$b.'_price', $errors);
		$this->assertStringContainsString('S / Black', $errors['variant_'.$b.'_price']);
		$this->assertArrayHasKey('variant_'.$b.'_sku', $errors);
		$this->assertArrayHasKey('variant_'.$b.'_inventory', $errors);

		//Two variants can't share a SKU, and products can't take a variant's SKU
		list(, $errors) = PouchVariants::validateVariants($this->db, $variants, array('variants' => array(
			$a => array('price' => '1', 'sku' => 'SAME'), $b => array('price' => '1', 'sku' => 'same'),
		)), $id);
		$this->assertArrayHasKey('variant_'.$b.'_sku', $errors);
		$this->db->where('id', $a);
		$this->db->update('product_variants', array('sku' => 'VARIANT-SKU'));
		$this->assertTrue(PouchCatalog::skuTaken($this->db, 'VARIANT-SKU', $this->product()));
		$this->assertFalse(PouchCatalog::skuTaken($this->db, 'VARIANT-SKU', $id), 'a product\'s own variants don\'t count');
	}

	public function testCartAndCheckoutUseTheVariant(): void{
		list($id, $variants) = $this->productWithVariants();
		$small_black = $variants[1];
		$this->db->where('id', $small_black['id']);
		$this->db->update('product_variants', array('price_cents' => 2500, 'inventory' => 2, 'sku' => 'TOTE-SB'));
		$plain = $this->product(array('price_cents' => 1000));

		$items = array();
		$cart = new PouchCart($items);
		$this->assertTrue($cart->add($id, 3, $small_black['id']));
		$this->assertTrue($cart->add($plain, 1));
		$this->assertTrue($cart->add($id, 1), 'the cart accepts it, but lines() drops it');
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		$this->assertCount(2, $lines);
		$this->assertSame($id.':'.$small_black['id'], $lines[0]['key']);
		$this->assertSame('S / Black', $lines[0]['variant_name']);
		$this->assertSame(2, $lines[0]['quantity'], 'clamped to the variant\'s stock');
		$this->assertSame(2 * 2500 + 1000, $subtotal);
		$this->assertCount(2, $notices);

		$placed = PouchOrders::place($this->db, $cart, $this->customer(), PouchSettings::DEFAULTS);
		$this->assertSame(0, (int)$this->variant($small_black['id'])['inventory']);
		$this->assertSame(15, (int)$this->productRow($id)['inventory'], 'the product total follows');
		$this->db->where('order_id', $placed['id']);
		$this->db->where('variant_id', $small_black['id']);
		$item = $this->db->getOne('order_items');
		$this->assertSame('Tote', $item['name']);
		$this->assertSame('S / Black', $item['variant_name']);
		$this->assertSame('TOTE-SB', $item['sku']);
		$this->assertSame(2500, (int)$item['unit_price_cents']);

		//Cancelling returns the stock to the variant
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'cancelled');
		$this->assertSame(2, (int)$this->variant($small_black['id'])['inventory']);
		$this->assertSame(17, (int)$this->productRow($id)['inventory']);
	}

	public function testVariantSellsOutWhenAnotherOrderGetsThereFirst(): void{
		list($id, $variants) = $this->productWithVariants();
		$items = array($id.':'.$variants[0]['id'] => 4);
		$cart = new PouchCart($items);
		$this->db->where('id', $variants[0]['id']);
		$this->db->update('product_variants', array('inventory' => 4));
		//4 fit when the cart is checked, then stock drops before the order is saved
		$this->db->mysqli()->query('CREATE TRIGGER pouch_test_steal BEFORE INSERT ON orders FOR EACH ROW UPDATE product_variants SET inventory = 1 WHERE id = '.(int)$variants[0]['id']);
		try{
			PouchOrders::place($this->db, $cart, $this->customer(), PouchSettings::DEFAULTS);
			$this->fail('The order should not be placed.');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('Tote (S / Natural) just sold out', $e->getMessage());
		}finally{
			$this->db->mysqli()->query('DROP TRIGGER IF EXISTS pouch_test_steal');
		}
		$this->assertSame(0, $this->db->getValue('orders', 'COUNT(*)'));
	}

	public function testSampleDataIncludesAProductWithVariants(): void{
		PouchSampleData::load($this->db);
		$this->db->where('slug', 'sample-linen-apron');
		$apron = $this->db->getOne('products');
		$this->assertCount(4, PouchVariants::forProduct($this->db, $apron['id']));
		$this->assertSame(3200, (int)$apron['price_cents']);
		$this->assertSame(3600, (int)$apron['max_price_cents']);
		$this->assertSame(15, (int)$apron['inventory']);
		$this->assertSame(array('SAMPLE-APRON-NAT-SM', 'SAMPLE-APRON-NAT-LXL', 'SAMPLE-APRON-SLA-SM', 'SAMPLE-APRON-SLA-LXL'), array_column(PouchVariants::forProduct($this->db, $apron['id']), 'sku'));

		//Prices, sale prices and stock follow the choices
		$this->db->where('slug', 'sample-zip-pouch');
		$zip = $this->db->getOne('products');
		$variants = array_column(PouchVariants::forProduct($this->db, $zip['id']), null, 'sku');
		$this->assertSame(array(1600, 2000), array((int)$variants['SAMPLE-ZIP-MUS-SMA']['price_cents'], (int)$variants['SAMPLE-ZIP-MUS-SMA']['compare_at_cents']));
		$this->assertSame(array(2000, null), array((int)$variants['SAMPLE-ZIP-NAV-LAR']['price_cents'], $variants['SAMPLE-ZIP-NAV-LAR']['compare_at_cents']));
		$this->assertSame(3, (int)$variants['SAMPLE-ZIP-NAV-LAR']['inventory']);
		$this->assertSame(array(1600, 2000), array((int)$zip['price_cents'], (int)$zip['max_price_cents']));
		$this->db->where('slug', 'sample-gift-card');
		$gift = $this->db->getOne('products');
		$this->assertSame(array(2500, 10000, 0), array((int)$gift['price_cents'], (int)$gift['max_price_cents'], (int)$gift['track_inventory']));
		$this->assertSame(0, $this->db->getValue('product_images', 'COUNT(*)'), 'images only when there\'s somewhere to save them');
		PouchSampleData::delete($this->db);
		$this->assertSame(0, $this->db->getValue('product_variants', 'COUNT(*)'));
	}
}
