<?php
use Phinx\Migration\AbstractMigration;

//Orders created through the API can carry the id they have in another system
//(a point of sale or marketplace), so the same sale is never created twice
final class AddOrderExternalId extends AbstractMigration{
	public function change(): void{
		$this->table('orders')
			->addColumn('external_id', 'string', ['limit' => 100, 'null' => true, 'after' => 'number'])
			->addIndex(['external_id'], ['unique' => true])
			->update();
	}
}
