<?php
use PHPUnit\Framework\TestCase;

//The plugin folder, manifests and settings rules. The database parts are in
//tests/Integration/PluginsTest.php.
final class PluginsTest extends TestCase{
	private $dir;

	protected function setUp(): void{
		$this->dir = PouchPlugins::$dir;
		PouchPlugins::$dir = ROOT.'/tests/fixtures/plugins';
		PouchPlugins::forget();
	}

	protected function tearDown(): void{
		PouchPlugins::$dir = $this->dir;
		PouchPlugins::forget();
	}

	private function demo(array $settings = array()): PouchPlugin{
		require_once ROOT.'/tests/fixtures/plugins/demo/plugin.php';
		return new PouchTestDemoPlugin('demo', PouchPlugins::manifest('demo'), ROOT.'/tests/fixtures/plugins/demo', $settings);
	}

	public function testPluginFoldersAreListedByName(): void{
		$all = PouchPlugins::available();
		$this->assertSame(array('broken-json', 'demo', 'demo-pay', 'licenses', 'load-error', 'no-class', 'wrong-class'), array_keys($all), 'not_a_valid_id isn\'t a plugin id');
		$this->assertSame('Demo', $all['demo']['name']);
		$this->assertSame('0.1.0', $all['demo']['version']);
		$this->assertSame('PouchTestDemoPlugin', $all['demo']['class']);
		$this->assertSame('', $all['demo']['url'], 'only http(s) links');
		$this->assertNull($all['demo']['error']);
		$this->assertStringContainsString('valid JSON', $all['broken-json']['error']);
		$this->assertStringContainsString('"class"', $all['no-class']['error']);
		$this->assertNull(PouchPlugins::manifest('missing'));

		PouchPlugins::$dir = ROOT.'/no-such-folder';
		$this->assertSame(array(), PouchPlugins::available());
	}

	public function testPluginsThatCantLoadSayWhy(): void{
		$expected = array(
			'broken-json' => 'valid JSON',
			'no-class' => '"class"',
			'load-error' => 'Its code has an error: Missing the vendor library.',
			'wrong-class' => 'needs a class PouchTestExpectedPlugin that extends PouchPlugin',
			'missing' => 'There\'s no plugin called “missing”',
		);
		foreach($expected as $id => $message){
			try{
				PouchPlugins::load(null, $id);
				$this->fail($id.' loaded');
			}catch(PouchPluginException $e){
				$this->assertStringContainsString($message, $e->getMessage(), $id);
			}
		}
	}

	public function testSettingsFieldsAreCheckedAndFilledIn(): void{
		$fields = PouchPlugins::fields($this->demo());
		$this->assertSame(array('api_key', 'region', 'note', 'loud'), array_keys($fields), 'fields with a bad name or no label are left out');
		$this->assertSame('secret', $fields['api_key']['type']);
		$this->assertTrue($fields['api_key']['required']);
		$this->assertSame(8, $fields['api_key']['min']);
		$this->assertSame('text', $fields['note']['type']);
		$this->assertSame(5, $fields['note']['max']);
		$this->assertSame(200, $fields['api_key']['max']);
		$this->assertFalse($fields['loud']['default']);
		$this->assertSame(array('us' => 'United States', 'eu' => 'Europe'), $fields['region']['options']);
	}

	public function testSettingsAreValidated(): void{
		$plugin = $this->demo();
		list($clean, $errors) = PouchPlugins::validateSettings($plugin, array('api_key' => 'short', 'region' => 'mars', 'note' => 'too long', 'loud' => '1'), array());
		$this->assertSame(array(
			'api_key' => 'Use at least 8 characters.',
			'region' => 'Choose one of the options.',
			'note' => 'Keep it to 5 characters or fewer.',
		), $errors);
		$this->assertSame('us', $clean['region']);
		$this->assertTrue($clean['loud']);

		list($clean, $errors) = PouchPlugins::validateSettings($plugin, array('api_key' => '  ', 'region' => 'eu', 'loud' => '0'), array());
		$this->assertSame(array('api_key' => 'Fill in API key.'), $errors);
		$this->assertSame('eu', $clean['region']);
		$this->assertFalse($clean['loud']);

		list($clean, $errors) = PouchPlugins::validateSettings($plugin, array('api_key' => ''), array('api_key' => 'saved-secret'));
		$this->assertSame(array(), $errors, 'a blank secret keeps the saved one');
		$this->assertSame('saved-secret', $clean['api_key']);

		list(, $errors) = PouchPlugins::validateSettings($plugin, array('api_key' => 'revoked-key'), array());
		$this->assertSame(array('api_key' => 'That key was revoked.'), $errors, 'the plugin\'s own rules, for its own fields');
	}

	public function testRequiredSettingsComeBeforeTurningOn(): void{
		$this->assertSame(array('api_key' => 'API key'), PouchPlugins::missingSettings($this->demo()));
		$this->assertSame(array(), PouchPlugins::missingSettings($this->demo(array('api_key' => '12345678'))));
		$this->assertSame('us', $this->demo()->setting('region'), 'the default');
		$this->assertSame('eu', $this->demo(array('region' => 'eu'))->setting('region'));
		$this->assertSame(array('api_key' => '', 'region' => 'us', 'note' => '', 'loud' => false), $this->demo()->settings());
	}

	public function testOnlyRealEventsWithHandlersCount(): void{
		$this->assertSame(array('order.paid' => 'orderPaid'), PouchPlugins::eventsOf($this->demo()));
	}

	public function testRequestsAreReadThroughPooch(): void{
		$basic = function(array $server){
			$request = PouchPluginRequest::fromPooch(PoochRequest::fromServer($server + array('REQUEST_METHOD' => 'POST'), array(), array(), 'body'), array());
			return array($request->username, $request->password);
		};
		$this->assertSame(array('shipstation', 'pa:ss'), $basic(array('HTTP_AUTHORIZATION' => 'Basic '.base64_encode('shipstation:pa:ss'))));
		$this->assertSame(array('shipstation', 'pa:ss'), $basic(array('REDIRECT_HTTP_AUTHORIZATION' => 'Basic '.base64_encode('shipstation:pa:ss'))), 'Apache after a rewrite');
		$this->assertSame(array(null, null), $basic(array('HTTP_AUTHORIZATION' => 'Bearer abc')));
		$this->assertSame(array(null, null), $basic(array()));

		$request = PouchPluginRequest::fromPooch(PoochRequest::fromServer(array('REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/xml'), array(), array(), '<x/>'), array('action' => 'shipnotify'));
		$this->assertSame('POST', $request->method);
		$this->assertSame('<x/>', $request->body);
		$this->assertSame('application/xml', $request->header('Content-Type'));
		$this->assertSame('shipnotify', $request->query('action'));
		$this->assertNull(PouchPluginRequest::fromPooch(PoochRequest::fromServer(array('REQUEST_METHOD' => 'POST'), array(), array(), str_repeat('x', PouchPluginRequest::MAX_BODY + 1)), array()), 'too large');

		$request = new PouchPluginRequest('post', array('a' => 'b', 'list' => array('x')), array('X-Thing' => 'yes'));
		$this->assertSame('POST', $request->method);
		$this->assertSame('b', $request->query('a'));
		$this->assertNull($request->query('list'), 'only strings');
		$this->assertSame('yes', $request->header('x-thing'));
	}
}
