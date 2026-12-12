<?php
use Phinx\Migration\AbstractMigration;

//Optional shopper accounts: signed in by one-time email links, with a saved
//address and their order history
final class CreateCustomers extends AbstractMigration{
	public function change(): void{
		$this->table('customers')
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('customer_name', 'string', ['limit' => 190, 'null' => true])
			->addColumn('phone', 'string', ['limit' => 40, 'null' => true])
			->addColumn('address_line1', 'string', ['limit' => 190, 'null' => true])
			->addColumn('address_line2', 'string', ['limit' => 190, 'null' => true])
			->addColumn('city', 'string', ['limit' => 120, 'null' => true])
			->addColumn('region', 'string', ['limit' => 120, 'null' => true])
			->addColumn('postal_code', 'string', ['limit' => 20, 'null' => true])
			->addColumn('country', 'string', ['limit' => 2, 'null' => true])
			->addColumn('last_sign_in_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['email'], ['unique' => true])
			->create();

		$this->table('customer_sign_in_links')
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('token_hash', 'char', ['limit' => 64])
			->addColumn('expires_at', 'datetime')
			->addColumn('created_at', 'datetime')
			->addIndex(['token_hash'], ['unique' => true])
			->addIndex(['email', 'created_at'])
			->create();

		$this->table('orders')
			->addColumn('customer_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'id'])
			->addForeignKey('customer_id', 'customers', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->addIndex(['email'])
			->update();
	}
}
