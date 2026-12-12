<?php
use Phinx\Migration\AbstractMigration;

//Fulfillment details on orders (tracking, when each status was reached) and an
//order timeline of status changes and internal notes.
final class AddOrderFulfillment extends AbstractMigration{
	public function up(): void{
		$this->table('orders')
			->addColumn('paid_at', 'datetime', ['null' => true, 'after' => 'payment_method'])
			->addColumn('fulfilled_at', 'datetime', ['null' => true, 'after' => 'paid_at'])
			->addColumn('cancelled_at', 'datetime', ['null' => true, 'after' => 'fulfilled_at'])
			->addColumn('tracking_carrier', 'string', ['limit' => 60, 'null' => true, 'after' => 'cancelled_at'])
			->addColumn('tracking_number', 'string', ['limit' => 120, 'null' => true, 'after' => 'tracking_carrier'])
			->addColumn('tracking_url', 'string', ['limit' => 500, 'null' => true, 'after' => 'tracking_number'])
			->update();

		$this->table('order_events')
			->addColumn('order_id', 'integer', ['signed' => false])
			->addColumn('admin_user_id', 'integer', ['null' => true, 'signed' => false])
			->addColumn('kind', 'string', ['limit' => 20])
			->addColumn('message', 'text')
			->addColumn('created_at', 'datetime')
			->addIndex(['order_id', 'created_at'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->create();

		//Existing orders start their timeline with when they were placed
		$this->execute("INSERT INTO order_events (order_id, kind, message, created_at) SELECT id, 'placed', 'Order placed by the customer.', created_at FROM orders");
	}

	public function down(): void{
		$this->table('order_events')->drop()->save();
		$this->table('orders')
			->removeColumn('paid_at')->removeColumn('fulfilled_at')->removeColumn('cancelled_at')
			->removeColumn('tracking_carrier')->removeColumn('tracking_number')->removeColumn('tracking_url')
			->update();
	}
}
