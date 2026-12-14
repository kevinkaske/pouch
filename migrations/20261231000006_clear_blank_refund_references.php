<?php
use Phinx\Migration\AbstractMigration;

//A refund saved with a blank provider reference wasn't confirmed by the
//provider: mark it as still waiting, so check_payments sends it again
final class ClearBlankRefundReferences extends AbstractMigration{
	public function up(): void{
		$this->execute("UPDATE refunds SET provider_reference = NULL WHERE provider_reference = ''");
	}

	public function down(): void{
	}
}
