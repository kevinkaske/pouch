<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class CustomersTest extends DatabaseTestCase{
	private function placeOrder(string $email): array{
		$product = $this->product();
		$items = array($product => 1);
		$customer = array_merge($this->customer(), array('email' => $email));
		return PouchOrders::place($this->db, new PouchCart($items), $customer, PouchSettings::DEFAULTS);
	}

	public function testASignInLinkWorksOnceAndMakesTheAccount(): void{
		$guest_order = $this->placeOrder('Pat@Example.com');
		$this->placeOrder('someone-else@example.com');

		$token = PouchCustomers::createLink($this->db, ' PAT@example.com ');
		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
		$this->db->where('email', 'pat@example.com');
		$this->assertSame(hash('sha256', $token), $this->db->getValue('customer_sign_in_links', 'token_hash'), 'only the hash is stored');
		$this->assertSame('pat@example.com', PouchCustomers::linkEmail($this->db, $token));
		$this->assertSame(0, (int)$this->db->getValue('customers', 'COUNT(*)'), 'no account until the link is used');

		$customer = PouchCustomers::useLink($this->db, $token);
		$this->assertSame('pat@example.com', $customer['email']);
		$this->assertNull(PouchCustomers::useLink($this->db, $token), 'a link works once');
		$this->assertNull(PouchCustomers::linkEmail($this->db, $token));

		$orders = PouchCustomers::orders($this->db, $customer);
		$this->assertSame(array((int)$guest_order['id']), array_map('intval', array_column($orders, 'id')), 'past orders with the same email join the account');

		//Signing in again finds the same account, and new orders join it directly
		$again = PouchCustomers::useLink($this->db, PouchCustomers::createLink($this->db, 'pat@example.com'));
		$this->assertSame($customer['id'], $again['id']);
		$this->placeOrder('pat@EXAMPLE.com');
		$this->assertCount(2, PouchCustomers::orders($this->db, $customer));
	}

	public function testLinksExpireAndAreLimited(): void{
		$token = PouchCustomers::createLink($this->db, 'sam@example.com');
		$this->db->rawQuery('UPDATE customer_sign_in_links SET expires_at = ?', array(gmdate('Y-m-d H:i:s', time() - 1)));
		$this->assertNull(PouchCustomers::useLink($this->db, $token));
		$this->assertNull(PouchCustomers::useLink($this->db, 'not-a-token'));
		$this->assertNull(PouchCustomers::useLink($this->db, str_repeat('a', 64)));

		$this->assertNotNull(PouchCustomers::createLink($this->db, 'sam@example.com'));
		$this->assertNotNull(PouchCustomers::createLink($this->db, 'sam@example.com'));
		$this->assertNull(PouchCustomers::createLink($this->db, 'Sam@example.com'), 'three links an hour per email');
		$this->assertNotNull(PouchCustomers::createLink($this->db, 'other@example.com'));
	}

	public function testUsingOneLinkCancelsTheOthers(): void{
		$first = PouchCustomers::createLink($this->db, 'sam@example.com');
		$second = PouchCustomers::createLink($this->db, 'sam@example.com');
		$this->assertNotNull(PouchCustomers::useLink($this->db, $second));
		$this->assertNull(PouchCustomers::useLink($this->db, $first));
	}

	public function testAddressSaveAndAccountDeletion(): void{
		$customer = PouchCustomers::findOrCreate($this->db, 'sam@example.com');
		$this->assertFalse(PouchCustomers::hasAddress($customer));
		list($clean, $errors) = PouchOrders::validateCustomer(array(
			'email' => 'sam@example.com', 'customer_name' => 'Sam Shopper', 'address_line1' => '1 Main St',
			'city' => 'Toronto', 'region' => 'Ontario', 'postal_code' => 'M5V 1A1', 'country' => 'CA',
		));
		$this->assertSame(array(), $errors);
		PouchCustomers::saveAddress($this->db, $customer, $clean);
		$customer = PouchCustomers::find($this->db, $customer['id']);
		$this->assertTrue(PouchCustomers::hasAddress($customer));
		$address = PouchCustomers::address($customer);
		$this->assertSame('ON', $address['region']);
		$this->assertSame('', $address['phone']);

		$order = $this->placeOrder('sam@example.com');
		PouchCustomers::delete($this->db, $customer);
		$this->assertNull(PouchCustomers::find($this->db, $customer['id']));
		$this->db->where('id', $order['id']);
		$kept = $this->db->getOne('orders');
		$this->assertNotNull($kept, 'the store keeps the order');
		$this->assertNull($kept['customer_id']);
	}

	public function testAdminListCountsOrders(): void{
		$customer = PouchCustomers::findOrCreate($this->db, 'sam@example.com');
		$this->placeOrder('sam@example.com');
		$paid = $this->placeOrder('sam@example.com');
		$this->db->where('id', $paid['id']);
		PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'paid');
		PouchCustomers::findOrCreate($this->db, 'new@example.com');
		list($rows, $pages) = PouchCustomers::forAdmin($this->db);
		$this->assertSame(1, $pages);
		$by_email = array_column($rows, null, 'email');
		$this->assertSame(2, (int)$by_email['sam@example.com']['order_count']);
		$this->assertSame(1500, (int)$by_email['sam@example.com']['spent_cents'], 'paid orders only: 10.00 + 5.00 shipping');
		$this->assertSame(0, (int)$by_email['new@example.com']['order_count']);
		list($rows) = PouchCustomers::forAdmin($this->db, 'new@');
		$this->assertSame(array('new@example.com'), array_column($rows, 'email'));
		$this->assertNotNull($customer);
	}

	public function testOneAddressCantAskForLinksToEndlessEmails(): void{
		for($i = 0; $i < PouchCustomers::LINKS_PER_ADDRESS_PER_HOUR; $i++){
			$this->assertNotNull(PouchCustomers::createLink($this->db, 'person'.$i.'@example.com', '10.0.0.9'));
		}
		$this->assertNull(PouchCustomers::createLink($this->db, 'another@example.com', '10.0.0.9'));
		$this->assertNotNull(PouchCustomers::createLink($this->db, 'another@example.com', '10.0.0.10'), 'other visitors are fine');
	}
}
