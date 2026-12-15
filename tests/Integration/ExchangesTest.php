<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

final class ExchangesTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $settings;
	private int $tee;
	private array $variants;

	protected function setUp(): void{
		parent::setUp();
		$this->settings = PouchSettings::DEFAULTS;
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
		//A tee in S, M and L at $20, with an XL at $25
		$options = array(array('name' => 'Size', 'values' => array('S', 'M', 'L', 'XL')));
		$this->tee = $this->product(array('name' => 'Tee', 'options_json' => json_encode($options), 'sku' => null));
		PouchVariants::sync($this->db, $this->tee, $options, array(), array('price_cents' => 2000, 'inventory' => 3));
		$this->db->where('product_id', $this->tee);
		$this->variants = array_column($this->db->get('product_variants'), 'id', 'option1');
		$this->db->where('id', $this->variants['XL']);
		$this->db->update('product_variants', array('price_cents' => 2500));
		PouchVariants::syncProduct($this->db, $this->tee);
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
	}

	//A shipped order for $size tees (and a mug), paid and fulfilled
	private function shippedOrder(string $size = 'S', int $quantity = 1, ?int $mug = null): array{
		$items = array(PouchCart::key($this->tee, $this->variants[$size]) => $quantity);
		if($mug !== null){
			$items[(string)$mug] = 1;
		}
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), $this->settings);
		PouchOrders::changeStatus($this->db, $this->order($placed['id']), 'paid');
		PouchOrders::changeStatus($this->db, $this->order($placed['id']), 'fulfilled');
		return $this->order($placed['id']);
	}

	private function order(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function teeItem(array $order): int{
		$this->db->where('order_id', $order['id']);
		$this->db->where('product_id', $this->tee);
		return (int)$this->db->getValue('order_items', 'id');
	}

	private function stock(string $size): int{
		$this->db->where('id', $this->variants[$size]);
		return (int)$this->db->getValue('product_variants', 'inventory');
	}

	private function request(array $order, array $exchange, int $quantity = 1): array{
		$item = $this->teeItem($order);
		list($clean, $errors) = PouchReturns::validate($this->db, $order, array('quantity' => array($item => (string)$quantity), 'reason' => 'Too small', 'refund_to' => 'exchange', 'exchange' => $exchange));
		$this->assertSame(array(), $errors);
		return PouchReturns::find($this->db, PouchReturns::create($this->db, $order, $clean));
	}

	public function testChoices(): void{
		$mug = $this->product(array('name' => 'Mug', 'price_cents' => 1000));
		$order = $this->shippedOrder('S', 1, $mug);
		$choices = PouchExchanges::choices($this->db, $order);
		$tee = $choices[$this->teeItem($order)];
		$this->assertSame('S (same)', $tee[$this->variants['S']]['label']);
		$this->assertTrue($tee[$this->variants['L']]['allowed']);
		$this->assertFalse($tee[$this->variants['XL']]['allowed'], 'it costs more');
		$this->db->where('order_id', $order['id']);
		$this->db->where('product_id', $mug);
		$this->assertSame(array(0), array_keys($choices[(int)$this->db->getValue('order_items', 'id')]), 'the same mug again');

		$item = $this->teeItem($order);
		list(, $errors) = PouchReturns::validate($this->db, $order, array('quantity' => array($item => '1'), 'reason' => 'Big', 'refund_to' => 'exchange', 'exchange' => array($item => $this->variants['XL'])));
		$this->assertStringContainsString('costs more', $errors['exchange']);
		$this->db->where('id', $this->variants['L']);
		$this->db->update('product_variants', array('inventory' => 0));
		list(, $errors) = PouchReturns::validate($this->db, $order, array('quantity' => array($item => '1'), 'reason' => 'Big', 'refund_to' => 'exchange', 'exchange' => array($item => $this->variants['L'])));
		$this->assertSame('L is out of stock. Choose another, or ask for a refund or store credit.', $errors['exchange']);
	}

	public function testApprovingMakesAFreeReplacementOrder(): void{
		$order = $this->shippedOrder('S');
		$request = $this->request($order, array($this->teeItem($order) => $this->variants['M']));
		$this->assertSame('1 × Tee (S) for M', PouchReturns::describeItems($request['items']));
		$this->assertSame(3, $this->stock('M'), 'asking holds nothing');

		$this->assertNull(PouchExchanges::approve($this->db, $request, 'Happy to swap', null, $this->settings));
		$request = PouchReturns::find($this->db, $request['id']);
		$this->assertSame('approved', $request['status']);
		$this->assertSame(0, (int)$request['exchange_refund_cents']);
		$replacement = PouchExchanges::replacement($this->db, $request);
		$this->assertSame('paid', $replacement['status']);
		$this->assertSame(0, (int)$replacement['total_cents']);
		$this->assertSame(2000, (int)$replacement['discount_cents']);
		$this->assertSame(0, (int)$replacement['shipping_cents']);
		$this->assertSame($order['address_line1'], $replacement['address_line1']);
		$this->assertSame($order['number'], PouchExchanges::originalNumber($this->db, $replacement));
		$this->assertSame(2, $this->stock('M'), 'the replacement holds its stock');
		$this->assertSame('This return request was already answered.', PouchExchanges::approve($this->db, $request, '', null, $this->settings));

		//The items arrive: recorded with no money back, and back in stock
		$order = $this->order($order['id']);
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, array('amount' => '', 'quantity' => PouchReturns::quantities($request), 'restock' => '1'));
		$this->assertSame(array(), $errors);
		list($refund_id) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertTrue(PouchReturns::markRefunded($this->db, $request['id'], $refund_id));
		$this->assertSame('exchanged', PouchReturns::find($this->db, $request['id'])['status']);
		$this->assertSame(3, $this->stock('S'));
		$this->assertStringContainsString('replaced items in an exchange', PouchReturns::problem($this->db, $replacement, $this->settings));
	}

	public function testACheaperReplacementRefundsTheDifference(): void{
		$order = $this->shippedOrder('XL', 2);
		$this->assertSame(5000, (int)$order['subtotal_cents']);
		$request = $this->request($order, array($this->teeItem($order) => $this->variants['L']), 2);
		$this->assertNull(PouchExchanges::approve($this->db, $request, '', null, $this->settings));
		$request = PouchReturns::find($this->db, $request['id']);
		$this->assertSame(1000, (int)$request['exchange_refund_cents'], '$5 less each');
		$this->assertSame(0, (int)PouchExchanges::replacement($this->db, $request)['total_cents']);
	}

	public function testAnExchangeThatCantBeMadeStaysWaiting(): void{
		$order = $this->shippedOrder('S');
		$request = $this->request($order, array($this->teeItem($order) => $this->variants['M']));
		$this->db->where('id', $this->variants['M']);
		$this->db->update('product_variants', array('inventory' => 0));
		$error = PouchExchanges::approve($this->db, $request, '', null, $this->settings);
		$this->assertStringContainsString('The exchange couldn\'t be made', $error);
		$this->assertSame('requested', PouchReturns::find($this->db, $request['id'])['status']);
		$this->db->where('exchange_return_id', $request['id']);
		$this->assertSame(0, (int)$this->db->getValue('orders', 'COUNT(*)'));
	}

	public function testTheCustomerIsEmailed(): void{
		$order = $this->shippedOrder('S');
		$request = $this->request($order, array($this->teeItem($order) => $this->variants['L']));
		PouchExchanges::approve($this->db, $request, '', null, $this->settings);
		PouchNotifications::returnDecided($this->db, $request['id'], $this->settings, array('mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test'));
		$email = end($this->transport->sent);
		$this->assertStringStartsWith('Your exchange for', $email->getSubject());
		$this->assertStringContainsString('1 x Tee (S) for L', $email->getTextBody());
		$replacement = PouchExchanges::replacement($this->db, PouchReturns::find($this->db, $request['id']));
		$this->assertStringContainsString('as order '.$replacement['number'], $email->getTextBody());
	}
}
