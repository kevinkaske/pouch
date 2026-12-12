<?php
use Phinx\Migration\AbstractMigration;

//Staff roles. Admins who exist already keep full access as owners.
final class AddAdminRoles extends AbstractMigration{
	public function change(): void{
		$this->table('admin_users')
			->addColumn('role', 'string', ['limit' => 16, 'default' => 'owner', 'after' => 'email'])
			->update();
	}
}
