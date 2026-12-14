<?php
use Phinx\Migration\AbstractMigration;

//What to do once an online refund goes through, saved with it, so a refund
//finished later (by the check_payments job) closes its return and emails the
//customer just as one finished at once would
final class AddRefundFollowUp extends AbstractMigration{
	public function change(): void{
		$this->table('refunds')
			->addColumn('return_request_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('notify_customer', 'boolean', ['default' => false])
			->addColumn('resend_stopped_at', 'datetime', ['null' => true])
			->update();
	}
}
