<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

//What plugins get for software purchases: rows of their own, rate limits,
//details shown to buyers, a check of what a purchase may download, and signed
//download links (with tests/fixtures/plugins/licenses)
final class PluginPurchasesTest extends DatabaseTestCase{
	private $plugins_dir;
	private $error_log;
	private MemoryTransport $transport;
	private array $config;
	private string $dir;

	protected function setUp(): void{
		parent::setUp();
		$this->plugins_dir = PouchPlugins::$dir;
		PouchPlugins::$dir = ROOT.'/tests/fixtures/plugins';
		PouchPlugins::forget();
		require_once ROOT.'/tests/fixtures/plugins/licenses/plugin.php';
		PouchTestLicensesPlugin::$fail = false;
		$this->error_log = ini_set('error_log', '/dev/null');
		$this->dir = sys_get_temp_dir().'/pouch-plugin-purchases-'.bin2hex(random_bytes(4));
		mkdir($this->dir);
		$this->config = array('downloads' => array('dir' => $this->dir, 'max_bytes' => 1048576), 'mail' => array('from' => 'shop@example.com', 'dsn' => ''),
			'env' => 'test', 'job_key' => 'a-job-key-of-32-characters-long!');
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
		PouchPlugins::$dir = $this->plugins_dir;
		PouchPlugins::forget();
		ini_set('error_log', (string)$this->error_log);
		array_map('unlink', glob($this->dir.'/*'));
		rmdir($this->dir);
	}

	private function context(string $plugin = 'licenses'): PouchPluginContext{
		return new PouchPluginContext($this->db, $plugin, PouchSettings::DEFAULTS, $this->config);
	}

	private function row(string $table, int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne($table);
	}

	private function software(string $slug = 'pagerelic'): array{
		return $this->row('products', $this->product(array('name' => ucfirst($slug), 'slug' => $slug, 'is_digital' => 1, 'is_software' => 1, 'update_months' => 12, 'track_inventory' => 0, 'price_cents' => 2900)));
	}

	private function release(array $product, string $version, string $at): array{
		$stored = bin2hex(random_bytes(32));
		file_put_contents($this->dir.'/'.$stored, 'zip '.$version);
		list($id, $errors) = PouchReleases::add($this->db, $this->config, $product, $version, null, array('name' => $product['slug'].'.bin', 'stored_name' => $stored, 'size_bytes' => 4 + strlen($version)));
		$this->assertSame(array(), $errors);
		PouchReleases::publish($this->db, $this->row('product_releases', $id), $at);
		return $this->row('product_releases', $id);
	}

	//A paid order for the product: array($order, $item_id)
	private function buy(array $product, bool $paid = true): array{
		$items = array((int)$product['id'] => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS, 'manual');
		if($paid){
			PouchOrders::changeStatus($this->db, $this->row('orders', $placed['id']), 'paid');
		}
		$order = $this->row('orders', $placed['id']);
		$this->db->where('order_id', $placed['id']);
		return array($order, (int)$this->db->getValue('order_items', 'id'));
	}

	public function testRecordsAreKeptByKindAndKey(): void{
		$keys = $this->context()->records('keys');
		$this->assertTrue($keys->add('a', array('n' => 1), 7));
		$this->assertFalse($keys->add('a', array('n' => 2)), 'once');
		$this->assertSame(array('n' => 1), $keys->get('a')['data']);
		$keys->put('a', array('n' => 3), 7);
		$keys->put('b', array('n' => 4));
		$this->assertSame(array(3, 7), array($keys->get('a')['data']['n'], $keys->get('a')['order_item_id']));
		$this->assertSame(array('a'), array_column($keys->forItem(7), 'key'));
		$this->assertSame(array('b', 'a'), array_column($keys->latest(), 'key'));
		$this->assertSame(2, $keys->count());
		//Another kind, or another plugin, has its own rows
		$this->assertNull($this->context()->records('sites')->get('a'));
		$this->assertNull($this->context('demo')->records('keys')->get('a'));
		$this->assertTrue($this->context('demo')->records('keys')->add('a', array()));
		$this->assertTrue($keys->delete('a'));
		$this->assertFalse($keys->delete('a'));
		$this->assertNull($keys->get('a'));
		foreach(array(fn() => $this->context()->records('Bad kind'), fn() => $keys->get(''), fn() => $keys->put(str_repeat('x', 192), array()),
			fn() => $keys->put('big', array(str_repeat('x', 70000)))) as $bad){
			try{
				$bad();
				$this->fail('Should have thrown.');
			}catch(InvalidArgumentException $e){
				$this->assertStringContainsString('Pouch:', $e->getMessage());
			}
		}
	}

	public function testRateLimitsCountPerNameAndWindow(): void{
		$context = $this->context();
		$this->assertSame(array(false, false, true), array($context->tooMany('ip:1', 2, 60), $context->tooMany('ip:1', 2, 60), $context->tooMany('ip:1', 2, 60)));
		$this->assertFalse($context->tooMany('ip:2', 2, 60), 'another name');
		$this->assertFalse($this->context('demo')->tooMany('ip:1', 2, 60), 'another plugin');
		$this->expectException(InvalidArgumentException::class);
		$context->tooMany('ip:1', 2, 86401);
	}

	public function testPluginAddressesCanHaveParts(): void{
		$this->assertSame(array('licenses', ''), PouchPluginRequest::split('/plugins/licenses'));
		$this->assertSame(array('licenses', 'check/v1'), PouchPluginRequest::split('/portal/plugins/licenses/check/v1/', 'portal'));
		$this->assertSame(array(null, ''), PouchPluginRequest::split('/portal/plugins', 'portal'));
		$this->assertSame(array(null, ''), PouchPluginRequest::split('/other/licenses/check'));
		$this->assertStringEndsWith('/plugins/licenses/check', $this->context()->url('/check'));
		$this->assertStringEndsWith('/plugins/licenses', $this->context()->url());
	}

	public function testAPurchaseSaysWhatItMayDownload(): void{
		$product = $this->software();
		$this->release($product, '1.0.0', '2026-01-01 00:00:00');
		list($order, $item) = $this->buy($product, false);
		$this->assertNull(PouchReleases::forItem($this->db, 999999));
		list($found, $entry) = PouchReleases::forItem($this->db, $item);
		$this->assertSame(array($order['id'], 'unpaid', array()), array($found['id'], $entry['access'], $entry['releases']));

		PouchOrders::changeStatus($this->db, $order, 'paid');
		$latest = $this->release($product, '1.1.0', date('Y-m-d H:i:s', time() - 60));
		$entry = PouchReleases::forItem($this->db, $item)[1];
		$this->assertSame(array(null, array('1.1.0', '1.0.0')), array($entry['access'], array_column($entry['releases'], 'version')));
		$this->assertSame('1.1.0', PouchReleases::latest($this->db, $product['id'])['version']);

		$access = function(array $changes) use ($order, $item){
			$this->db->where('id', $order['id']);
			$this->db->update('orders', $changes);
			return PouchReleases::forItem($this->db, $item)[1]['access'];
		};
		$this->assertSame('disputed', $access(array('dispute_status' => 'open')));
		$this->assertSame('disputed', $access(array('dispute_status' => 'lost')));
		$this->assertNull($access(array('dispute_status' => 'won')));
		$this->assertSame('refunded', $access(array('refunded_cents' => 2900)));
		$this->assertNull($access(array('refunded_cents' => 0)));
		PouchReleases::setRevoked($this->db, $this->row('order_items', $item), true);
		$this->assertSame('revoked', PouchReleases::forItem($this->db, $item)[1]['access']);
		$this->assertSame('cancelled', $access(array('status' => 'cancelled')));
		$this->assertSame($latest['id'], PouchReleases::latest($this->db, $product['id'])['id'], 'what\'s out, whoever asks');
	}

	public function testSignedLinksAreCheckedAndExpire(): void{
		$product = $this->software();
		$release = $this->release($product, '1.0.0', '2026-01-01 00:00:00');
		list(, $item) = $this->buy($product);
		$link = function(string $url){ return substr($url, strrpos($url, '/') + 1); };
		$now = time();
		$url = PouchReleases::signedUrl($this->config, $item, $release['id'], 600, $now);
		$this->assertStringContainsString('/downloads/signed/'.$item.'-'.$release['id'].'-', $url);
		$this->assertSame(array($item, (int)$release['id'], null), PouchReleases::readSigned($this->config, $link($url), $now + 600));
		$this->assertSame('That download link has expired.', PouchReleases::readSigned($this->config, $link($url), $now + 601)[2]);
		//Another item, release or time, or another server's key, isn't signed
		$parts = explode('-', $link($url));
		foreach(array(array(0, $item + 1), array(1, $release['id'] + 1), array(2, $now + 9999)) as list($at, $value)){
			$bad = $parts;
			$bad[$at] = (string)$value;
			$this->assertSame('That download link isn\'t right.', PouchReleases::readSigned($this->config, implode('-', $bad), $now)[2]);
		}
		$this->assertSame('That download link isn\'t right.', PouchReleases::readSigned(array('job_key' => str_repeat('b', 32)) + $this->config, $link($url), $now)[2]);
		$this->assertSame('That download link isn\'t right.', PouchReleases::readSigned($this->config, 'nonsense', $now)[2]);
		//At most a day, and none without a JOB_KEY
		$this->assertLessThanOrEqual($now + 86400, (int)explode('-', $link(PouchReleases::signedUrl($this->config, $item, $release['id'], 999999, $now)))[2]);
		$this->assertNull(PouchReleases::signedUrl(array('job_key' => 'short') + $this->config, $item, $release['id']));
		$this->assertSame('That download link isn\'t right.', PouchReleases::readSigned(array('job_key' => '') + $this->config, $link($url), $now)[2]);
	}

	public function testPluginsShowBuyersDetailsOfTheirPurchase(): void{
		$product = $this->software();
		$this->release($product, '1.0.0', '2026-01-01 00:00:00');
		$other = $this->software('another');
		list($order, $item) = $this->buy($product);
		//Off: nothing
		$this->assertArrayNotHasKey('details', PouchReleases::forOrder($this->db, $order)[0], 'without settings');
		$this->assertSame(array(), PouchReleases::forOrder($this->db, $order, PouchSettings::DEFAULTS, $this->config)[0]['details']);

		PouchPlugins::setEnabled($this->db, 'licenses', true);
		$details = PouchReleases::forOrder($this->db, $order, PouchSettings::DEFAULTS, $this->config)[0]['details'];
		$this->assertCount(1, $details, 'rows without a value are left out');
		$this->assertSame('License key', $details[0]['label']);
		$key = $details[0]['value'];
		$this->assertMatchesRegularExpression('/^KEY-[a-f0-9]{16}$/', $key);
		$this->assertSame($key, PouchReleases::forOrder($this->db, $order, PouchSettings::DEFAULTS, $this->config)[0]['details'][0]['value'], 'made once');
		list($order2) = $this->buy($other);
		$this->assertSame(array(), PouchReleases::forOrder($this->db, $order2, PouchSettings::DEFAULTS, $this->config)[0]['details'], 'only for its products');

		//In the email with the downloads, escaped
		$settings = array('store_email' => 'shop@example.com') + PouchSettings::DEFAULTS;
		PouchNotifications::downloadsReady($this->db, $order['id'], $settings, $this->config);
		$this->assertStringContainsString('License key: '.$key, $this->transport->sent[0]->getTextBody());
		$this->assertStringContainsString($key.'</code>', $this->transport->sent[0]->getHtmlBody());
		$this->assertStringContainsString('&lt;PageRelic&gt;', $this->transport->sent[0]->getHtmlBody());

		//The library keeps every purchase's own key
		$this->buy($product);
		$customer = PouchCustomers::useLink($this->db, PouchCustomers::createLink($this->db, 'shopper@example.com', '127.0.0.1'));
		$library = PouchReleases::library($this->db, $customer, PouchSettings::DEFAULTS, $this->config);
		$keys = array_column($library[(int)$product['id']]['details'], 'value');
		$this->assertCount(2, array_unique($keys));
		$this->assertContains($key, $keys);

		//A plugin that fails is left out
		PouchTestLicensesPlugin::$fail = true;
		$this->assertSame(array(), PouchReleases::forOrder($this->db, $order, PouchSettings::DEFAULTS, $this->config)[0]['details']);
	}

	public function testAnUpdateCheckGetsASignedLinkThatChecksAgain(): void{
		$product = $this->software();
		$release = $this->release($product, '1.0.0', '2026-01-01 00:00:00');
		list($order, $item) = $this->buy($product);
		PouchPlugins::setEnabled($this->db, 'licenses', true);
		$key = PouchReleases::forOrder($this->db, $order, PouchSettings::DEFAULTS, $this->config)[0]['details'][0]['value'];
		$plugin = PouchPlugins::enabledPlugin($this->db, 'licenses');
		$ask = function(string $path, string $key, string $ip = '10.0.0.1') use ($plugin){
			$response = $plugin->handleRequest(new PouchPluginRequest('GET', array('key' => $key), array(), '', null, null, $path, $ip), $this->context());
			return array($response->status, json_decode($response->body, true));
		};
		list($status, $answer) = $ask('/check/', $key);
		$this->assertSame(array(200, null, '1.0.0'), array($status, $answer['access'], $answer['version']));
		$this->assertSame(array((int)$item, (int)$release['id'], null), PouchReleases::readSigned($this->config, substr($answer['package'], strrpos($answer['package'], '/') + 1)));
		$this->assertSame('invalid', $ask('check', 'KEY-wrong')[1]['access']);
		$this->assertSame(404, $ask('other', $key)[0]);
		$this->assertSame(429, $ask('check', $key)[0], 'a fourth try from one address in a minute');
		$this->assertSame(200, $ask('check', $key, '10.0.0.2')[0]);
	}
}
