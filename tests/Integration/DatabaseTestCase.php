<?php
use PHPUnit\Framework\TestCase;

//Runs against a real MySQL database named by POUCH_TEST_DB (for example
//pouch_test). The database is migrated once and emptied before each test.
//Never point it at a database with data you want to keep.
//  POUCH_TEST_DB=pouch_test composer test
abstract class DatabaseTestCase extends TestCase{
	protected static $migrated = false;
	protected $db;

	protected function setUp(): void{
		$name = getenv('POUCH_TEST_DB');
		if(!$name){
			$this->markTestSkipped('Set POUCH_TEST_DB to a MySQL database name (for example pouch_test) to run integration tests.');
		}
		if(!self::$migrated){
			$cmd = 'DB_DATABASE='.escapeshellarg($name).' '.escapeshellarg(ROOT.'/vendor/bin/phinx').' migrate -c '.escapeshellarg(ROOT.'/phinx.php').' 2>&1';
			exec($cmd, $output, $status);
			if($status !== 0){
				$this->fail("Migrating $name failed:\n".implode("\n", $output));
			}
			self::$migrated = true;
		}
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		$this->db = new PoochDb(getenv('DB_HOST') ?: 'localhost', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', $name);
		$this->db->rawQuery('SET FOREIGN_KEY_CHECKS = 0');
		foreach(array('admin_recovery_codes', 'release_downloads', 'product_releases', 'gift_card_purchases', 'reviews', 'order_downloads', 'product_files', 'cart_reminder_opt_outs', 'abandoned_checkouts', 'return_request_items', 'return_requests', 'gift_card_transactions', 'gift_cards', 'refund_items', 'refunds', 'plugin_rate_limits', 'plugin_records', 'plugin_events', 'plugins', 'webhook_deliveries', 'webhooks', 'api_keys', 'customer_sign_in_links', 'customers', 'shipping_rates', 'shipping_zones', 'tax_rates', 'inventory_movements', 'discounts', 'email_messages', 'password_resets', 'order_events', 'product_variants', 'order_items', 'orders', 'product_images', 'products', 'tax_classes', 'categories', 'settings', 'admin_users', 'login_attempts') as $table){
			$this->db->rawQuery('TRUNCATE TABLE '.$table);
		}
		$this->db->rawQuery('SET FOREIGN_KEY_CHECKS = 1');
		PouchSettings::forget();
		//Like a new store: ship everywhere at 5.00
		$this->zone('Everywhere', '*', array(array('Standard', 500, null)));
	}

	protected function taxRate(string $country, ?string $region, string $name, int $bps): void{
		$now = date('Y-m-d H:i:s');
		$this->db->insert('tax_rates', array('country' => $country, 'region' => $region, 'name' => $name, 'rate_bps' => $bps, 'created_at' => $now, 'updated_at' => $now));
	}

	//A shipping zone with rates given as array(name, price_cents, free_over_cents). Returns rate ids.
	protected function zone(string $name, string $places, array $rates): array{
		$now = date('Y-m-d H:i:s');
		$zone_id = $this->db->insert('shipping_zones', array('name' => $name, 'places' => $places, 'position' => 0, 'created_at' => $now, 'updated_at' => $now));
		$ids = array();
		foreach($rates as $n => list($rate_name, $price, $free_over)){
			$ids[] = (int)$this->db->insert('shipping_rates', array('zone_id' => $zone_id, 'name' => $rate_name, 'price_cents' => $price, 'free_over_cents' => $free_over, 'position' => $n, 'created_at' => $now, 'updated_at' => $now));
		}
		return $ids;
	}

	protected function product(array $overrides = array()): int{
		static $n = 0;
		$n++;
		return $this->db->insert('products', array_merge(array(
			'name' => 'Product '.$n, 'slug' => 'product-'.$n, 'price_cents' => 1000, 'inventory' => 10,
			'track_inventory' => 1, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
		), $overrides));
	}

	protected function inventory(int $id): int{
		$this->db->where('id', $id);
		return (int)$this->db->getValue('products', 'inventory');
	}

	protected function customer(): array{
		list($clean) = PouchOrders::validateCustomer(array(
			'email' => 'shopper@example.com', 'customer_name' => 'Sam Shopper', 'address_line1' => '1 Main St',
			'city' => 'Springfield', 'region' => 'IL', 'postal_code' => '12345', 'country' => 'US',
		));
		return $clean;
	}
}
