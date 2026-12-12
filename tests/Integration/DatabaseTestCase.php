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
		$this->db = new MysqliDb(getenv('DB_HOST') ?: 'localhost', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', $name);
		$this->db->rawQuery('SET FOREIGN_KEY_CHECKS = 0');
		foreach(array('inventory_movements', 'discounts', 'email_messages', 'password_resets', 'order_events', 'product_variants', 'order_items', 'orders', 'product_images', 'products', 'categories', 'settings', 'admin_users', 'login_attempts') as $table){
			$this->db->rawQuery('TRUNCATE TABLE '.$table);
		}
		$this->db->rawQuery('SET FOREIGN_KEY_CHECKS = 1');
		PouchSettings::forget();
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
			'city' => 'Springfield', 'postal_code' => '12345', 'country' => 'US',
		));
		return $clean;
	}
}
