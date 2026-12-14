<?php
use Phinx\Migration\AbstractMigration;

//Each admin chooses how the admin looks: light, dark, or matching their device
final class AddAdminColorMode extends AbstractMigration{
	public function change(): void{
		$this->table('admin_users')
			->addColumn('color_mode', 'string', ['limit' => 5, 'default' => 'light', 'after' => 'role'])
			->update();
	}
}
