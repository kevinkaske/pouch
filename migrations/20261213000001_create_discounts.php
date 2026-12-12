<?php
use Phinx\Migration\AbstractMigration;

//Discount codes, and the discount each order received
final class CreateDiscounts extends AbstractMigration{
	public function change(): void{
		$this->table('discounts')
			->addColumn('code', 'string', ['limit' => 40])
			//percent (value in basis points: 1500 = 15%), fixed (value in cents) or free_shipping
			->addColumn('kind', 'string', ['limit' => 16])
			->addColumn('value', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('min_subtotal_cents', 'integer', ['signed' => false, 'null' => true])
			->addColumn('starts_at', 'datetime', ['null' => true])
			->addColumn('ends_at', 'datetime', ['null' => true])
			->addColumn('usage_limit', 'integer', ['signed' => false, 'null' => true])
			->addColumn('used_count', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('once_per_customer', 'boolean', ['default' => false])
			->addColumn('active', 'boolean', ['default' => true])
			->addTimestamps()
			->addIndex(['code'], ['unique' => true])
			->create();

		$this->table('orders')
			->addColumn('discount_code', 'string', ['limit' => 40, 'null' => true, 'after' => 'subtotal_cents'])
			->addColumn('discount_cents', 'integer', ['signed' => false, 'default' => 0, 'after' => 'discount_code'])
			->addIndex(['discount_code', 'email'])
			->update();
	}
}
