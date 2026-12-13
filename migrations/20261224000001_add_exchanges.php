<?php
use Phinx\Migration\AbstractMigration;

//Exchanges: a return request can swap items for another variant (or the same
//one, as a replacement), sent on a free, linked replacement order
final class AddExchanges extends AbstractMigration{
	public function change(): void{
		$this->table('return_request_items')
			//The variant wanted instead; null for a product without options
			->addColumn('exchange_variant_id', 'integer', ['signed' => false, 'null' => true])
			->update();
		$this->table('return_requests')
			->addColumn('exchange_order_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'refund_id'])
			//What to refund when the items arrive, for a cheaper replacement
			->addColumn('exchange_refund_cents', 'integer', ['signed' => false, 'default' => 0, 'after' => 'exchange_order_id'])
			->update();
		$this->table('orders')
			//The return request this order replaces items for
			->addColumn('exchange_return_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'gift_card_cents'])
			->addIndex(['exchange_return_id'])
			->update();
	}
}
