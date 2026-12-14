<?php
use Phinx\Migration\AbstractMigration;

//Plugins (docs/PLUGINS.md): which are on, their settings and their own saved
//state, and the store events queued for them
final class CreatePlugins extends AbstractMigration{
	public function change(): void{
		$this->table('plugins')
			->addColumn('slug', 'string', ['limit' => 40])
			->addColumn('enabled', 'boolean', ['default' => false])
			->addColumn('settings', 'text', ['null' => true])
			->addColumn('state', 'text', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['slug'], ['unique' => true])
			->create();

		$this->table('plugin_events')
			->addColumn('plugin', 'string', ['limit' => 40])
			->addColumn('event', 'string', ['limit' => 40])
			->addColumn('payload', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_MEDIUM])
			->addColumn('status', 'string', ['limit' => 10])
			->addColumn('attempts', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('next_attempt_at', 'datetime', ['null' => true])
			->addColumn('last_error', 'string', ['limit' => 255, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('completed_at', 'datetime', ['null' => true])
			->addIndex(['status', 'next_attempt_at'])
			->addIndex(['plugin', 'id'])
			->create();
	}
}
