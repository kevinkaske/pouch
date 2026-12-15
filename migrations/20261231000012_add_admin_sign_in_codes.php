<?php
use Phinx\Migration\AbstractMigration;

//Codes from an authenticator app when an admin signs in
final class AddAdminSignInCodes extends AbstractMigration{
	public function change(): void{
		$this->table('admin_users')
			//Null when the admin doesn't use codes
			->addColumn('totp_secret', 'string', ['limit' => 64, 'null' => true, 'after' => 'password_hash'])
			//The last code used, so it can't be used twice
			->addColumn('totp_last_step', 'biginteger', ['signed' => false, 'null' => true, 'after' => 'totp_secret'])
			->update();

		//Single-use codes for when the app is lost, saved hashed
		$this->table('admin_recovery_codes')
			->addColumn('admin_user_id', 'integer', ['signed' => false])
			->addColumn('code_hash', 'char', ['limit' => 64])
			->addColumn('used_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['admin_user_id', 'code_hash'], ['unique' => true])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'CASCADE'])
			->create();
	}
}
