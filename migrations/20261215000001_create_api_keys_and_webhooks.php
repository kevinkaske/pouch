<?php
use Phinx\Migration\AbstractMigration;

//The public API (keys made by owners) and outgoing webhooks, with a delivery log
//that the send_webhooks job retries from.
final class CreateApiKeysAndWebhooks extends AbstractMigration{
	public function change(): void{
		$this->table('api_keys')
			->addColumn('name', 'string', ['limit' => 80])
			//The start of the key, shown in the admin so keys can be told apart
			->addColumn('token_prefix', 'string', ['limit' => 16])
			//SHA-256 of the whole key; the key itself is never stored
			->addColumn('token_hash', 'char', ['limit' => 64])
			->addColumn('access', 'string', ['limit' => 8, 'default' => 'read'])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('last_used_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['token_hash'], ['unique' => true])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->create();

		$this->table('webhooks')
			->addColumn('url', 'string', ['limit' => 500])
			->addColumn('secret', 'string', ['limit' => 80])
			//Comma-separated event names, such as "order.paid,order.fulfilled"
			->addColumn('events', 'string', ['limit' => 255])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->create();

		$this->table('webhook_deliveries')
			->addColumn('webhook_id', 'integer', ['signed' => false])
			->addColumn('event', 'string', ['limit' => 40])
			->addColumn('event_id', 'string', ['limit' => 40])
			->addColumn('payload', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_MEDIUM])
			//pending (waiting or to be retried), delivered or failed (out of attempts)
			->addColumn('status', 'string', ['limit' => 12, 'default' => 'pending'])
			->addColumn('attempts', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('response_code', 'integer', ['null' => true])
			->addColumn('last_error', 'string', ['limit' => 255, 'null' => true])
			->addColumn('next_attempt_at', 'datetime', ['null' => true])
			->addColumn('delivered_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['status', 'next_attempt_at'])
			->addIndex(['webhook_id', 'id'])
			->addForeignKey('webhook_id', 'webhooks', 'id', ['delete' => 'CASCADE'])
			->create();
	}
}
