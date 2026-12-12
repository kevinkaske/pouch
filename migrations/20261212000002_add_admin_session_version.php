<?php
use Phinx\Migration\AbstractMigration;

//Changing a password bumps session_version, which signs the admin out
//everywhere except the browser they changed it in.
final class AddAdminSessionVersion extends AbstractMigration{
	public function change(): void{
		$this->table('admin_users')
			->addColumn('session_version', 'integer', ['default' => 1, 'signed' => false, 'after' => 'password_hash'])
			->update();
	}
}
