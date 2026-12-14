<?php
use Phinx\Migration\AbstractMigration;

//For stores that ran the first version of AddOrderConfirmationSent, which also
//marked online checkouts still waiting for payment as confirmed: they weren't,
//and are confirmed when they're paid
final class UnconfirmWaitingCheckouts extends AbstractMigration{
	public function up(): void{
		$this->execute("UPDATE orders SET confirmation_sent_at = NULL WHERE status = 'pending' AND payment_method <> 'manual' AND paid_at IS NULL");
	}

	public function down(): void{
	}
}
