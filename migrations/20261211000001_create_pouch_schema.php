<?php
use Phinx\Migration\AbstractMigration;

//Pouch's first schema: admin users, catalog, orders and store settings.
//Money is stored as whole minor units (cents) in integer columns, never floats.
final class CreatePouchSchema extends AbstractMigration{
	public function change(): void{
		$this->table('admin_users')
			->addColumn('name', 'string', ['limit' => 120])
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('password_hash', 'string', ['limit' => 255])
			->addColumn('last_login_at', 'datetime', ['null' => true])
			->addTimestamps()
			->addIndex(['email'], ['unique' => true])
			->create();

		$this->table('login_attempts')
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('ip_address', 'string', ['limit' => 45])
			->addColumn('attempted_at', 'datetime')
			->addIndex(['email', 'ip_address', 'attempted_at'])
			->create();

		$this->table('categories')
			->addColumn('name', 'string', ['limit' => 120])
			->addColumn('slug', 'string', ['limit' => 140])
			->addColumn('description', 'text', ['null' => true])
			->addColumn('position', 'integer', ['default' => 0])
			->addColumn('is_sample', 'boolean', ['default' => false])
			->addTimestamps()
			->addIndex(['slug'], ['unique' => true])
			->create();

		$this->table('products')
			->addColumn('category_id', 'integer', ['null' => true, 'signed' => false])
			->addColumn('name', 'string', ['limit' => 190])
			->addColumn('slug', 'string', ['limit' => 210])
			->addColumn('description', 'text', ['null' => true])
			->addColumn('price_cents', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('compare_at_cents', 'integer', ['signed' => false, 'null' => true])
			->addColumn('sku', 'string', ['limit' => 64, 'null' => true])
			->addColumn('track_inventory', 'boolean', ['default' => true])
			->addColumn('inventory', 'integer', ['default' => 0])
			->addColumn('status', 'string', ['limit' => 16, 'default' => 'draft'])
			->addColumn('image_path', 'string', ['limit' => 255, 'null' => true])
			->addColumn('is_sample', 'boolean', ['default' => false])
			->addTimestamps()
			->addIndex(['slug'], ['unique' => true])
			->addIndex(['sku'], ['unique' => true])
			->addIndex(['status'])
			->addForeignKey('category_id', 'categories', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->create();

		$this->table('orders')
			->addColumn('number', 'string', ['limit' => 20])
			->addColumn('access_token', 'string', ['limit' => 64])
			->addColumn('status', 'string', ['limit' => 16, 'default' => 'pending'])
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('customer_name', 'string', ['limit' => 190])
			->addColumn('phone', 'string', ['limit' => 40, 'null' => true])
			->addColumn('address_line1', 'string', ['limit' => 190])
			->addColumn('address_line2', 'string', ['limit' => 190, 'null' => true])
			->addColumn('city', 'string', ['limit' => 120])
			->addColumn('region', 'string', ['limit' => 120, 'null' => true])
			->addColumn('postal_code', 'string', ['limit' => 20])
			->addColumn('country', 'string', ['limit' => 2])
			->addColumn('notes', 'text', ['null' => true])
			->addColumn('currency', 'string', ['limit' => 3])
			->addColumn('subtotal_cents', 'integer', ['signed' => false])
			->addColumn('shipping_cents', 'integer', ['signed' => false])
			->addColumn('tax_cents', 'integer', ['signed' => false])
			->addColumn('total_cents', 'integer', ['signed' => false])
			->addColumn('payment_method', 'string', ['limit' => 40])
			->addTimestamps()
			->addIndex(['number'], ['unique' => true])
			->addIndex(['access_token'], ['unique' => true])
			->addIndex(['status'])
			->create();

		$this->table('order_items')
			->addColumn('order_id', 'integer', ['signed' => false])
			->addColumn('product_id', 'integer', ['null' => true, 'signed' => false])
			->addColumn('name', 'string', ['limit' => 190])
			->addColumn('sku', 'string', ['limit' => 64, 'null' => true])
			->addColumn('unit_price_cents', 'integer', ['signed' => false])
			->addColumn('quantity', 'integer', ['signed' => false])
			->addColumn('line_total_cents', 'integer', ['signed' => false])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->create();

		$this->table('settings')
			->addColumn('name', 'string', ['limit' => 64])
			->addColumn('value', 'text', ['null' => true])
			->addIndex(['name'], ['unique' => true])
			->create();
	}
}
