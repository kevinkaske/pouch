<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

final class ReleasesTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $config;
	private string $dir;

	protected function setUp(): void{
		parent::setUp();
		$this->dir = sys_get_temp_dir().'/pouch-releases-'.bin2hex(random_bytes(4));
		mkdir($this->dir);
		$this->config = array('downloads' => array('dir' => $this->dir, 'max_bytes' => 1048576), 'mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test');
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
		array_map('unlink', glob($this->dir.'/*'));
		rmdir($this->dir);
	}

	private function software(array $overrides = array()): array{
		$id = $this->product(array_merge(array('name' => 'PageRelic', 'slug' => 'pagerelic', 'is_digital' => 1, 'is_software' => 1, 'update_months' => 12, 'track_inventory' => 0, 'price_cents' => 2900), $overrides));
		return $this->row('products', $id);
	}

	private function row(string $table, int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne($table);
	}

	private function stored(string $bytes, string $name): array{
		$stored = bin2hex(random_bytes(32));
		file_put_contents($this->dir.'/'.$stored, $bytes);
		return array('name' => $name, 'stored_name' => $stored, 'size_bytes' => strlen($bytes));
	}

	//A release, published at $at (a draft when null)
	private function release(array $product, string $version, ?string $at): array{
		list($id, $errors) = PouchReleases::add($this->db, $this->config, $product, $version, 'Notes for '.$version, $this->stored('bytes '.$version, 'pagerelic-'.$version.'.bin'));
		$this->assertSame(array(), $errors);
		if($at !== null){
			$this->assertTrue(PouchReleases::publish($this->db, $this->row('product_releases', $id), $at));
		}
		return $this->row('product_releases', $id);
	}

	//An order for the product, paid at $paid_at
	private function buy(array $product, ?string $paid_at): array{
		$items = array((int)$product['id'] => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, 'manual');
		if($paid_at !== null){
			PouchOrders::changeStatus($this->db, $this->row('orders', $placed['id']), 'paid');
			$this->db->where('id', $placed['id']);
			$this->db->update('orders', array('paid_at' => $paid_at));
		}
		return $this->row('orders', $placed['id']);
	}

	private function versions(array $entry): array{
		return array_column($entry['releases'], 'version');
	}

	public function testABuyerGetsReleasesUntilTheirUpdatesEnd(): void{
		$product = $this->software();
		$this->release($product, '1.0.0', '2025-01-01 00:00:00');
		$this->release($product, '1.1.0', '2026-02-28 11:59:59');
		$this->release($product, '1.2.0', '2026-02-28 12:00:00');
		$this->release($product, '2.0.0', null);
		$order = $this->buy($product, '2025-02-28 12:00:00');
		list($entry) = PouchReleases::forOrder($this->db, $order);
		$this->assertNull($entry['problem']);
		$this->assertSame('2026-02-28 12:00:00', $entry['updates_until']);
		$this->assertSame(array('1.1.0', '1.0.0'), $this->versions($entry), 'the end isn\'t included, nor are drafts');

		$this->db->where('id', $product['id']);
		$this->db->update('products', array('update_months' => null));
		$this->assertSame('2026-02-28 12:00:00', PouchReleases::forOrder($this->db, $order)[0]['updates_until'], 'what was sold stays as it was');
		list($forever) = PouchReleases::forOrder($this->db, $this->buy($this->row('products', $product['id']), '2025-02-28 12:00:00'));
		$this->assertNull($forever['updates_until']);
		$this->assertSame(array('1.2.0', '1.1.0', '1.0.0'), $this->versions($forever));
	}

	public function testUpdatesEndOnAShorterMonthsLastDay(): void{
		$end = function(string $paid, int $months){
			return PouchReleases::updatesUntil(array('paid_at' => $paid), array('update_months' => $months));
		};
		$this->assertSame('2026-02-28 09:30:00', $end('2026-01-31 09:30:00', 1));
		$this->assertSame('2025-02-28 09:30:00', $end('2024-02-29 09:30:00', 12));
		$this->assertSame('2027-12-15 00:00:00', $end('2026-12-15 00:00:00', 12));
	}

	public function testAccessFollowsThePayment(): void{
		$product = $this->software();
		$release = $this->release($product, '1.0.0', '2026-01-01 00:00:00');
		$order = $this->buy($product, null);
		$item = PouchReleases::forOrder($this->db, $order)[0]['item_id'];
		$link = $order['access_token'].'-'.$item.'-'.$release['id'];
		$this->assertStringContainsString('payment is confirmed', PouchReleases::find($this->db, $link)[3]);

		PouchOrders::changeStatus($this->db, $order, 'paid');
		list(, $found_item, $found) = PouchReleases::find($this->db, $link);
		$this->assertSame(array($item, '1.0.0'), array($found_item, $found['version']));
		PouchReleases::record($this->db, $item, $found);
		$this->assertSame(1, PouchReleases::downloadsFor($this->db, $order['id'])[$item][0]);

		//Part of the money back keeps access; all of it doesn't
		$refunded = function(int $cents) use ($order, $link){
			$this->db->where('id', $order['id']);
			$this->db->update('orders', array('refunded_cents' => $cents));
			return PouchReleases::find($this->db, $link)[3];
		};
		$this->assertNull($refunded(1000));
		$this->assertStringContainsString('refunded', $refunded((int)$order['total_cents']));
		$this->assertNull($refunded(0));

		$this->assertTrue(PouchReleases::setRevoked($this->db, $this->row('order_items', $item), true));
		$this->assertFalse(PouchReleases::setRevoked($this->db, $this->row('order_items', $item), true), 'once');
		$this->assertStringContainsString('turned off', PouchReleases::find($this->db, $link)[3]);
		$this->assertTrue(PouchReleases::setRevoked($this->db, $this->row('order_items', $item), false));
		$this->assertNull(PouchReleases::find($this->db, $link)[3]);

		$this->assertTrue(PouchReleases::withdraw($this->db, $release));
		$this->assertStringContainsString('no longer available', PouchReleases::find($this->db, $link)[3]);
	}

	public function testOneOrdersLinkDoesntOpenAnothersReleases(): void{
		$product = $this->software();
		$old = $this->release($product, '1.0.0', '2024-01-01 00:00:00');
		$new = $this->release($product, '3.0.0', '2026-06-01 00:00:00');
		$first = $this->buy($product, '2024-01-02 00:00:00');
		$second = $this->buy($product, '2026-05-01 00:00:00');
		$item = function(array $order){ return PouchReleases::forOrder($this->db, $order)[0]['item_id']; };
		$this->assertNull(PouchReleases::find($this->db, $first['access_token'].'-'.$item($first).'-'.$old['id'])[3]);
		$this->assertNotNull(PouchReleases::find($this->db, $first['access_token'].'-'.$item($first).'-'.$new['id'])[3], 'after its updates ended');
		$this->assertNotNull(PouchReleases::find($this->db, $first['access_token'].'-'.$item($second).'-'.$new['id'])[3], 'another order\'s item');
		$this->assertNull(PouchReleases::find($this->db, str_repeat('a', 64).'-1-1')[0]);
		$this->assertNull(PouchReleases::find($this->db, 'nonsense')[0]);
	}

	public function testTheLibraryAddsPurchasesUp(): void{
		$product = $this->software();
		$this->release($product, '1.0.0', '2023-06-01 00:00:00');
		$this->release($product, '1.5.0', '2025-03-01 00:00:00');
		$this->release($product, '2.0.0', '2026-06-01 00:00:00');
		$this->buy($product, '2023-07-01 00:00:00');
		$this->buy($this->software(array('name' => 'Another', 'slug' => 'another')), null);
		$link = PouchCustomers::createLink($this->db, 'shopper@example.com', '127.0.0.1');
		$customer = PouchCustomers::useLink($this->db, $link);
		$library = array_values(PouchReleases::library($this->db, $customer));
		$this->assertSame(array('pagerelic'), array_column($library, 'slug'), 'only what\'s paid for');
		$this->assertSame(array('1.0.0'), $this->versions($library[0]));

		$order = $this->buy($product, '2026-05-01 00:00:00');
		$this->db->where('id', $order['id']);
		$this->db->update('orders', array('customer_id' => $customer['id']));
		$library = array_values(PouchReleases::library($this->db, $customer));
		$this->assertSame(array('2.0.0', '1.5.0', '1.0.0'), $this->versions($library[0]));
		$this->assertSame('2027-05-01 00:00:00', $library[0]['updates_until']);

		//The newer purchase refunded: back to what the first one includes
		$this->db->where('id', $order['id']);
		$this->db->update('orders', array('refunded_cents' => $order['total_cents']));
		$library = array_values(PouchReleases::library($this->db, $customer));
		$this->assertNull($library[0]['problem']);
		$this->assertSame(array('1.0.0'), $this->versions($library[0]));
	}

	public function testReleasesMoveOneWay(): void{
		$product = $this->software();
		$release = $this->release($product, '1.0.0', '2026-01-01 00:00:00');
		$this->assertFalse(PouchReleases::publish($this->db, $release, '2020-01-01 00:00:00'), 'the date stays');
		$this->assertFalse(PouchReleases::deleteDraft($this->db, $this->config, $release));
		$this->assertTrue(PouchReleases::withdraw($this->db, $release));
		$this->assertFalse(PouchReleases::publish($this->db, $release));
		list($id, $errors) = PouchReleases::create($this->db, $this->config, $product, array('version' => '1.0.0'), null);
		$this->assertNull($id);
		$this->assertSame(array('version', 'file'), array_keys($errors));
		list(, $errors) = PouchReleases::create($this->db, $this->config, $product, array('version' => '../1'), null);
		$this->assertStringStartsWith('Enter a version', $errors['version']);

		$draft = $this->release($product, '1.1.0', null);
		$this->assertFileExists($this->dir.'/'.$draft['stored_name']);
		$this->assertTrue(PouchReleases::deleteDraft($this->db, $this->config, $draft));
		$this->assertFileDoesNotExist($this->dir.'/'.$draft['stored_name']);
	}

	private function zip(array $files): string{
		$path = $this->dir.'/'.bin2hex(random_bytes(6)).'.zip';
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::CREATE);
		foreach($files as $name => $bytes){
			$zip->addFromString($name, $bytes);
		}
		$zip->close();
		return $path;
	}

	public function testZipsAreChecked(): void{
		if(!class_exists('ZipArchive')){
			$this->markTestSkipped('Needs the zip extension.');
		}
		$plugin = "<?php\n/**\n * Plugin Name: PageRelic\n * Version: 1.2.0\n */";
		$good = $this->zip(array('pagerelic/pagerelic.php' => $plugin, 'pagerelic/readme.txt' => 'Hi', 'pagerelic/lib/a..b.php' => ''));
		$this->assertNull(PouchReleases::zipProblem($good, 'pagerelic.zip', '1.2.0'));
		$this->assertStringContainsString('says version 1.2.0, but you entered 1.3.0', PouchReleases::zipProblem($good, 'pagerelic.zip', '1.3.0'));
		$this->assertStringContainsString('unsafe path', PouchReleases::zipProblem($this->zip(array('a/../../x.php' => '')), 'x.zip', '1'));
		$this->assertNull(PouchReleases::zipProblem($this->zip(array('app/main.js' => '')), 'app.zip', '1'));
		file_put_contents($this->dir.'/bad', 'not a zip');
		$this->assertStringContainsString('can\'t be opened', PouchReleases::zipProblem($this->dir.'/bad', 'bad.ZIP', '1'));
		$this->assertNull(PouchReleases::zipProblem($this->dir.'/bad', 'bad.dmg', '1'));
		//A refused file isn't kept
		$file = $this->stored('not a zip', 'bad.zip');
		list($id) = PouchReleases::add($this->db, $this->config, $this->software(), '1', null, $file);
		$this->assertNull($id);
		$this->assertFileDoesNotExist($this->dir.'/'.$file['stored_name']);
	}

	public function testSoftwareIsDigitalAndSoldOneAtATime(): void{
		$form = array('name' => 'App', 'price' => '29', 'inventory' => '0', 'status' => 'active', 'has_digital_field' => '1', 'is_software' => '1', 'update_months' => '12');
		list($clean, $errors) = PouchCatalog::validateProduct($this->db, $form);
		$this->assertSame(array(), $errors);
		$this->assertSame(array(1, 1, 12), array($clean['is_digital'], $clean['is_software'], $clean['update_months']));
		list($clean) = PouchCatalog::validateProduct($this->db, array('update_months' => '') + $form);
		$this->assertNull($clean['update_months']);
		foreach(array('0', '121', '1.5', '-3') as $months){
			list(, $errors) = PouchCatalog::validateProduct($this->db, array('update_months' => $months) + $form);
			$this->assertArrayHasKey('update_months', $errors, $months);
		}
		list(, $errors) = PouchCatalog::validateProduct($this->db, $form + array('is_gift_card' => '1'));
		$this->assertArrayHasKey('is_gift_card', $errors);

		$product = $this->software();
		$items = array((int)$product['id'] => 3);
		list($lines, $subtotal, $notices) = (new PouchCart($items))->lines($this->db);
		$this->assertSame(array(1, 2900, 1), array($lines[0]['quantity'], $subtotal, count($notices)));
	}

	public function testEmailsLinkToTheLatestVersion(): void{
		$product = $this->software();
		$settings = array('store_email' => 'shop@example.com') + PouchSettings::DEFAULTS;
		$first = $this->buy($product, date('Y-m-d H:i:s'));
		PouchNotifications::downloadsReady($this->db, $first['id'], $settings, $this->config);
		$this->release($product, '1.0.0', '2026-01-01 00:00:00');
		$latest = $this->release($product, '1.1.0', '2026-02-01 00:00:00');
		PouchNotifications::downloadsReady($this->db, $first['id'], $settings, $this->config);
		$this->assertCount(2, $this->transport->sent);
		$this->assertStringContainsString('once it\'s out', $this->transport->sent[0]->getTextBody());
		$text = $this->transport->sent[1]->getTextBody();
		$this->assertStringContainsString('version 1.1.0', $text);
		$this->assertStringContainsString('-'.$latest['id'], $text);
		$this->assertStringNotContainsString('1.0.0', $text);
		$this->assertStringContainsString('/library', $this->transport->sent[1]->getHtmlBody());
	}
}
