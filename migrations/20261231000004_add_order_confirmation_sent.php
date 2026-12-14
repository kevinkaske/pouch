<?php
use Phinx\Migration\AbstractMigration;

//When an order's confirmation was saved to send, so the check_payments job can
//send any that a stopped request missed, and none goes out twice
final class AddOrderConfirmationSent extends AbstractMigration{
	public function up(): void{
		$this->table('orders')
			->addColumn('confirmation_sent_at', 'datetime', ['null' => true])
			->update();
		//Orders before this were confirmed, except online checkouts still waiting
		//for payment: those are confirmed when they're paid
		$this->execute("UPDATE orders SET confirmation_sent_at = created_at WHERE NOT (status = 'pending' AND payment_method <> 'manual' AND paid_at IS NULL)");
	}

	public function down(): void{
		$this->table('orders')->removeColumn('confirmation_sent_at')->update();
	}
}
