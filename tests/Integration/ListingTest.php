<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class ListingTest extends DatabaseTestCase{
	private array $ids = array();

	protected function setUp(): void{
		parent::setUp();
		$day = function($n){ return date('Y-m-d H:i:s', strtotime('2026-12-01 +'.$n.' days')); };
		$this->ids['mug'] = $this->product(array('name' => 'Stoneware Mug', 'description' => 'A heavy mug for coffee.', 'sku' => 'MUG-1', 'price_cents' => 1800, 'created_at' => $day(1)));
		$this->ids['tote'] = $this->product(array('name' => 'Canvas Tote', 'description' => 'Carries a stoneware mug and more.', 'sku' => 'TOTE-1', 'price_cents' => 2800, 'inventory' => 0, 'created_at' => $day(3)));
		$this->ids['pouch'] = $this->product(array('name' => 'Zip Pouch', 'description' => 'Small.', 'sku' => 'ZIP-9', 'price_cents' => 1200, 'created_at' => $day(2)));
		$this->ids['draft'] = $this->product(array('name' => 'Draft Mug', 'status' => 'draft'));
		//A tee in Black/Navy and S/L at $20, with only Black/L in stock, and a $30 Navy/L
		$options = array(array('name' => 'Color', 'values' => array('Black', 'Navy')), array('name' => 'Size', 'values' => array('S', 'L')));
		$this->ids['tee'] = $this->product(array('name' => 'Linen Tee', 'options_json' => json_encode($options), 'sku' => null, 'created_at' => $day(4)));
		PouchVariants::sync($this->db, $this->ids['tee'], $options, array(), array('price_cents' => 2000, 'inventory' => 0));
		$this->db->where('product_id', $this->ids['tee']);
		foreach($this->db->get('product_variants') as $v){
			$this->db->where('id', $v['id']);
			$this->db->update('product_variants', array(
				'inventory' => $v['option1'] === 'Black' && $v['option2'] === 'L' ? 3 : 0,
				'price_cents' => $v['option1'] === 'Navy' && $v['option2'] === 'L' ? 3000 : 2000,
				'sku' => 'TEE-'.$v['option1'].'-'.$v['option2'],
			));
		}
		PouchVariants::syncProduct($this->db, $this->ids['tee']);
	}

	private function names(array $query, ?int $category = null): array{
		$filters = PouchListing::filters($query);
		$facets = PouchListing::facets($this->db, $category, $filters['q']);
		list($products, $total) = PouchListing::find($this->db, $filters, $category, 1, 24, $facets);
		$this->assertSame(count($products), $total);
		return array_column($products, 'name');
	}

	public function testFiltersFromTheQueryString(): void{
		$filters = PouchListing::filters(array('q' => ' tote ', 'min' => '50', 'max' => '10.5', 'in_stock' => '1', 'sort' => 'bogus', 'color' => 'Black,Navy,Black', 'page' => '2', 'Bad Key' => 'x', 'size' => array('S')));
		$this->assertSame('tote', $filters['q']);
		$this->assertSame(array(1050, 5000), array($filters['min'], $filters['max']), 'swapped into order');
		$this->assertTrue($filters['in_stock']);
		$this->assertSame('relevance', $filters['sort']);
		$this->assertSame(array('color' => array('Black', 'Navy')), $filters['options']);
		$this->assertSame('name', PouchListing::filters(array('sort' => 'relevance'))['sort'], 'no best match without a search');
		$this->assertFalse(PouchListing::filtered(PouchListing::filters(array('q' => 'mug'))));
		$this->assertTrue(PouchListing::filtered(PouchListing::filters(array('sort' => 'newest'))));
		$this->assertSame('option-sort', PouchListing::optionKey('Sort'));
	}

	public function testSearchRanksNameMatchesFirst(): void{
		$this->assertSame(array('Stoneware Mug', 'Canvas Tote'), $this->names(array('q' => 'stoneware mug')), 'the name match, then the description');
		$this->assertSame(array('Zip Pouch'), $this->names(array('q' => 'zip-9')), 'SKUs');
		$this->assertSame(array('Linen Tee'), $this->names(array('q' => 'navy')), 'option values');
		$this->assertSame(array('Linen Tee'), $this->names(array('q' => 'TEE-Black')), 'variant SKUs');
		$this->assertSame(array(), $this->names(array('q' => 'draft')), 'only active products');
		$this->assertSame(array('Stoneware Mug', 'Canvas Tote'), $this->names(array('q' => 'mu')), 'short words still match');
	}

	public function testFacets(): void{
		$facets = PouchListing::facets($this->db, null, '');
		$this->assertSame(array('color', 'size'), array_keys($facets['options']));
		$this->assertSame(array('Black' => 1, 'Navy' => 1), $facets['options']['color']['values']);
		$this->assertSame(array(1200, 3000), array($facets['min'], $facets['max']));
	}

	public function testOptionStockAndPriceFilters(): void{
		$this->assertSame(array('Linen Tee'), $this->names(array('color' => 'Navy')));
		$this->assertSame(array('Linen Tee'), $this->names(array('color' => 'black', 'size' => 'L', 'in_stock' => '1')), 'Black in L is in stock (choices match any case)');
		$this->assertSame(array(), $this->names(array('color' => 'Navy', 'in_stock' => '1')), 'no Navy in stock');
		$this->assertSame(array(), $this->names(array('color' => 'Navy', 'size' => 'S', 'in_stock' => '1')));
		$this->assertSame(array('Linen Tee', 'Stoneware Mug', 'Zip Pouch'), $this->names(array('in_stock' => '1')));
		$this->assertSame(array('Canvas Tote', 'Linen Tee'), $this->names(array('min' => '25')), 'the tee goes up to $30');
		$this->assertSame(array('Stoneware Mug', 'Zip Pouch'), $this->names(array('max' => '19.99')));
		$this->assertSame(array('Canvas Tote', 'Linen Tee', 'Stoneware Mug', 'Zip Pouch'), $this->names(array('weight' => 'Heavy')), 'unknown options are ignored');
	}

	public function testSorts(): void{
		$this->assertSame(array('Linen Tee', 'Canvas Tote', 'Zip Pouch', 'Stoneware Mug'), $this->names(array('sort' => 'newest')));
		$this->assertSame(array('Zip Pouch', 'Stoneware Mug', 'Linen Tee', 'Canvas Tote'), $this->names(array('sort' => 'price_asc')));
		$this->assertSame(array('Linen Tee', 'Canvas Tote', 'Stoneware Mug', 'Zip Pouch'), $this->names(array('sort' => 'price_desc')));
		$items = array((string)$this->ids['pouch'] => 3, (string)$this->ids['mug'] => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		$this->assertSame(array('Zip Pouch', 'Stoneware Mug', 'Canvas Tote', 'Linen Tee'), $this->names(array('sort' => 'best_selling')));
	}

	public function testCategoryListings(): void{
		$category = $this->db->insert('categories', array('name' => 'Cups', 'slug' => 'cups', 'position' => 0, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		$this->db->where('id', $this->ids['mug']);
		$this->db->update('products', array('category_id' => $category));
		$this->assertSame(array('Stoneware Mug'), $this->names(array(), $category));
		$this->assertSame(array(), PouchListing::facets($this->db, $category, '')['options']);
	}

	public function testLinks(): void{
		$query = array('q' => 'tee', 'color' => 'Black', 'sort' => '', 'page' => '3');
		$this->assertSame('?q=tee&color=Black%2CNavy', PouchListing::toggle($query, 'color', 'Navy', array('Black')));
		$this->assertSame('?q=tee', PouchListing::toggle($query, 'color', 'Black', array('Black')));
		$this->assertSame('', PouchListing::link(array('page' => '2'), array()));
	}
}
