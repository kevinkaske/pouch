<?php
use Phinx\Migration\AbstractMigration;

//When an order's confirmation was saved to send, so the check_payments job can
//send any that a stopped request missed, and none goes out twice
final class AddOrderConfirmationSent extends AbstractMigration{
	public function up(): void{
		$this->table('orders')
			->addColumn('confirmation_sent_at', 'datetime', ['null' => true])
			->update();
		//Orders before this were confirmed (or never will be): don't send them now
		$this->execute('UPDATE orders SET confirmation_sent_at = created_at');
	}

	public function down(): void{
		$this->table('orders')->removeColumn('confirmation_sent_at')->update();
	}
}
