<?php
use Phinx\Migration\AbstractMigration;

//Online payments: which provider's checkout or payment an order belongs to
final class AddOrderPaymentReference extends AbstractMigration{
	public function change(): void{
		$this->table('orders')
			->addColumn('payment_reference', 'string', ['limit' => 255, 'null' => true, 'after' => 'payment_method'])
			->addIndex(['payment_method', 'payment_reference'])
			->update();
	}
}
