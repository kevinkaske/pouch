<?php
require_once __DIR__.'/DatabaseTestCase.php';

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

//Keeps sent messages in memory, or fails every send
final class MemoryTransport extends AbstractTransport{
	public array $sent = array();
	public bool $fail = false;

	protected function doSend(SentMessage $message): void{
		if($this->fail){
			throw new RuntimeException('SMTP server unavailable');
		}
		$this->sent[] = $message->getOriginalMessage();
	}

	public function __toString(): string{
		return 'memory://';
	}
}

final class MailTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $config = array('env' => 'prod', 'mail' => array('dsn' => 'memory://', 'from' => 'shop@example.com'), 'password_options' => array('cost' => 4));

	protected function setUp(): void{
		parent::setUp();
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
	}

	private function settings(array $overrides = array()): array{
		return array_merge(PouchSettings::DEFAULTS, array('store_name' => 'Sample Store', 'contact_email' => 'owner@example.com'), $overrides);
	}

	private function placeOrder(): array{
		$p = $this->product(array('name' => 'Sample <Tote>', 'price_cents' => 2500));
		$items = array($p => 2);
		return PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
	}

	public function testOrderPlacedEmailsTheShopperAndTheStore(): void{
		$placed = $this->placeOrder();
		PouchNotifications::orderPlaced($this->db, $placed['id'], $this->settings(), $this->config);

		$this->assertCount(2, $this->transport->sent);
		list($shopper, $store) = $this->transport->sent;
		$this->assertSame('shopper@example.com', $shopper->getTo()[0]->getAddress());
		$this->assertSame('shop@example.com', $shopper->getFrom()[0]->getAddress());
		$this->assertSame('Sample Store', $shopper->getFrom()[0]->getName());
		$this->assertSame('owner@example.com', $shopper->getReplyTo()[0]->getAddress());
		$this->assertStringContainsString('Your Sample Store order '.$placed['number'], $shopper->getSubject());
		$this->assertStringContainsString('Sample <Tote> x 2', $shopper->getTextBody());
		$this->assertStringContainsString('Sample &lt;Tote&gt;', $shopper->getHtmlBody(), 'HTML email escapes product names');
		$this->assertStringContainsString('/orders/'.$placed['access_token'], $shopper->getTextBody());
		$this->assertSame('owner@example.com', $store->getTo()[0]->getAddress());
		$this->assertStringStartsWith('New order '.$placed['number'], $store->getSubject());
		$this->assertSame(2, $this->db->getValue('email_messages', 'COUNT(*)'));
	}

	public function testStoreAlertGoesToEveryAdminWithoutAContactEmail(): void{
		foreach(array('a@example.com', 'b@example.com') as $email){
			$this->db->insert('admin_users', array('name' => 'A', 'email' => $email, 'password_hash' => 'x', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		}
		$this->assertSame(array('a@example.com', 'b@example.com'), PouchNotifications::storeRecipients($this->db, $this->settings(array('contact_email' => ''))));
	}

	public function testShippedEmailIncludesTracking(): void{
		$placed = $this->placeOrder();
		$this->db->where('id', $placed['id']);
		$this->db->update('orders', array('status' => 'fulfilled', 'tracking_carrier' => 'UPS', 'tracking_number' => '1Z999', 'tracking_url' => 'https://example.com/t/1Z999'));
		PouchNotifications::orderShipped($this->db, $placed['id'], $this->settings(), $this->config);
		$email = $this->transport->sent[0];
		$this->assertStringContainsString('has shipped', $email->getSubject());
		$this->assertStringContainsString('UPS tracking number: 1Z999', $email->getTextBody());
		$this->assertStringContainsString('https://example.com/t/1Z999', $email->getHtmlBody());
	}

	public function testLowStockAlertGoesToTheStoreUnlessTurnedOff(): void{
		$items = array(array('product_id' => 7, 'name' => 'Mug', 'variant_name' => 'Blue', 'inventory' => 2), array('product_id' => 8, 'name' => 'Cup', 'variant_name' => null, 'inventory' => 0));
		PouchNotifications::lowStock($this->db, $items, $this->settings(), $this->config);
		$this->assertCount(1, $this->transport->sent);
		$email = $this->transport->sent[0];
		$this->assertSame('owner@example.com', $email->getTo()[0]->getAddress());
		$this->assertSame('Low stock: Mug (Blue) and 1 more', $email->getSubject());
		$this->assertStringContainsString('- Mug (Blue): 2 left', $email->getTextBody());
		$this->assertStringContainsString('- Cup: Sold out', $email->getTextBody());
		$this->assertStringContainsString('/admin/products/edit/7', $email->getTextBody());

		PouchNotifications::lowStock($this->db, $items, $this->settings(array('low_stock_alerts' => '0')), $this->config);
		PouchNotifications::lowStock($this->db, array(), $this->settings(), $this->config);
		$this->assertCount(1, $this->transport->sent);
	}

	public function testFailedSendsAreKeptAndRetried(): void{
		$this->transport->fail = true;
		PouchMail::send($this->db, 'x@example.com', 'Hello', 'test', array('admin' => array('name' => 'X')), $this->settings(), $this->config);
		$this->db->where('to_email', 'x@example.com');
		$message = $this->db->getOne('email_messages');
		$this->assertSame('failed', $message['status']);
		$this->assertSame(1, $message['attempts']);
		$this->assertStringContainsString('SMTP server unavailable', $message['last_error']);

		$this->transport->fail = false;
		$this->assertSame(array(1, 0), PouchMail::mailer($this->db, $this->settings(), $this->config)->retry());
		$this->db->where('id', $message['id']);
		$this->assertSame('sent', $this->db->getValue('email_messages', 'status'));
		$this->assertSame(array(0, 0), PouchMail::mailer($this->db, $this->settings(), $this->config)->retry(), 'sent messages are not sent again');
		$this->assertTrue(PouchMail::isConfigured($this->config));
		$this->assertFalse(PouchMail::isConfigured(array('mail' => array('dsn' => 'memory://', 'from' => ''))));
	}

	public function testWithoutEmailSetUpProductionKeepsMessagesUnsent(): void{
		PouchMail::$transport = null;
		$config = array_merge($this->config, array('mail' => array('dsn' => '', 'from' => 'shop@example.com')));
		PouchMail::send($this->db, 'x@example.com', 'Hello', 'test', array('admin' => array('name' => 'X')), $this->settings(), $config);
		$this->assertSame('pending', $this->db->getValue('email_messages', 'status'));
		$this->assertSame(0, $this->db->getValue('email_messages', 'attempts'), 'waiting for setup does not use up attempts');
	}

	public function testPasswordResetLinksWorkOnceAndExpire(): void{
		$this->db->insert('admin_users', array('name' => 'Pat', 'email' => 'pat@example.com', 'password_hash' => 'x', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		list($admin, $none) = PouchPasswordResets::create($this->db, 'nobody@example.com');
		$this->assertNull($admin);

		list($admin, $token) = PouchPasswordResets::create($this->db, ' PAT@example.com ');
		$this->assertSame(64, strlen($token));
		$this->assertNotSame($token, $this->db->getValue('password_resets', 'token_hash'), 'only a hash is stored');
		$this->assertSame('pat@example.com', PouchPasswordResets::find($this->db, $token)['email']);
		$this->assertNull(PouchPasswordResets::find($this->db, str_repeat('a', 64)));

		PouchPasswordResets::complete($this->db, $admin, 'a-brand-new-password', $this->config);
		$this->assertNull(PouchPasswordResets::find($this->db, $token), 'a link works once');
		$this->db->where('id', $admin['id']);
		$this->assertTrue(password_verify('a-brand-new-password', $this->db->getValue('admin_users', 'password_hash')));

		list(, $token) = PouchPasswordResets::create($this->db, 'pat@example.com');
		$this->db->rawQuery('UPDATE password_resets SET expires_at = ?', array(date('Y-m-d H:i:s', time() - 1)));
		$this->assertNull(PouchPasswordResets::find($this->db, $token), 'expired links stop working');

		PouchPasswordResets::create($this->db, 'pat@example.com');
		PouchPasswordResets::create($this->db, 'pat@example.com');
		list($admin, $token) = PouchPasswordResets::create($this->db, 'pat@example.com');
		$this->assertNotNull($admin);
		$this->assertNull($token, 'at most 3 links an hour');
	}

	public function testAChangedAdminEmailIsReportedToTheOldAddress(): void{
		$admin = array('name' => 'Pat <b>', 'email' => 'old@example.com');
		PouchNotifications::adminEmailChanged($this->db, $admin, 'new@example.com', $this->settings(), $this->config);
		$this->db->where('to_email', 'old@example.com');
		$message = $this->db->getOne('email_messages');
		$this->assertNotNull($message, 'the old address is told');
		$this->assertStringContainsString('admin email was changed', $message['subject']);
		$this->db->where('to_email', 'new@example.com');
		$this->assertSame(0, (int)$this->db->getValue('email_messages', 'COUNT(*)'));
	}

	public function testQueuedEmailsAreSavedWithTheirTransaction(): void{
		$vars = array('admin' => array('name' => 'X'));
		$this->db->startTransaction();
		PouchMail::queue($this->db, 'gone@example.com', 'Hello', 'test', $vars, $this->settings(), $this->config);
		$this->db->rollback();
		$this->db->where('to_email', 'gone@example.com');
		$this->assertSame(0, (int)$this->db->getValue('email_messages', 'COUNT(*)'), 'rolled back with the change');

		$this->db->startTransaction();
		$id = PouchMail::queue($this->db, 'kept@example.com', 'Hello', 'test', $vars, $this->settings(), $this->config);
		$this->db->commit();
		$this->db->where('id', $id);
		$this->assertSame('pending', $this->db->getValue('email_messages', 'status'), 'saved, not sent yet');
		PouchMail::deliver($this->db, array($id), $this->settings(), $this->config);
		$this->db->where('id', $id);
		$this->assertSame('sent', $this->db->getValue('email_messages', 'status'));
	}

	public function testLongSubjectsAreShortened(): void{
		$items = array(array('name' => str_repeat('é', 190), 'variant_name' => str_repeat('v', 190), 'inventory' => 1, 'sku' => '', 'product_id' => 1));
		PouchNotifications::lowStock($this->db, $items, $this->settings(), $this->config);
		$subject = $this->db->getValue('email_messages', 'subject');
		$this->assertSame('Low stock: '.str_repeat('é', 190).'…', $subject, 'cut at a word');

		$this->db->startTransaction();
		$id = PouchMail::queue($this->db, 'long@example.com', str_repeat('n', 300), 'test', array('admin' => array('name' => 'X')), $this->settings(), $this->config);
		$this->db->commit();
		$this->db->where('id', $id);
		$this->assertSame(str_repeat('n', 254).'…', $this->db->getValue('email_messages', 'subject'));
	}

	public function testAnOrderIsConfirmedOnceAndMissedOnesAreSentLater(): void{
		$placed = $this->placeOrder();
		PouchNotifications::orderPlaced($this->db, $placed['id'], $this->settings(), $this->config);
		PouchNotifications::orderPlaced($this->db, $placed['id'], $this->settings(), $this->config);
		$this->assertCount(2, $this->transport->sent, 'the shopper and the store, once');

		//Paid online, but the request stopped before the emails were saved
		$missed = $this->placeOrder();
		$this->db->where('id', $missed['id']);
		$this->db->update('orders', array('payment_method' => 'stripe', 'status' => 'paid', 'paid_at' => date('Y-m-d H:i:s', time() - 3600)));
		$this->assertSame(1, PouchNotifications::sendMissedConfirmations($this->db, $this->settings(), $this->config));
		$this->assertCount(4, $this->transport->sent);
		$this->assertSame(0, PouchNotifications::sendMissedConfirmations($this->db, $this->settings(), $this->config), 'once');
	}
}
