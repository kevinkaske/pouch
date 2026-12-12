<?php
use Phinx\Migration\AbstractMigration;

//A record of every stock change and why it happened
final class CreateInventoryMovements extends AbstractMigration{
	public function change(): void{
		$this->table('inventory_movements')
			->addColumn('product_id', 'integer', ['signed' => false])
			->addColumn('variant_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('variant_name', 'string', ['limit' => 190, 'null' => true])
			->addColumn('change', 'integer')
			->addColumn('quantity_after', 'integer')
			//order, cancelled, adjusted, created or imported
			->addColumn('reason', 'string', ['limit' => 20])
			->addColumn('order_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['product_id', 'created_at'])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->addForeignKey('variant_id', 'product_variants', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->create();
	}
}
