<?php
use Phinx\Migration\AbstractMigration;

//Does nothing. An earlier version cleared blank provider references on refunds
//so they'd be sent again, but those refunds had already been recorded in full
//(stock returned, the order updated), so sending them again would repeat that.
//A blank reference means the provider accepted the refund without saying its
//id; Pouch now treats such an answer as no answer instead of saving it.
final class ClearBlankRefundReferences extends AbstractMigration{
	public function up(): void{
	}

	public function down(): void{
	}
}
