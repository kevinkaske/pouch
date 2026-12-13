<?php
use Phinx\Migration\AbstractMigration;

//Before this fix, finishing a refund wrote its order's refunded total onto every
//order. Each order's total is counted again from its own refunds.
final class RecountRefundedTotals extends AbstractMigration{
	public function up(): void{
		$this->execute("UPDATE orders o SET o.refunded_cents = (SELECT COALESCE(SUM(r.amount_cents), 0) FROM refunds r
			WHERE r.order_id = o.id AND r.status IN ('pending', 'succeeded'))");
	}

	public function down(): void{
		//Nothing to undo: the counts are right either way
	}
}
