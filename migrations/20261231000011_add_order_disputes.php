<?php
use Phinx\Migration\AbstractMigration;

//A payment the customer disputed with their bank: open, won or lost
final class AddOrderDisputes extends AbstractMigration{
	public function change(): void{
		$this->table('orders')
			->addColumn('dispute_status', 'string', ['limit' => 10, 'null' => true, 'after' => 'refunded_cents'])
			->addIndex(['dispute_status'])
			->update();
	}
}
