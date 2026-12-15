<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

final class CartRemindersTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $settings;
	private array $config = array('mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test');

	protected function setUp(): void{
		parent::setUp();
		$this->settings = array('cart_reminders' => '1', 'cart_reminder_hours' => '4') + PouchSettings::DEFAULTS;
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
	}

	private function remember(string $email, array $items, ?int $id = null): ?int{
		return PouchCartReminders::remember($this->db, $this->settings, $email, null, $items, 2000, $id);
	}

	private function checkout(int $id): ?array{
		return PouchCartReminders::find($this->db, $id);
	}

	//Makes a checkout look last touched $hours ago
	private function age(int $id, float $hours): void{
		$at = date('Y-m-d H:i:s', time() - (int)($hours * 3600));
		$this->db->where('id', $id);
		$this->db->update('abandoned_checkouts', array('updated_at' => $at, 'created_at' => $at));
	}

	private function sentTo(): array{
		return array_column($this->db->get('email_messages'), 'to_email');
	}

	public function testCheckoutsAreOnlySavedWhenRemindersAreOn(): void{
		$product = $this->product();
		$this->assertNull(PouchCartReminders::remember($this->db, PouchSettings::DEFAULTS, 'a@example.com', null, array((string)$product => 1), 1000), 'off by default');
		$this->assertNull($this->remember('not an email', array((string)$product => 1)));
		$this->assertNull($this->remember('a@example.com', array()), 'nothing in the cart');

		$id = $this->remember(' A@Example.com ', array((string)$product => 1));
		$checkout = $this->checkout($id);
		$this->assertSame('a@example.com', $checkout['email']);
		$this->assertSame('open', $checkout['status']);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $checkout['token']);

		//The same browser updates its checkout
		$this->assertSame($id, $this->remember('b@example.com', array((string)$product => 3), $id));
		$this->assertSame('b@example.com', $this->checkout($id)['email']);
		$this->assertSame(array((string)$product => 3), PouchCartReminders::items($this->checkout($id)));
	}

	public function testOneReminderAfterTheDelay(): void{
		$product = $this->product(array('name' => 'Mug'));
		$recent = $this->remember('recent@example.com', array((string)$product => 1));
		$this->age($recent, 1);
		$due = $this->remember('due@example.com', array((string)$product => 2));
		$this->age($due, 5);
		$stale = $this->remember('stale@example.com', array((string)$product => 1));
		$this->age($stale, 80);
		$gone = $this->remember('gone@example.com', array('999' => 1));
		$this->age($gone, 5);
		$out = $this->remember('out@example.com', array((string)$product => 1));
		$this->age($out, 5);
		PouchCartReminders::optOut($this->db, 'OUT@example.com');

		$this->assertSame(array(1, 1), PouchCartReminders::sendDue($this->db, $this->settings, $this->config));
		$this->assertSame(array('due@example.com'), $this->sentTo());
		$this->assertSame('reminded', $this->checkout($due)['status']);
		$this->assertSame('closed', $this->checkout($gone)['status'], 'nothing left to buy');
		$this->assertSame('open', $this->checkout($recent)['status']);
		$this->assertSame('open', $this->checkout($stale)['status'], 'too old to remind');
		$this->assertSame('closed', $this->checkout($out)['status'], 'opted out');
		$this->assertTrue(PouchCartReminders::optedOut($this->db, 'out@example.com'));

		$message = $this->transport->sent[0];
		$this->assertStringContainsString('Mug x 2: $20.00', $message->getTextBody());
		$this->assertStringContainsString('/cart/restore/'.$this->checkout($due)['token'], $message->getTextBody());
		$this->assertStringContainsString('/cart/reminders/stop/', $message->getTextBody());

		//Only once
		$this->assertSame(array(0, 0), PouchCartReminders::sendDue($this->db, $this->settings, $this->config));
		$this->assertSame(array(0, 0), PouchCartReminders::sendDue($this->db, PouchSettings::DEFAULTS, $this->config), 'nothing when turned off');
	}

	public function testOrdersCloseCheckoutsAndCountRecoveries(): void{
		$product = $this->product();
		$id = $this->remember('shopper@example.com', array((string)$product => 1));
		$this->age($id, 5);
		PouchCartReminders::sendDue($this->db, $this->settings, $this->config);
		$other = $this->remember('shopper@example.com', array((string)$product => 2));

		$items = array((string)$product => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), $this->settings);
		$this->db->where('id', $placed['id']);
		$this->assertTrue(PouchCartReminders::orderPlaced($this->db, $id, $this->db->getOne('orders')));
		$this->assertSame('recovered', $this->checkout($id)['status']);
		$this->assertSame('closed', $this->checkout($other)['status'], 'same email, never reminded');
		$this->assertSame((int)$placed['id'], (int)$this->checkout($id)['order_id']);
		$this->assertStringContainsString('cart reminder', PouchOrders::events($this->db, $placed['id'])[0]['message']);

		$stats = PouchCartReminders::stats($this->db);
		$this->assertSame(1, $stats['reminded']);
		$this->assertSame(1, $stats['recovered']);
		$this->assertSame(0, $stats['recovered_cents'], 'not paid yet');
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		$this->assertSame(1500, PouchCartReminders::stats($this->db)['recovered_cents'], '$10 + $5 shipping');
	}

	public function testAnOrderPlacedElsewhereStopsTheReminder(): void{
		$product = $this->product();
		$id = $this->remember('shopper@example.com', array((string)$product => 1));
		$this->age($id, 5);
		$items = array((string)$product => 1);
		PouchOrders::place($this->db, new PouchCart($items), $this->customer(), $this->settings);
		$this->assertSame(array(0, 1), PouchCartReminders::sendDue($this->db, $this->settings, $this->config));
		$this->assertSame('closed', $this->checkout($id)['status']);
	}

	public function testRestoringKeepsWhatsInTheCart(): void{
		$mug = $this->product();
		$cup = $this->product();
		$id = $this->remember('a@example.com', array((string)$mug => 2, (string)$cup => 1, 'junk' => 4));
		$items = array((string)$cup => 5);
		$cart = new PouchCart($items);
		PouchCartReminders::restoreInto($cart, $this->checkout($id));
		$this->assertSame(array((string)$cup => 5, (string)$mug => 2), $cart->items());
		$this->assertNull(PouchCartReminders::findByToken($this->db, 'nope'));
		$this->assertSame($id, (int)PouchCartReminders::findByToken($this->db, $this->checkout($id)['token'])['id']);
	}

	public function testOldCheckoutsAndAccountsAreDeleted(): void{
		$product = $this->product();
		$old = $this->remember('a@example.com', array((string)$product => 1));
		$this->age($old, 31 * 24);
		$new = $this->remember('b@example.com', array((string)$product => 1));
		$this->assertSame(1, PouchCartReminders::prune($this->db));
		$this->assertNull($this->checkout($old));
		PouchCartReminders::deleteFor($this->db, 'B@example.com');
		$this->assertNull($this->checkout($new));
	}

	public function testSettings(): void{
		$base = array('store_name' => 'S', 'currency' => 'USD', 'payment_instructions' => 'Pay us');
		list($clean, $errors) = PouchSettings::validate($base + array('cart_reminders' => '1', 'cart_reminder_hours' => '06'));
		$this->assertSame(array(), $errors);
		$this->assertSame('1', $clean['cart_reminders']);
		$this->assertSame('6', $clean['cart_reminder_hours']);
		$this->assertSame('0', PouchSettings::validate($base)[0]['cart_reminders']);
		$this->assertArrayHasKey('cart_reminder_hours', PouchSettings::validate($base + array('cart_reminder_hours' => '0'))[1]);
		$this->assertArrayHasKey('cart_reminder_hours', PouchSettings::validate($base + array('cart_reminder_hours' => '49'))[1]);
	}
}
