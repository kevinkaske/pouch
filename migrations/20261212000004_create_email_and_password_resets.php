<?php
use Phinx\Migration\AbstractMigration;

//Outgoing email (kept so failed sends can be retried) and admin password resets
final class CreateEmailAndPasswordResets extends AbstractMigration{
	public function change(): void{
		$this->table('email_messages')
			->addColumn('to_email', 'string', ['limit' => 190])
			->addColumn('subject', 'string', ['limit' => 255])
			->addColumn('body_text', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_MEDIUM])
			->addColumn('body_html', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_MEDIUM, 'null' => true])
			->addColumn('status', 'string', ['limit' => 10, 'default' => 'pending'])
			->addColumn('attempts', 'integer', ['default' => 0])
			->addColumn('last_error', 'text', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('sent_at', 'datetime', ['null' => true])
			->addIndex(['status', 'attempts'])
			->create();

		$this->table('password_resets')
			->addColumn('admin_user_id', 'integer', ['signed' => false])
			->addColumn('token_hash', 'string', ['limit' => 64])
			->addColumn('expires_at', 'datetime')
			->addColumn('created_at', 'datetime')
			->addIndex(['token_hash'], ['unique' => true])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->create();
	}
}
