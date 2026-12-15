<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

//New codes for gift cards, and gift card emails that couldn't be sent
final class GiftCardReplacementTest extends DatabaseTestCase{
	const CODE = '/[A-Z2-9]{4}(?:-[A-Z2-9]{4}){3}/';
	private MemoryTransport $transport;
	private array $config = array('env' => 'prod', 'mail' => array('dsn' => 'memory://', 'from' => 'shop@example.com', 'max_attempts' => 2));

	protected function setUp(): void{
		parent::setUp();
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
	}

	//Returns array($card, $code), the code emailed unless there's no $email
	private function card(int $cents = 2000, ?string $email = 'friend@example.com'): array{
		list($id, $code) = PouchGiftCards::issue($this->db, $cents, 'USD', $email, null, 'admin', null);
		PouchNotifications::giftCardIssued($this->db, $id, $code, PouchSettings::DEFAULTS, $this->config);
		return array(PouchGiftCards::findById($this->db, $id), $code);
	}

	private function admin(): array{
		$id = $this->db->insert('admin_users', array('name' => 'Pat', 'email' => 'pat@example.com', 'password_hash' => 'x', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')));
		$this->db->where('id', $id);
		return $this->db->getOne('admin_users');
	}

	private function replace(array $card, ?array $admin = null): ?string{
		return PouchGiftCards::replaceCode($this->db, $card, $admin, PouchSettings::DEFAULTS, $this->config);
	}

	private function place(array $card, $db = null): array{
		$items = array($this->product(array('price_cents' => 1000)) => 1);
		return PouchOrders::place($db ?? $this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, 'manual', null, null, $card['code_hash']);
	}

	private function message(array $card): ?array{
		$this->db->where('id', (int)$card['email_message_id']);
		return $this->db->getOne('email_messages') ?: null;
	}

	//A card whose email was given up on
	private function undeliveredCard(): array{
		$this->transport->fail = true;
		list($card, $code) = $this->card();
		$this->assertSame(array(), PouchGiftCards::undelivered($this->db, $this->config), 'still being tried');
		PouchMail::mailer($this->db, PouchSettings::DEFAULTS, $this->config)->retry();
		$this->transport->fail = false;
		return array($card, $code);
	}

	public function testAReplacementStopsTheOldCodeAndKeepsTheBalanceAndHistory(): void{
		list($card, $old) = $this->card(5000);
		PouchGiftCards::credit($this->db, $card['id'], -1200, 'adjusted', null, null, 'Spent in person');
		$card = PouchGiftCards::findById($this->db, $card['id']);
		$admin = $this->admin();
		$new = $this->replace($card, $admin);
		$this->assertMatchesRegularExpression(self::CODE, $new);
		$this->assertNotSame($old, $new);

		$this->assertNull(PouchGiftCards::find($this->db, $old));
		$this->assertNotNull(PouchGiftCards::check($this->db, $old, 'USD')[1]);
		list($after, $reason) = PouchGiftCards::check($this->db, $new, 'USD');
		$this->assertNull($reason);
		$this->assertSame((int)$card['id'], (int)$after['id'], 'the same card');
		$this->assertSame(array(3800, 5000), array((int)$after['balance_cents'], (int)$after['initial_cents']));
		$this->assertSame(substr($new, -4), $after['last4']);

		$history = PouchGiftCards::history($this->db, $card['id']);
		$this->assertSame(array('replaced', 'adjusted', 'issued'), array_column($history, 'kind'));
		$this->assertSame(array('Pat', 0), array($history[0]['admin_name'], (int)$history[0]['amount_cents']));
		$this->assertStringContainsString($card['last4'], $history[0]['note']);
		$this->assertStringNotContainsString($new, json_encode($history), 'the code itself isn\'t logged');

		$email = end($this->transport->sent);
		$this->assertSame('friend@example.com', $email->getTo()[0]->getAddress());
		$this->assertStringContainsString($new, $email->getTextBody());
		$this->assertStringContainsString($new, $email->getHtmlBody());
		$this->assertStringContainsString('$38.00', $email->getTextBody());
	}

	public function testAStaleOrDisabledCardKeepsItsCode(): void{
		list($card) = $this->card();
		$new = $this->replace($card);
		$this->assertNull($this->replace($card), 'the code was already replaced');
		$this->assertNotNull(PouchGiftCards::find($this->db, $new));

		$current = PouchGiftCards::findById($this->db, $card['id']);
		PouchGiftCards::setDisabled($this->db, $current, true);
		$this->assertNull($this->replace($current));
		$this->assertSame($current['code_hash'], PouchGiftCards::findById($this->db, $card['id'])['code_hash']);
	}

	public function testNothingChangesWhenTheEmailCantBeSaved(): void{
		list($card, $code) = $this->card();
		$this->db->where('id', $card['id']);
		$this->db->update('gift_cards', array('email' => 'not an address'));
		try{
			$this->replace(PouchGiftCards::findById($this->db, $card['id']));
			$this->fail('the email is refused');
		}catch(InvalidArgumentException $e){
		}
		$this->assertNotNull(PouchGiftCards::find($this->db, $code), 'the old code still works');
		$this->assertCount(1, PouchGiftCards::history($this->db, $card['id']));
	}

	public function testACardWithoutAnEmailJustGetsTheCode(): void{
		list($card) = $this->card(2000, null);
		$new = $this->replace($card);
		$this->assertNotNull(PouchGiftCards::find($this->db, $new));
		$this->assertSame(array(), $this->transport->sent);
	}

	public function testACartWithTheOldCodeCantSpendTheCard(): void{
		list($card) = $this->card();
		$this->replace($card);
		try{
			$this->place($card);
			$this->fail('the old code stops the order');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('no longer works', $e->getMessage());
		}
		$this->assertSame(2000, (int)PouchGiftCards::findById($this->db, $card['id'])['balance_cents']);
	}

	public function testACodeReplacedDuringCheckoutStopsTheOrder(): void{
		list($card) = $this->card();
		$other = new PoochDb(getenv('DB_HOST') ?: 'localhost', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', getenv('POUCH_TEST_DB'));
		$config = $this->config;
		//Another connection replaces the code after checkout has read the card, just
		//before it saves the order (saving it locks the card until checkout is done)
		$replace = function() use ($other, $card, $config){
			return PouchGiftCards::replaceCode($other, $card, null, PouchSettings::DEFAULTS, $config);
		};
		$db = new class($this->db, $replace){
			public $replaced = null;
			public function __construct(private $db, private $replace){}
			public function __get($name){ return $this->db->$name; }
			public function __set($name, $value){ $this->db->$name = $value; }
			public function __call($name, $args){
				if($name === 'insert' && $args[0] === 'orders'){
					$this->replaced = ($this->replace)();
				}
				return $this->db->$name(...$args);
			}
		};
		try{
			$this->place($card, $db);
			$this->fail('the old code stops the order');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('gift card just changed', $e->getMessage());
		}
		$this->assertNotNull($db->replaced);
		$this->assertSame(0, (int)$this->db->getValue('orders', 'COUNT(*)'), 'rolled back');
		$after = PouchGiftCards::find($this->db, $db->replaced);
		$this->assertSame(2000, (int)$after['balance_cents']);
		$this->assertSame(1500, (int)$this->reloadOrder($this->place($after))['gift_card_cents'], 'the new code pays');
	}

	private function reloadOrder(array $placed): array{
		$this->db->where('id', $placed['id']);
		return $this->db->getOne('orders');
	}

	public function testAnOrderPlacedBeforeTheReplacementStandsAndCanBeGivenBack(): void{
		list($card) = $this->card(1000);
		$order = $this->reloadOrder($this->place($card));
		$new = $this->replace(PouchGiftCards::findById($this->db, $card['id']));
		$this->assertSame(0, (int)PouchGiftCards::find($this->db, $new)['balance_cents']);
		$this->assertTrue(PouchOrders::changeStatus($this->db, $order, 'cancelled'));
		$this->assertSame(1000, (int)PouchGiftCards::find($this->db, $new)['balance_cents'], 'back on the card, for the new code');
	}

	public function testGivenUpEmailsAreListed(): void{
		list($delivered) = $this->card();
		$this->assertSame(array('sent', ''), array($this->message($delivered)['status'], $this->message($delivered)['body_text']), 'no code is left in the table');
		list($card) = $this->undeliveredCard();
		$rows = PouchGiftCards::undelivered($this->db, $this->config);
		$this->assertSame(array((int)$card['id']), array_map('intval', array_column($rows, 'id')));
		$this->assertStringContainsString('SMTP server unavailable', $rows[0]['email_error']);
		$this->assertSame(true, $rows[0]['can_resend']);
		$this->assertCount(1, PouchGiftCards::undelivered($this->db, $this->config, $card['id']));
		$this->assertSame(array(), PouchGiftCards::undelivered($this->db, $this->config, $delivered['id']));

		PouchGiftCards::setDisabled($this->db, $card, true);
		$this->assertSame(array(), PouchGiftCards::undelivered($this->db, $this->config), 'a disabled card\'s code is no use');
	}

	public function testResendingAGivenUpEmail(): void{
		list($card, $code) = $this->undeliveredCard();
		$this->assertTrue(PouchMail::resend($this->db, $card['email_message_id'], PouchSettings::DEFAULTS, $this->config));
		$this->assertStringContainsString($code, $this->transport->sent[0]->getTextBody());
		$this->assertSame(array(), PouchGiftCards::undelivered($this->db, $this->config));
		$this->assertFalse(PouchMail::resend($this->db, $card['email_message_id'], PouchSettings::DEFAULTS, $this->config), 'only once');
		$this->assertCount(1, $this->transport->sent);
	}

	public function testOnceTheTextIsGoneOnlyAReplacementHelps(): void{
		list($card) = $this->undeliveredCard();
		$this->db->where('id', $card['email_message_id']);
		$this->db->update('email_messages', array('locked_at' => gmdate('Y-m-d H:i:s', time() - 3 * 86400)));
		PouchMail::mailer($this->db, PouchSettings::DEFAULTS, $this->config)->prune(30);
		$this->assertSame('', $this->message($card)['body_text'], 'cleared by the send_email job');
		$row = PouchGiftCards::undelivered($this->db, $this->config, $card['id'])[0];
		$this->assertNotNull($row, 'still listed');
		$this->assertFalse($row['can_resend']);
		$this->assertFalse(PouchMail::resend($this->db, $card['email_message_id'], PouchSettings::DEFAULTS, $this->config));
		$this->assertSame(array(), $this->transport->sent, 'never a blank email');

		$new = $this->replace($card);
		$this->assertStringContainsString($new, $this->transport->sent[0]->getTextBody());
		$this->assertSame(array(), PouchGiftCards::undelivered($this->db, $this->config));
	}

	public function testAnUnsentEmailWithTheOldCodeIsNeverSent(): void{
		$this->transport->fail = true;
		list($card) = $this->card();
		$this->transport->fail = false;
		$new = $this->replace($card);
		$this->assertNull($this->message($card));
		$this->assertSame(array(0, 0), PouchMail::mailer($this->db, PouchSettings::DEFAULTS, $this->config)->retry());
		$this->assertCount(1, $this->transport->sent);
		$this->assertStringContainsString($new, $this->transport->sent[0]->getTextBody());
	}
}
