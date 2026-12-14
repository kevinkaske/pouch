<?php
use PHPUnit\Framework\TestCase;

//The ShipStation plugin's parts that need no database. Exports and shipment
//notices are in tests/Integration/ShipStationOrdersTest.php.
final class ShipStationTest extends TestCase{
	public static function setUpBeforeClass(): void{
		require_once ROOT.'/plugins/shipstation/plugin.php';
	}

	private function plugin(array $settings = array('username' => 'ss-user', 'password' => 'a-long-password-123')): ShipStationPlugin{
		return new ShipStationPlugin('shipstation', array('name' => 'ShipStation'), ROOT.'/plugins/shipstation', $settings);
	}

	private function context(): PouchPluginContext{
		return new PouchPluginContext(null, 'shipstation', array(), array());
	}

	public function testDatesAreReadAsShipStationSendsThem(): void{
		$this->assertSame(mktime(17, 5, 0, 12, 31, 2026), ShipStationPlugin::parseDate('12/31/2026 17:05'));
		$this->assertSame(mktime(17, 5, 9, 12, 31, 2026), ShipStationPlugin::parseDate('12/31/2026 17:05:09'));
		$this->assertSame(mktime(17, 5, 0, 1, 2, 2026), ShipStationPlugin::parseDate('1/2/2026 5:05 PM'));
		$this->assertSame(mktime(0, 30, 0, 1, 2, 2026), ShipStationPlugin::parseDate('01/02/2026 12:30 am'));
		$this->assertSame(mktime(0, 0, 0, 12, 31, 2026), ShipStationPlugin::parseDate(' 12/31/2026 '));
		foreach(array('2026-12-31', '02/30/2026 10:00', '12/31/2026 24:00', '13/01/2026 10:00', '1/2/2026 13:00 PM', '12/31/26', '', null) as $bad){
			$this->assertNull(ShipStationPlugin::parseDate($bad), var_export($bad, true));
		}
	}

	public function testShipStationSignsInWithTheSavedUsernameAndPassword(): void{
		$plugin = $this->plugin();
		$this->assertTrue($plugin->signedIn(new PouchPluginRequest('GET', array(), array(), '', 'ss-user', 'a-long-password-123')), 'HTTP Basic');
		$this->assertTrue($plugin->signedIn(new PouchPluginRequest('GET', array('SS-UserName' => 'ss-user', 'SS-Password' => 'a-long-password-123'))), 'query string');
		$this->assertFalse($plugin->signedIn(new PouchPluginRequest('GET', array(), array(), '', 'ss-user', 'wrong')));
		$this->assertFalse($plugin->signedIn(new PouchPluginRequest('GET', array('SS-UserName' => 'someone', 'SS-Password' => 'a-long-password-123'))));
		$this->assertFalse($plugin->signedIn(new PouchPluginRequest('GET', array('SS-UserName' => 'ss-user', 'SS-Password' => 'a-long-password-123'), array(), '', 'ss-user', 'wrong')), 'Basic wins when sent');
		$this->assertFalse($plugin->signedIn(new PouchPluginRequest('GET')));
		$this->assertFalse($this->plugin(array())->signedIn(new PouchPluginRequest('GET', array('SS-UserName' => '', 'SS-Password' => ''))), 'never without saved settings');

		$response = $plugin->handleRequest(new PouchPluginRequest('GET', array('action' => 'export')), $this->context());
		$this->assertSame(401, $response->status);
		$this->assertStringStartsWith('Basic', $response->headers['WWW-Authenticate']);

		$response = $plugin->handleRequest(new PouchPluginRequest('GET', array('action' => 'shipnotify'), array(), '', 'ss-user', 'a-long-password-123'), $this->context());
		$this->assertSame(400, $response->status, 'shipnotify is a POST');
	}

	public function testShipNoticeBodiesAreRead(): void{
		$xml = '<?xml version="1.0" encoding="utf-8"?><ShipNotice><OrderNumber>1001</OrderNumber><OrderID>5</OrderID><CustomerCode>a@example.com</CustomerCode>'
			.'<Carrier>USPS</Carrier><Service><![CDATA[Priority Mail & more]]></Service><TrackingNumber> 9400 1000 </TrackingNumber><ShipDate>12/31/2026</ShipDate>'
			.'<Items><Item><SKU>TOTE</SKU><Quantity>1</Quantity></Item></Items></ShipNotice>';
		$this->assertSame(array(
			'OrderNumber' => '1001', 'OrderID' => '5', 'Carrier' => 'USPS', 'Service' => 'Priority Mail & more', 'TrackingNumber' => '9400 1000', 'ShipDate' => '12/31/2026',
		), ShipStationPlugin::parseShipNotice($xml));
		$this->assertSame(array(), ShipStationPlugin::parseShipNotice('not xml'));
		$this->assertSame(array(), ShipStationPlugin::parseShipNotice(''));

		$file = tempnam(sys_get_temp_dir(), 'pouch');
		file_put_contents($file, 'SECRET-FILE');
		$xxe = '<?xml version="1.0"?><!DOCTYPE n [<!ENTITY x SYSTEM "file://'.$file.'">]><ShipNotice><OrderNumber>&x;</OrderNumber></ShipNotice>';
		$read = ShipStationPlugin::parseShipNotice($xxe);
		unlink($file);
		$this->assertStringNotContainsString('SECRET-FILE', $read['OrderNumber'] ?? '', 'files are never read into a notice');
	}

	public function testTrackingLinksForCommonCarriers(): void{
		$this->assertSame(array('tracking_carrier' => 'USPS', 'tracking_number' => '9400 1', 'tracking_url' => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=9400%201'), ShipStationPlugin::tracking(' USPS ', '9400 1'));
		$this->assertSame('https://tools.usps.com/go/TrackConfirmAction?tLabels=1', ShipStationPlugin::tracking('stamps_com', '1')['tracking_url']);
		$this->assertSame('https://www.ups.com/track?tracknum=1Z', ShipStationPlugin::tracking('UPS', '1Z')['tracking_url']);
		$this->assertSame('https://www.fedex.com/fedextrack/?trknbr=7', ShipStationPlugin::tracking('FedEx', '7')['tracking_url']);
		$this->assertStringContainsString('dhl.com', ShipStationPlugin::tracking('DHL Express', '7')['tracking_url']);
		$this->assertSame('', ShipStationPlugin::tracking('Royal Mail', 'RM1')['tracking_url']);
		$this->assertSame(array('tracking_carrier' => '', 'tracking_number' => '', 'tracking_url' => ''), ShipStationPlugin::tracking('UPS', ''), 'no number, no carrier');
		$this->assertSame(120, mb_strlen(ShipStationPlugin::tracking('UPS', str_repeat('9', 200))['tracking_number']));
	}

	public function testMoneyIsWrittenWithTwoDecimals(): void{
		$this->assertSame('19.99', ShipStationPlugin::money(1999));
		$this->assertSame('0.05', ShipStationPlugin::money(5));
		$this->assertSame('-5.50', ShipStationPlugin::money(-550));
		$this->assertSame('0.00', ShipStationPlugin::money(0));
	}
}
