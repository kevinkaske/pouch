<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class EmbedTest extends DatabaseTestCase{
	private array $items = array();

	private function add(string $slug, ?int $variant = null, int $quantity = 1): ?string{
		return PouchEmbed::add($this->db, new PouchCart($this->items), PouchEmbed::product($this->db, $slug), $variant, $quantity);
	}

	protected function setUp(): void{
		parent::setUp();
		$this->items = array();
	}

	public function testProductsAreAddedByTheirSlug(): void{
		$id = $this->product(array('slug' => 'mug', 'name' => 'Mug', 'price_cents' => 1250));
		$this->product(array('slug' => 'draft', 'status' => 'draft'));
		$this->assertNull(PouchEmbed::product($this->db, 'draft'));
		$this->assertNull(PouchEmbed::product($this->db, 'nope'));
		$this->assertNull(PouchEmbed::product($this->db, array('mug')));
		$this->assertNull($this->add('mug', null, 2));
		$this->assertSame(array($id => 2), $this->items);

		$data = PouchEmbed::cart($this->db, new PouchCart($this->items), PouchSettings::DEFAULTS);
		$this->assertSame(array(2, '$25.00'), array($data['count'], $data['subtotal']));
		$this->assertSame(array((string)$id, 'Mug', 2, '$12.50', '$25.00', null), array($data['lines'][0]['key'], $data['lines'][0]['name'], $data['lines'][0]['quantity'], $data['lines'][0]['price'], $data['lines'][0]['total'], $data['lines'][0]['image']));
		$this->assertSame('Shipping is worked out at checkout.', $data['note'], 'no tax rates');
	}

	public function testTheCartOnlyMentionsWhatCheckoutAdds(): void{
		$ships = array(array('digital' => false));
		$download = array(array('digital' => true));
		$note = function(array $lines, string $included = '0'): string{
			return PouchCart::laterNote($this->db, $lines, array('prices_include_tax' => $included));
		};
		$this->assertSame('', $note($download));
		$this->db->insert('tax_rates', array('name' => 'Sales tax', 'country' => 'US', 'region' => 'IL', 'rate_bps' => 625, 'created_at' => date('Y-m-d H:i:s')));
		$this->assertSame('Tax is worked out at checkout.', $note($download));
		$this->assertSame('', $note($download, '1'));
		$this->assertSame('Shipping and tax are worked out at checkout.', $note($ships));
	}

	public function testSoldOutProductsArentAdded(): void{
		$this->product(array('slug' => 'gone', 'name' => 'Gone', 'inventory' => 0));
		$this->assertSame('Gone is sold out.', $this->add('gone'));
		$this->assertSame(array(), $this->items);
	}

	public function testOptionsAndGiftCardsNeedTheirPage(): void{
		$id = $this->product(array('slug' => 'tee', 'name' => 'Tee', 'options_json' => json_encode(array(array('name' => 'Size', 'values' => array('S', 'L'))))));
		$other = $this->product(array('slug' => 'cap', 'options_json' => json_encode(array(array('name' => 'Size', 'values' => array('M'))))));
		$now = date('Y-m-d H:i:s');
		$variant = function(int $product, string $size, int $stock) use ($now): int{
			return $this->db->insert('product_variants', array('product_id' => $product, 'option1' => $size, 'price_cents' => 2000, 'inventory' => $stock, 'position' => 0, 'created_at' => $now, 'updated_at' => $now));
		};
		$small = $variant($id, 'S', 3);
		$large = $variant($id, 'L', 0);
		$cap = $variant($other, 'M', 3);
		$tee = PouchEmbed::product($this->db, 'tee');
		$this->assertSame('/products/tee', PouchEmbed::needsItsPage($tee));
		$this->assertNull(PouchEmbed::needsItsPage($tee, $small));
		$this->assertNull($this->add('tee', $small));
		$this->assertSame(array($id.':'.$small => 1), $this->items);
		$this->assertStringContainsString('sold out', $this->add('tee', $large));
		$this->assertStringContainsString('no longer available', $this->add('tee', $cap), 'another product\'s variant');

		$this->product(array('slug' => 'gift', 'is_gift_card' => 1));
		$this->assertSame('/products/gift', PouchEmbed::needsItsPage(PouchEmbed::product($this->db, 'gift')));
	}
}
