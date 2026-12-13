<?php
require_once __DIR__.'/DatabaseTestCase.php';

//The API's newer writes: orders, variants and options, images and gift cards
//(the parts that don't need an HTTP request)
final class ApiWritesTest extends DatabaseTestCase{
	private function order(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function body(array $overrides = array()): array{
		return array_merge(array(
			'email' => 'pat@example.com', 'name' => 'Pat Doe',
			'shipping_address' => array('line1' => '1 Main St', 'city' => 'Springfield', 'region' => 'IL', 'postal_code' => '62701', 'country' => 'US'),
		), $overrides);
	}

	private function place(array $body): array{
		list($input, $errors) = PouchApiOrders::input($this->db, $body, PouchSettings::DEFAULTS);
		$this->assertSame(array(), $errors);
		$placed = PouchApiOrders::create($this->db, $input, PouchSettings::DEFAULTS, 'Till');
		return $this->order((int)$placed['id']);
	}

	private function variantProduct(): array{
		$id = $this->product(array('price_cents' => 3200, 'options_json' => json_encode(array(array('name' => 'Size', 'values' => array('S', 'M')))), 'sku' => null));
		PouchVariants::sync($this->db, $id, array(array('name' => 'Size', 'values' => array('S', 'M'))), array(), array('price_cents' => 3200, 'inventory' => 4));
		return PouchVariants::forProduct($this->db, $id);
	}

	public function testAnOrderIsMadePaidWithStockTakenAndAWebhook(): void{
		PouchWebhooks::create($this->db, array('url' => 'https://hooks.example.com/pouch', 'events' => array('order.created', 'order.paid')), null);
		$tote = $this->product(array('price_cents' => 2500, 'inventory' => 5, 'sku' => 'TOTE-1'));
		list($small) = $this->variantProduct();

		$order = $this->place($this->body(array('items' => array(
			array('sku' => 'TOTE-1', 'quantity' => 2),
			array('product_id' => (int)$small['product_id'], 'variant_id' => (int)$small['id'], 'quantity' => 1, 'unit_price_cents' => 3000),
		), 'payment' => array('reference' => 'pos-881'), 'external_id' => 'till-1-0042')));

		$this->assertSame('paid', $order['status'], 'paid unless the body says pending');
		$this->assertSame('manual', $order['payment_method']);
		$this->assertSame('pos-881', $order['payment_reference']);
		$this->assertSame('till-1-0042', $order['external_id']);
		$this->assertSame(8000, (int)$order['subtotal_cents'], 'the caller\'s price for the variant');
		$this->assertSame(500, (int)$order['shipping_cents'], 'the zone\'s first rate');
		$this->assertSame(3, $this->inventory($tote));
		$this->assertSame(3, (int)PouchVariants::forProduct($this->db, $small['product_id'])[0]['inventory']);
		$events = array_column(PouchOrders::events($this->db, $order['id']), 'message');
		$this->assertContains('Order created through the API (Till).', $events);
		$this->assertContains('Marked as paid through the API (Till), payment pos-881.', $events);
		$this->assertSame(array('order.created', 'order.paid'), array_column($this->db->rawQuery('SELECT event FROM webhook_deliveries ORDER BY id'), 'event'));

		$this->assertSame((int)$order['id'], (int)PouchApiOrders::findExternal($this->db, 'till-1-0042')['id']);
		$this->assertSame('till-1-0042', PouchApi::order($this->db, $order)['external_id']);
		list($input) = PouchApiOrders::input($this->db, $this->body(array('items' => array(array('sku' => 'TOTE-1', 'quantity' => 1)), 'external_id' => 'till-1-0042')), PouchSettings::DEFAULTS);
		try{
			PouchApiOrders::create($this->db, $input, PouchSettings::DEFAULTS, 'Till');
			$this->fail('The same external id twice');
		}catch(mysqli_sql_exception $e){
			$this->assertSame(1062, $e->getCode());
		}
		$this->assertSame(3, $this->inventory($tote), 'the duplicate took no stock');
	}

	public function testAShopSaleNeedsNoAddressAndCanBeFulfilledAtOnce(): void{
		$tote = $this->product(array('price_cents' => 2500, 'inventory' => 5, 'sku' => 'TOTE-2'));
		$order = $this->place(array('email' => 'walkin@example.com', 'name' => 'Walk-in', 'country' => 'US', 'region' => 'IL',
			'items' => array(array('product_id' => $tote, 'quantity' => 1)), 'shipping' => array('name' => 'In store', 'amount_cents' => 0), 'fulfill' => true));
		$this->assertSame('fulfilled', $order['status']);
		$this->assertSame('In store', $order['shipping_rate_name']);
		$this->assertSame(0, (int)$order['shipping_cents']);
		$this->assertSame(2500, (int)$order['total_cents']);

		$pending = $this->place($this->body(array('items' => array(array('sku' => 'TOTE-2', 'quantity' => 1)), 'payment' => array('status' => 'pending'),
			'shipping' => array('name' => 'Marketplace shipping', 'amount_cents' => 450))));
		$this->assertSame('pending', $pending['status']);
		$this->assertSame(450, (int)$pending['shipping_cents']);
		$this->assertSame(2950, (int)$pending['total_cents']);
	}

	public function testGiftCardsAndDiscountsApply(): void{
		$tote = $this->product(array('price_cents' => 2500, 'inventory' => 5));
		list($card_id, $code) = PouchGiftCards::issue($this->db, 1000, 'USD', null, null, 'admin', null);
		$order = $this->place($this->body(array('items' => array(array('product_id' => $tote, 'quantity' => 1)), 'gift_card_code' => strtolower($code))));
		$this->assertSame(1000, (int)$order['gift_card_cents']);
		$this->assertSame(0, (int)PouchGiftCards::findById($this->db, $card_id)['balance_cents']);
		$this->assertSame('paid', $order['status']);

		list($input, $errors) = PouchApiOrders::input($this->db, $this->body(array('items' => array(array('product_id' => $tote, 'quantity' => 1)), 'gift_card_code' => $code)), PouchSettings::DEFAULTS);
		$this->assertStringContainsString('no balance', $errors['gift_card_code']);

		list($input) = PouchApiOrders::input($this->db, $this->body(array('items' => array(array('product_id' => $tote, 'quantity' => 1)), 'discount_code' => 'NOPE')), PouchSettings::DEFAULTS);
		$this->expectException(PouchCheckoutException::class);
		PouchApiOrders::create($this->db, $input, PouchSettings::DEFAULTS, 'Till');
	}

	public function testOrderBodiesAreChecked(): void{
		$tote = $this->product(array('price_cents' => 2500, 'inventory' => 2, 'sku' => 'TOTE-3'));
		$draft = $this->product(array('status' => 'draft'));
		$gift = $this->product(array('is_gift_card' => 1));
		list($small) = $this->variantProduct();
		list(, $errors) = PouchApiOrders::input($this->db, array('email' => 'x', 'items' => array(
			array('sku' => 'TOTE-3', 'quantity' => 3),
			array('product_id' => $draft, 'quantity' => 1),
			array('product_id' => $gift, 'quantity' => 1),
			array('product_id' => (int)$small['product_id'], 'quantity' => 1),
			array('sku' => 'MISSING', 'quantity' => 1),
			array('sku' => 'TOTE-3', 'quantity' => 0),
			array('product_id' => $tote, 'quantity' => 1, 'colour' => 'red'),
		), 'shipping' => array('rate' => 1), 'payment' => array('status' => 'later'), 'fulfill' => true, 'external_id' => ''), PouchSettings::DEFAULTS);
		$this->assertMatchesRegularExpression('/^Only 2 of Product \d+ in stock\.$/', $errors['items.0.quantity']);
		$this->assertStringContainsString('isn\'t active', $errors['items.1']);
		$this->assertStringContainsString('POST /api/v1/gift_cards', $errors['items.2']);
		$this->assertStringContainsString('has options', $errors['items.3.variant_id']);
		$this->assertStringContainsString('MISSING', $errors['items.4.sku']);
		$this->assertSame('Must be 1 or more.', $errors['items.5.quantity']);
		$this->assertArrayHasKey('items.6.colour', $errors);
		$this->assertArrayHasKey('shipping', $errors);
		$this->assertArrayHasKey('payment', $errors);
		$this->assertArrayHasKey('external_id', $errors);
		$this->assertArrayHasKey('name', $errors);
		$this->assertArrayHasKey('email', $errors);
		$this->assertArrayHasKey('shipping_address.line1', $errors, 'items that ship need an address');

		list(, $errors) = PouchApiOrders::input($this->db, array('email' => 'a@example.com', 'name' => 'A', 'items' => array()), PouchSettings::DEFAULTS);
		$this->assertArrayHasKey('items', $errors);
		$this->assertArrayHasKey('country', $errors);
	}

	public function testVariantsAreEditedAndProductsKeepInStep(): void{
		list($small, $medium) = $this->variantProduct();
		$this->db->where('id', $small['product_id']);
		$product = $this->db->getOne('products');
		$image = (int)$this->db->insert('product_images', array('product_id' => $product['id'], 'path' => 'uploads/products/s.png', 'position' => 0, 'created_at' => date('Y-m-d H:i:s')));

		list($changes, $errors) = PouchApi::variantInput($this->db, array('price_cents' => 2800, 'sku' => 'APRON-S', 'image_id' => $image, 'weight_grams' => 250), $small);
		$this->assertSame(array(), $errors);
		$this->assertSame(array('price_cents' => 2800, 'compare_at_cents' => null, 'sku' => 'APRON-S', 'weight_grams' => 250, 'image_id' => $image), $changes, 'no inventory unless it was sent');
		$this->db->where('id', $small['id']);
		$this->db->update('product_variants', $changes);
		PouchVariants::syncProduct($this->db, $product['id']);
		$this->db->where('id', $product['id']);
		$this->assertSame(2800, (int)$this->db->getValue('products', 'price_cents'), 'the listing price follows the cheapest variant');
		$this->db->where('id', $small['id']);
		$shown = PouchApi::variant($this->db->getOne('product_variants'), 1);
		$this->assertSame(array('S'), $shown['options']);
		$this->assertSame($image, $shown['image_id']);

		list(, $errors) = PouchApi::variantInput($this->db, array('compare_at_cents' => 100, 'sku' => 'APRON-S', 'image_id' => 999999, 'inventory' => -1, 'size' => 'L'), $medium);
		$this->assertSame(array('inventory', 'size', 'compare_at_cents', 'sku', 'image_id'), array_keys($errors));
	}

	public function testOptionsAreReadFromLists(): void{
		list($input, $error) = PouchApi::optionsInput(array(array('name' => 'Size', 'values' => array('S', 'M')), array('name' => 'Color', 'values' => array('Black'))));
		$this->assertNull($error);
		list($options, $errors) = PouchVariants::validateOptions($input);
		$this->assertSame(array(), $errors);
		$this->assertCount(2, PouchVariants::combinations($options));
		$this->assertStringContainsString('commas', PouchApi::optionsInput(array(array('name' => 'Color', 'values' => array('Red, White'))))[1]);
		$this->assertNotNull(PouchApi::optionsInput(array(array('name' => 'Size', 'values' => 'S,M')))[1]);
		$this->assertNotNull(PouchApi::optionsInput(array('name' => 'Size'))[1]);
		list($input, $error) = PouchApi::optionsInput(array());
		$this->assertNull($error);
		$this->assertSame(array(), PouchVariants::validateOptions($input)[0], 'an empty list removes the options');
	}

	public function testImagesMoveToAPosition(): void{
		$p = $this->product();
		PouchImages::attach($this->db, $p, array('uploads/products/a.png', 'uploads/products/b.png', 'uploads/products/c.png'));
		$images = PouchImages::forProduct($this->db, $p);
		PouchImages::moveTo($this->db, $images[2], 0);
		$this->assertSame(array('c', 'a', 'b'), array_map(function($i){ return basename($i['path'], '.png'); }, PouchImages::forProduct($this->db, $p)));
		$this->db->where('id', $p);
		$this->assertSame('uploads/products/c.png', $this->db->getValue('products', 'image_path'));
		PouchImages::moveTo($this->db, $images[2], 99);
		$shown = PouchApi::image(PouchImages::forProduct($this->db, $p)[2], 'https://shop.example.com');
		$this->assertSame(array('id' => (int)$images[2]['id'], 'product_id' => $p, 'url' => 'https://shop.example.com/uploads/products/c.png', 'alt' => '', 'position' => 2), $shown);
	}

	public function testGiftCardBodies(): void{
		list($clean, $errors, $notify) = PouchApi::giftCardInput(array('amount_cents' => 2500, 'email' => 'friend@example.com'), 'USD');
		$this->assertSame(array(), $errors);
		$this->assertSame(2500, $clean['amount_cents']);
		$this->assertTrue($notify, 'emailed by default when there\'s an email');
		$this->assertFalse(PouchApi::giftCardInput(array('amount_cents' => 2500), 'USD')[2]);
		$this->assertFalse(PouchApi::giftCardInput(array('amount_cents' => 2500, 'email' => 'friend@example.com', 'notify_customer' => false), 'USD')[2]);
		list(, $errors) = PouchApi::giftCardInput(array('amount_cents' => 0, 'email' => 'nope', 'code' => 'X'), 'USD');
		$this->assertSame(array('code', 'amount_cents', 'email'), array_keys($errors));
		$this->assertArrayHasKey('amount_cents', PouchApi::giftCardInput(array(), 'USD')[1]);

		list($id) = PouchGiftCards::issue($this->db, 2500, 'USD', 'friend@example.com', 'Thanks', 'api', null);
		PouchGiftCards::credit($this->db, $id, -500, 'adjusted', null, null, 'Fix');
		$shown = PouchApi::giftCard($this->db, PouchGiftCards::findById($this->db, $id), true);
		$this->assertSame('active', $shown['status']);
		$this->assertSame(2000, $shown['balance_cents']);
		$this->assertSame('api', $shown['source']);
		$this->assertArrayNotHasKey('code', $shown);
		$this->assertSame(array('adjusted', 'issued'), array_column($shown['transactions'], 'kind'));
		PouchGiftCards::setDisabled($this->db, PouchGiftCards::findById($this->db, $id), true);
		$this->assertSame('disabled', PouchApi::giftCard($this->db, PouchGiftCards::findById($this->db, $id))['status']);
	}
}
