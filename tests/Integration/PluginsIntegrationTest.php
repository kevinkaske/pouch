<?php
require_once __DIR__.'/DatabaseTestCase.php';

//Turning plugins on, their saved settings and state, and store events
//reaching them (with tests/fixtures/plugins/demo)
final class PluginsIntegrationTest extends DatabaseTestCase{
	private $dir;
	private $error_log;

	protected function setUp(): void{
		parent::setUp();
		$this->dir = PouchPlugins::$dir;
		PouchPlugins::$dir = ROOT.'/tests/fixtures/plugins';
		PouchPlugins::forget();
		require_once ROOT.'/tests/fixtures/plugins/demo/plugin.php';
		PouchTestDemoPlugin::$heard = array();
		PouchTestDemoPlugin::$fail = false;
		PouchTestDemoPlugin::$during = null;
		PouchTestDemoPlugin::$event_ids = array();
		//Broken plugins are logged; keep the test output clean
		$this->error_log = ini_set('error_log', '/dev/null');
	}

	protected function tearDown(): void{
		PouchPlugins::$dir = $this->dir;
		PouchPlugins::forget();
		ini_set('error_log', (string)$this->error_log);
	}

	private function turnOnDemo(): void{
		PouchPlugins::saveSettings($this->db, 'demo', array('api_key' => '12345678', 'region' => 'eu'));
		PouchPlugins::setEnabled($this->db, 'demo', true);
	}

	private function paidOrder(): array{
		$items = array($this->product() => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$this->db->where('id', $placed['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		$this->db->where('id', $placed['id']);
		return $this->db->getOne('orders');
	}

	private function events(): array{
		$this->db->orderBy('id', 'asc');
		return $this->db->get('plugin_events');
	}

	public function testSettingsTheSwitchAndStateAreSaved(): void{
		$this->assertFalse(PouchPlugins::isEnabled($this->db, 'demo'));
		$this->assertNull(PouchPlugins::enabledPlugin($this->db, 'demo'));
		$this->turnOnDemo();
		$plugin = PouchPlugins::enabledPlugin($this->db, 'demo');
		$this->assertInstanceOf(PouchTestDemoPlugin::class, $plugin);
		$this->assertSame('eu', $plugin->setting('region'));
		$this->assertSame(array('hello' => 'Pat', 'region' => 'eu'), json_decode($plugin->handleRequest(new PouchPluginRequest('GET', array('name' => 'Pat')), new PouchPluginContext($this->db, 'demo', array(), array()))->body, true));

		PouchPlugins::setEnabled($this->db, 'demo', false);
		$this->assertNull(PouchPlugins::enabledPlugin($this->db, 'demo'));
		$this->assertSame('12345678', PouchPlugins::load($this->db, 'demo')->setting('api_key'), 'settings are kept while it\'s off');
		$this->assertNull(PouchPlugins::enabledPlugin($this->db, '../demo'));

		PouchPlugins::saveState($this->db, 'demo', array('a' => 1));
		PouchPlugins::saveState($this->db, 'demo', array('b' => 2));
		$this->assertSame(array('a' => 1, 'b' => 2), PouchPlugins::state($this->db, 'demo'));
		$this->assertSame(array(), PouchPlugins::state($this->db, 'no-class'));
	}

	public function testEventsReachPluginsThatListen(): void{
		$this->turnOnDemo();
		$this->assertTrue(PouchWebhooks::wanted($this->db, 'order.paid'), 'without any webhook endpoints');
		$this->assertFalse(PouchWebhooks::wanted($this->db, 'review.created'));
		$order = $this->paidOrder();

		$events = $this->events();
		$this->assertCount(1, $events, 'order.created has no handler, so only order.paid');
		$this->assertSame('order.paid', $events[0]['event']);
		$this->assertSame('pending', $events[0]['status']);
		$this->assertSame((int)$order['number'], json_decode($events[0]['payload'], true)['number']);
		$this->assertCount(0, $this->db->get('webhook_deliveries'));

		$this->assertSame(array(1, 0), PouchPlugins::retry($this->db, array()));
		$this->assertSame(array((int)$order['number']), PouchTestDemoPlugin::$heard);
		$this->assertSame((int)$order['number'], PouchPlugins::state($this->db, 'demo')['last_paid']);
		$this->assertSame('done', $this->events()[0]['status']);
		$this->assertSame(array(0, 0), PouchPlugins::retry($this->db, array()), 'once');
	}

	public function testFailedEventsAreTriedAgainThenFail(): void{
		$this->turnOnDemo();
		PouchTestDemoPlugin::$fail = true;
		$this->paidOrder();
		$this->assertSame(array(0, 1), PouchPlugins::retry($this->db, array()));
		$event = $this->events()[0];
		$this->assertSame('pending', $event['status']);
		$this->assertSame(1, (int)$event['attempts']);
		$this->assertSame('The service is down.', $event['last_error']);
		$this->assertEqualsWithDelta(time() + 60, strtotime($event['next_attempt_at']), 5);
		$this->assertSame(array(0, 0), PouchPlugins::retry($this->db, array()), 'not due yet');

		for($i = 2; $i <= count(PouchPlugins::RETRY_DELAYS) + 1; $i++){
			$this->db->update('plugin_events', array('next_attempt_at' => date('Y-m-d H:i:s', time() - 1)));
			PouchPlugins::retry($this->db, array());
		}
		$event = $this->events()[0];
		$this->assertSame('failed', $event['status']);
		$this->assertSame(6, (int)$event['attempts']);
		$this->assertNull($event['next_attempt_at']);

		PouchTestDemoPlugin::$fail = false;
		$this->assertTrue(PouchPlugins::rerun($this->db, $event));
		$this->assertFalse(PouchPlugins::rerun($this->db, $this->events()[0]), 'only failed events');
		$this->assertSame(array(1, 0), PouchPlugins::retry($this->db, array()));
		$this->assertSame('done', $this->events()[0]['status']);
	}

	public function testEventsForAPluginTurnedOffAreSkipped(): void{
		$this->turnOnDemo();
		$this->paidOrder();
		PouchPlugins::setEnabled($this->db, 'demo', false);
		$this->assertSame(array(0, 0), PouchPlugins::retry($this->db, array()));
		$event = $this->events()[0];
		$this->assertSame('skipped', $event['status']);
		$this->assertStringContainsString('turned off', $event['last_error']);
		$this->assertSame(array(), PouchTestDemoPlugin::$heard);
	}

	public function testNothingIsQueuedWhenNoPluginListensOrTheChangeIsUndone(): void{
		$this->paidOrder();
		$this->assertCount(0, $this->events(), 'the plugin is off');

		$this->turnOnDemo();
		$this->db->startTransaction();
		PouchPlugins::queue($this->db, 'order.paid', array('number' => 1));
		$this->db->rollback();
		$this->assertCount(0, $this->events());
	}

	public function testABrokenPluginThatsOnDoesntBreakTheStore(): void{
		PouchPlugins::setEnabled($this->db, 'load-error', true);
		PouchPlugins::setEnabled($this->db, 'gone', true);
		$this->turnOnDemo();
		$this->assertSame(array('demo'), array_keys(PouchPlugins::enabled($this->db)));
		$this->assertNull(PouchPlugins::enabledPlugin($this->db, 'load-error'));
		$this->assertSame('paid', $this->paidOrder()['status']);
		$this->assertCount(1, $this->events());
	}

	public function testARunThatOutlastsItsClaimDoesntOverwriteTheNextRun(): void{
		$this->turnOnDemo();
		$this->paidOrder();
		$id = (int)$this->events()[0]['id'];
		//While this run is still going, its claim runs out and another run finishes the event
		PouchTestDemoPlugin::$during = function(PouchPluginContext $context){
			$context->db->where('id', $context->event_id);
			$context->db->update('plugin_events', array('status' => 'done', 'next_attempt_at' => null, 'completed_at' => date('Y-m-d H:i:s')));
		};
		PouchTestDemoPlugin::$fail = true;
		$this->assertNull(PouchPlugins::attempt($this->db, $id, array()), 'the late run\'s failure isn\'t recorded');
		$this->assertSame('done', $this->events()[0]['status']);
		$this->assertSame(array($id), PouchTestDemoPlugin::$event_ids, 'plugins get the event\'s id');
	}
}
