<?php
use Phinx\Migration\AbstractMigration;

//Rows that plugins keep (PouchPluginRecords), such as license keys, and the
//counts behind their rate limits (PouchPluginContext::tooMany)
final class AddPluginRecords extends AbstractMigration{
	public function change(): void{
		$this->table('plugin_records')
			->addColumn('plugin_id', 'string', ['limit' => 40, 'null' => false])
			//The plugin's own name for a set of records, such as "keys"
			->addColumn('kind', 'string', ['limit' => 32, 'null' => false])
			->addColumn('record_key', 'string', ['limit' => 191, 'null' => false])
			//The purchase it belongs to, when it belongs to one
			->addColumn('order_item_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('data', 'text', ['limit' => 65535, 'null' => false])
			->addColumn('created_at', 'datetime', ['null' => false])
			->addColumn('updated_at', 'datetime', ['null' => false])
			->addIndex(['plugin_id', 'kind', 'record_key'], ['unique' => true])
			->addIndex(['plugin_id', 'kind', 'order_item_id'])
			->create();

		$this->table('plugin_rate_limits', ['id' => false, 'primary_key' => ['plugin_id', 'bucket', 'window_start']])
			->addColumn('plugin_id', 'string', ['limit' => 40, 'null' => false])
			//A hash of the plugin's name for what's limited, such as an IP address
			->addColumn('bucket', 'char', ['limit' => 64, 'null' => false])
			->addColumn('window_start', 'integer', ['signed' => false, 'null' => false])
			->addColumn('hits', 'integer', ['signed' => false, 'default' => 0, 'null' => false])
			->addIndex(['window_start'])
			->create();
	}
}
