<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class ReturnsTest extends DatabaseTestCase{
	private $mug;
	private $cup;
	private array $settings;

	protected function setUp(): void{
		parent::setUp();
		$this->settings = PouchSettings::DEFAULTS;
	}

	//A fulfilled order for 2 mugs at $10 and 1 cup at $5, shipped on $shipped
	private function shippedOrder(string $shipped = '2026-12-01 10:00:00'): array{
		$this->mug = $this->product(array('name' => 'Mug', 'price_cents' => 1000, 'inventory' => 10));
		$this->cup = $this->product(array('name' => 'Cup', 'price_cents' => 500, 'inventory' => 10));
		$items = array($this->mug => 2, $this->cup => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), $this->settings);
		$order = $this->order($placed['id']);
		PouchOrders::changeStatus($this->db, $order, 'paid');
		PouchOrders::changeStatus($this->db, $this->order($placed['id']), 'fulfilled');
		$this->db->where('id', $placed['id']);
		$this->db->update('orders', array('paid_at' => $shipped, 'fulfilled_at' => $shipped));
		return $this->order($placed['id']);
	}

	private function order(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function itemId(array $order, int $product_id): int{
		$this->db->where('order_id', $order['id']);
		$this->db->where('product_id', $product_id);
		return (int)$this->db->getValue('order_items', 'id');
	}

	public function testTheReturnWindow(): void{
		$order = $this->shippedOrder('2026-12-01 10:00:00');
		$this->assertSame('2026-12-31 10:00:00', PouchReturns::windowEnds($order, $this->settings), '30 days after it shipped');
		$this->assertNull(PouchReturns::problem($this->db, $order, $this->settings, '2026-12-31 09:59:59'));
		$this->assertStringContainsString('closed on', PouchReturns::problem($this->db, $order, $this->settings, '2026-12-31 10:00:01'));

		$this->assertNull(PouchReturns::windowEnds($order, array('return_window_days' => '0') + $this->settings), '0 turns returns off');
		$this->assertNull(PouchReturns::windowEnds(array('status' => 'pending', 'paid_at' => null, 'fulfilled_at' => null), $this->settings), 'not paid');
		//Paid but not shipped counts from payment
		$this->assertSame('2026-12-11 00:00:00', PouchReturns::windowEnds(array('status' => 'paid', 'paid_at' => '2026-12-01 00:00:00', 'fulfilled_at' => null), array('return_window_days' => '10')));
	}

	public function testRequestApproveAndRefund(): void{
		$order = $this->shippedOrder(date('Y-m-d H:i:s'));
		$mug = $this->itemId($order, $this->mug);
		$cup = $this->itemId($order, $this->cup);

		list(, $errors) = PouchReturns::validate($this->db, $order, array('reason' => ''));
		$this->assertArrayHasKey('quantity', $errors);
		$this->assertArrayHasKey('reason', $errors);
		list(, $errors) = PouchReturns::validate($this->db, $order, array('quantity' => array($mug => '3'), 'reason' => 'x'));
		$this->assertStringContainsString('no more', $errors['quantity']);

		list($clean, $errors) = PouchReturns::validate($this->db, $order, array('quantity' => array($mug => '1', $cup => '0'), 'reason' => ' Chipped ', 'refund_to' => 'store_credit'));
		$this->assertSame(array(), $errors);
		$id = PouchReturns::create($this->db, $order, $clean);
		$request = PouchReturns::find($this->db, $id);
		$this->assertSame('requested', $request['status']);
		$this->assertSame('Chipped', $request['reason']);
		$this->assertSame('store_credit', $request['refund_to']);
		$this->assertSame(array($mug => 1), PouchReturns::quantities($request));
		$this->assertSame(1, PouchReturns::countOpen($this->db));
		$this->assertStringContainsString('already a return request', PouchReturns::problem($this->db, $order, $this->settings));
		$this->assertStringContainsString('asked to return 1 × Mug', PouchOrders::events($this->db, $order['id'])[0]['message'] ?? implode(' ', array_column(PouchOrders::events($this->db, $order['id']), 'message')));

		$this->assertFalse(PouchReturns::decide($this->db, $request, 'maybe', '', null));
		$this->assertTrue(PouchReturns::decide($this->db, $request, 'approved', 'Thanks!', null));
		$this->assertFalse(PouchReturns::decide($this->db, $request, 'declined', '', null), 'already answered');
		$request = PouchReturns::find($this->db, $id);
		$this->assertSame('approved', $request['status']);
		$this->assertSame('Thanks!', $request['response']);
		$this->assertNotNull($request['decided_at']);
		$this->assertSame(0, PouchReturns::countOpen($this->db), 'only new requests need a decision');
		$this->assertSame(1000, PouchReturns::suggestedAmount($this->db, $order, $request));

		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '10.00', 'to' => 'store_credit', 'quantity' => PouchReturns::quantities($request)));
		list($refund_id) = PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertTrue(PouchReturns::markRefunded($this->db, $id, $refund_id));
		$this->assertFalse(PouchReturns::markRefunded($this->db, $id, $refund_id), 'only once');
		$request = PouchReturns::find($this->db, $id);
		$this->assertSame('refunded', $request['status']);
		$this->assertSame($refund_id, (int)$request['refund_id']);

		//Another return can be asked for: the other mug and the cup are still there
		$this->assertNull(PouchReturns::problem($this->db, $this->order($order['id']), $this->settings));
		list($rows) = PouchReturns::forAdmin($this->db, 'refunded');
		$this->assertCount(1, $rows);
		$this->assertSame((string)$order['number'], (string)$rows[0]['number']);
		list($rows) = PouchReturns::forAdmin($this->db, 'open');
		$this->assertCount(0, $rows);
	}

	public function testNothingLeftToReturn(): void{
		$order = $this->shippedOrder(date('Y-m-d H:i:s'));
		list($clean) = PouchRefunds::validate($this->db, $order, array('amount' => '30.00', 'to' => 'original'));
		PouchRefunds::create($this->db, $order, $clean, null, null);
		$this->assertStringContainsString('returned or refunded', PouchReturns::problem($this->db, $this->order($order['id']), $this->settings));
	}

	public function testSettings(): void{
		$base = array('store_name' => 'S', 'currency' => 'USD', 'payment_instructions' => 'Pay us');
		list($clean, $errors) = PouchSettings::validate($base + array('return_window_days' => '014', 'return_instructions' => ''));
		$this->assertSame(array(), $errors);
		$this->assertSame('14', $clean['return_window_days']);
		$this->assertSame(PouchSettings::DEFAULTS['return_instructions'], $clean['return_instructions'], 'left empty, the default is used');
		$this->assertArrayHasKey('return_window_days', PouchSettings::validate($base + array('return_window_days' => '366'))[1]);
		$this->assertArrayHasKey('return_window_days', PouchSettings::validate($base + array('return_window_days' => '-1'))[1]);
	}
}
