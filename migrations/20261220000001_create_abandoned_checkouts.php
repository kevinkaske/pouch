<?php
use Phinx\Migration\AbstractMigration;

//Checkouts that were started (the shopper gave an email) but not finished, so
//the store can send one reminder with a link back to the cart
final class CreateAbandonedCheckouts extends AbstractMigration{
	public function change(): void{
		$this->table('abandoned_checkouts')
			//For the reminder's links: restoring the cart and stopping reminders
			->addColumn('token', 'char', ['limit' => 64])
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('customer_id', 'integer', ['signed' => false, 'null' => true])
			//The cart as stored in the session: key => quantity, as JSON
			->addColumn('items', 'text')
			->addColumn('subtotal_cents', 'integer', ['signed' => false])
			->addColumn('currency', 'string', ['limit' => 3])
			//open, reminded, recovered (ordered after a reminder) or closed (ordered
			//without one, or nothing left to buy)
			->addColumn('status', 'string', ['limit' => 10, 'default' => 'open'])
			->addColumn('reminded_at', 'datetime', ['null' => true])
			->addColumn('order_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['token'], ['unique' => true])
			->addIndex(['email'])
			->addIndex(['status', 'updated_at'])
			->addForeignKey('customer_id', 'customers', 'id', ['delete' => 'SET_NULL'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'SET_NULL'])
			->create();

		//Shoppers who asked not to get cart reminders
		$this->table('cart_reminder_opt_outs')
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('created_at', 'datetime')
			->addIndex(['email'], ['unique' => true])
			->create();
	}
}
