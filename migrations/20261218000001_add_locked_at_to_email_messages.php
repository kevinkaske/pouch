<?php
use Phinx\Migration\AbstractMigration;

//Email is sent by kevinkaske/pooch_mail, which claims each message (status
//'sending' and locked_at) before sending, so no message is sent twice
final class AddLockedAtToEmailMessages extends AbstractMigration{
	public function change(): void{
		$this->table('email_messages')
			->addColumn('locked_at', 'datetime', ['null' => true, 'after' => 'created_at'])
			->update();
	}
}
