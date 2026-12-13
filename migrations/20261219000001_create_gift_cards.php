<?php
use Phinx\Migration\AbstractMigration;

//Gift cards, which are also how Pouch gives store credit: a merchant issues one,
//or a refund goes to one. Shoppers spend a card's balance at checkout.
final class CreateGiftCards extends AbstractMigration{
	public function change(): void{
		$this->table('gift_cards')
			//Codes are secrets: only their SHA-256 and last four characters are kept
			->addColumn('code_hash', 'char', ['limit' => 64])
			->addColumn('last4', 'char', ['limit' => 4])
			->addColumn('initial_cents', 'integer', ['signed' => false])
			->addColumn('balance_cents', 'integer', ['signed' => false])
			->addColumn('currency', 'string', ['limit' => 3])
			//Who it was sent to, if anyone
			->addColumn('email', 'string', ['limit' => 190, 'null' => true])
			->addColumn('note', 'string', ['limit' => 255, 'null' => true])
			//admin (issued by hand) or refund (store credit)
			->addColumn('source', 'string', ['limit' => 12, 'default' => 'admin'])
			->addColumn('order_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('disabled_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['code_hash'], ['unique' => true])
			->addIndex(['email'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'SET_NULL'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->create();

		//Every change to a card's balance: issued, redeemed (an order), restored (an
		//unpaid order cancelled), refund (store credit added) or adjusted (by an admin)
		$this->table('gift_card_transactions')
			->addColumn('gift_card_id', 'integer', ['signed' => false])
			->addColumn('amount_cents', 'integer')
			->addColumn('kind', 'string', ['limit' => 12])
			->addColumn('order_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('note', 'string', ['limit' => 255, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['gift_card_id'])
			->addForeignKey('gift_card_id', 'gift_cards', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'SET_NULL'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->create();

		//What a gift card paid of the order; the rest is paid as usual
		$this->table('orders')
			->addColumn('gift_card_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'total_cents'])
			->addColumn('gift_card_cents', 'integer', ['signed' => false, 'default' => 0, 'after' => 'gift_card_id'])
			->addForeignKey('gift_card_id', 'gift_cards', 'id', ['delete' => 'SET_NULL'])
			->update();

		//A refund to store credit names the card it went to
		$this->table('refunds')
			->addColumn('gift_card_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'provider_reference'])
			->addForeignKey('gift_card_id', 'gift_cards', 'id', ['delete' => 'SET_NULL'])
			->update();
	}
}
