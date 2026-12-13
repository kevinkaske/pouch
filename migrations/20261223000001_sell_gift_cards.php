<?php
use Phinx\Migration\AbstractMigration;

//Gift cards sold in the store: a gift card product, and each card bought on an
//order waiting to be issued and emailed to its recipient
final class SellGiftCards extends AbstractMigration{
	public function change(): void{
		$this->table('products')
			->addColumn('is_gift_card', 'boolean', ['default' => false, 'after' => 'is_digital'])
			->update();
		$this->table('order_items')
			->addColumn('is_gift_card', 'boolean', ['default' => false, 'after' => 'is_digital'])
			->update();

		$this->table('gift_card_purchases')
			->addColumn('order_id', 'integer', ['signed' => false])
			->addColumn('order_item_id', 'integer', ['signed' => false])
			//How many cards, each worth amount_cents
			->addColumn('quantity', 'integer', ['signed' => false])
			->addColumn('amount_cents', 'integer', ['signed' => false])
			->addColumn('recipient_email', 'string', ['limit' => 190])
			->addColumn('recipient_name', 'string', ['limit' => 120, 'null' => true])
			->addColumn('sender_name', 'string', ['limit' => 120, 'null' => true])
			->addColumn('message', 'text', ['null' => true])
			//Null: as soon as the order is paid
			->addColumn('send_on', 'date', ['null' => true])
			//pending, sent or cancelled
			->addColumn('status', 'string', ['limit' => 12, 'default' => 'pending'])
			->addColumn('sent_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['order_id'])
			->addIndex(['status', 'send_on'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'CASCADE'])
			->create();

		$this->table('gift_cards')
			->addColumn('purchase_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'order_id'])
			->addIndex(['purchase_id'])
			->update();
	}
}
