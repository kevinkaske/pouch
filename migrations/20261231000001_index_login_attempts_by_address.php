<?php
use Phinx\Migration\AbstractMigration;

//Sign-in throttling also counts failures from one address across every email
final class IndexLoginAttemptsByAddress extends AbstractMigration{
	public function change(): void{
		$this->table('login_attempts')
			->addIndex(['ip_address', 'attempted_at'])
			->update();
	}
}
