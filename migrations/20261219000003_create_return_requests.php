<?php
use Phinx\Migration\AbstractMigration;

//Returns customers ask for from their order page. The store approves or
//declines each one, then refunds it with the usual refund form.
final class CreateReturnRequests extends AbstractMigration{
	public function change(): void{
		$this->table('return_requests')
			->addColumn('order_id', 'integer', ['signed' => false])
			//requested, approved, declined or refunded
			->addColumn('status', 'string', ['limit' => 10, 'default' => 'requested'])
			//What the customer would like back: original (their payment) or store_credit
			->addColumn('refund_to', 'string', ['limit' => 12, 'default' => 'original'])
			->addColumn('reason', 'string', ['limit' => 500])
			//The store's message to the customer when approving or declining
			->addColumn('response', 'string', ['limit' => 500, 'null' => true])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('refund_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('decided_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['status'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->addForeignKey('refund_id', 'refunds', 'id', ['delete' => 'SET_NULL'])
			->create();

		$this->table('return_request_items')
			->addColumn('return_request_id', 'integer', ['signed' => false])
			->addColumn('order_item_id', 'integer', ['signed' => false])
			->addColumn('quantity', 'integer', ['signed' => false])
			->addForeignKey('return_request_id', 'return_requests', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('order_item_id', 'order_items', 'id', ['delete' => 'CASCADE'])
			->create();
	}
}
