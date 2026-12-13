<?php
use PHPUnit\Framework\TestCase;

final class WebhooksTest extends TestCase{
	public function testSignaturesVerify(): void{
		$body = '{"type":"order.paid"}';
		$header = PouchWebhooks::sign($body, 'whsec_test', 1700000000);
		$this->assertMatchesRegularExpression('/^t=1700000000,v1=[a-f0-9]{64}$/', $header);
		$this->assertTrue(PouchWebhooks::verify($body, $header, 'whsec_test', 300, 1700000100));
		$this->assertFalse(PouchWebhooks::verify($body.' ', $header, 'whsec_test', 300, 1700000100), 'a changed body fails');
		$this->assertFalse(PouchWebhooks::verify($body, $header, 'whsec_other', 300, 1700000100), 'another secret fails');
		$this->assertFalse(PouchWebhooks::verify($body, $header, 'whsec_test', 300, 1700000400), 'an old signature fails');
		$this->assertFalse(PouchWebhooks::verify($body, 'garbage', 'whsec_test'));
	}

	public function testEndpointAddressesAreChecked(): void{
		$this->assertNull(PouchWebhooks::urlError('https://hooks.example.com/pouch', false));
		$this->assertNotNull(PouchWebhooks::urlError('http://hooks.example.com/pouch', false), 'http needs allow_local');
		$this->assertNull(PouchWebhooks::urlError('http://localhost:9000/hook', true));
		foreach(array('https://localhost/x', 'https://127.0.0.1/x', 'https://10.0.0.5/x', 'https://192.168.1.2/x', 'https://169.254.169.254/latest', 'https://[::1]/x') as $url){
			$this->assertNotNull(PouchWebhooks::urlError($url, false), $url);
		}
		$this->assertNotNull(PouchWebhooks::urlError('https://user:pass@example.com/x', false));
		$this->assertNotNull(PouchWebhooks::urlError('ftp://example.com/x', true));
		$this->assertNotNull(PouchWebhooks::urlError('not a url', false));
		$this->assertTrue(PouchWebhooks::isPublicIp('93.184.216.34'));
		$this->assertFalse(PouchWebhooks::isPublicIp('172.16.0.1'));
		foreach(array('100.64.1.1', '100.127.255.254', '198.18.0.1', '192.0.0.8', '::ffff:127.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::', '2002:a00:1::', '::1', 'fd00::1') as $ip){
			$this->assertFalse(PouchWebhooks::isPublicIp($ip), $ip);
		}
		foreach(array('100.128.0.1', '64:ff9b::5db8:d822', '2002:5db8:d822::', '2606:4700::1111') as $ip){
			$this->assertTrue(PouchWebhooks::isPublicIp($ip), $ip);
		}
	}

	public function testValidateKeepsKnownEventsInOrder(): void{
		list($clean, $errors) = PouchWebhooks::validate(array('url' => ' https://example.com/h ', 'events' => array('inventory.low', 'nope', 'order.created')), false);
		$this->assertSame(array(), $errors);
		$this->assertSame('https://example.com/h', $clean['url']);
		$this->assertSame(array('order.created', 'inventory.low'), $clean['events']);

		list(, $errors) = PouchWebhooks::validate(array('url' => '', 'events' => 'order.paid'), false);
		$this->assertSame(array('url', 'events'), array_keys($errors));
	}

	public function testApiInputHelpers(): void{
		$this->assertSame(array('a' => 1), PouchApi::body('{"a":1}', 'application/json; charset=utf-8', array()));
		$this->assertNull(PouchApi::body('[1,2]', 'application/json', array()), 'a list is not an object');
		$this->assertSame(array(), PouchApi::body('{}', 'application/json', array()));
		$this->assertNull(PouchApi::body('{bad', 'application/json', array()));
		$this->assertSame(array('x' => 'y'), PouchApi::body('', 'application/x-www-form-urlencoded', array('x' => 'y')));
		$this->assertSame(array(1, 25), PouchApi::paging(array()));
		$this->assertSame(array(3, 100), PouchApi::paging(array('page' => '3', 'per_page' => '500')));
		$this->assertSame(array(1, 1), PouchApi::paging(array('page' => '-2', 'per_page' => '0')));
		$this->assertFalse(PouchApi::since('yesterday-ish nonsense'));
		$this->assertNull(PouchApi::since(''));
		$this->assertSame(4, PouchApi::meta(1, 25, 76)['total_pages']);
	}

	public function testProductInputMapsApiFieldsToTheForm(): void{
		list($input, $errors) = PouchApi::productInput(array('name' => 'Mug', 'price_cents' => 1250, 'compare_at_cents' => null, 'track_inventory' => false, 'handle' => 'mug'), null);
		$this->assertSame(array(), $errors);
		$this->assertSame('12.50', $input['price']);
		$this->assertSame('', $input['compare_at']);
		$this->assertSame('', $input['track_inventory']);
		$this->assertSame('mug', $input['slug']);
		$this->assertSame('draft', $input['status'], 'new products start as drafts');

		$existing = array('name' => 'Old', 'slug' => 'old', 'description' => 'D', 'price_cents' => 905, 'compare_at_cents' => 1000, 'sku' => 'S1',
			'track_inventory' => 1, 'inventory' => 4, 'status' => 'active', 'category_id' => 7);
		list($input) = PouchApi::productInput(array('status' => 'archived'), $existing);
		$this->assertSame('9.05', $input['price']);
		$this->assertSame('10.00', $input['compare_at']);
		$this->assertSame('archived', $input['status']);
		$this->assertSame('7', $input['category_id']);

		list(, $errors) = PouchApi::productInput(array('price_cents' => '12.50', 'inventory' => -1, 'track_inventory' => 'yes', 'name' => 5, 'colour' => 'red'), null);
		$this->assertSame(array('colour', 'name', 'price_cents', 'inventory', 'track_inventory'), array_keys($errors));
		$this->assertSame(array('price_cents' => 'Enter a price.'), PouchApi::productErrors(array('price' => 'Enter a price.')));
	}
}
