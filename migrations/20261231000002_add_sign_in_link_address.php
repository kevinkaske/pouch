<?php
use Phinx\Migration\AbstractMigration;

//Sign-in links remember the address that asked for them, so one visitor can't
//have the store email links to any number of addresses
final class AddSignInLinkAddress extends AbstractMigration{
	public function change(): void{
		$this->table('customer_sign_in_links')
			->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
			->addIndex(['ip_address', 'created_at'])
			->update();
	}
}
