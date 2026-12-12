<?php
use Phinx\Migration\AbstractMigration;

//Refunds and returns. A refund gives money back (through the payment provider,
//or by the merchant for manual payments) and can return items to stock.
final class CreateRefunds extends AbstractMigration{
	public function change(): void{
		$this->table('refunds')
			->addColumn('order_id', 'integer', ['signed' => false])
			->addColumn('amount_cents', 'integer', ['signed' => false, 'default' => 0])
			//manual (paid back outside Pouch) or the provider's id, such as stripe
			->addColumn('method', 'string', ['limit' => 20])
			//pending (sent to the provider), succeeded or failed
			->addColumn('status', 'string', ['limit' => 12, 'default' => 'pending'])
			->addColumn('provider_reference', 'string', ['limit' => 100, 'null' => true])
			->addColumn('reason', 'string', ['limit' => 500, 'null' => true])
			->addColumn('restocked', 'boolean', ['default' => false])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['order_id'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->create();

		$this->table('refund_items')
			->addColumn('refund_id', 'integer', ['signed' => false])
			->addColumn('order_item_id', 'integer', ['signed' => false])
			->addColumn('quantity', 'integer', ['signed' => false])
			->addIndex(['order_item_id'])
			->addForeignKey('refund_id', 'refunds', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('order_item_id', 'order_items', 'id', ['delete' => 'CASCADE'])
			->create();

		//Money refunded so far, kept with the order for lists, reports and the API
		$this->table('orders')
			->addColumn('refunded_cents', 'integer', ['signed' => false, 'default' => 0, 'after' => 'total_cents'])
			->update();
	}
}
