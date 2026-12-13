<?php
use Phinx\Migration\AbstractMigration;

//Product reviews from customers who bought the product, approved by the store
final class AddReviews extends AbstractMigration{
	public function change(): void{
		$this->table('reviews')
			->addColumn('product_id', 'integer', ['signed' => false])
			->addColumn('order_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('customer_id', 'integer', ['signed' => false, 'null' => true])
			//Shown with the review, such as "Pat D."
			->addColumn('name', 'string', ['limit' => 60])
			->addColumn('email', 'string', ['limit' => 190])
			->addColumn('rating', 'integer', ['signed' => false, 'limit' => 255])
			->addColumn('title', 'string', ['limit' => 120, 'null' => true])
			->addColumn('body', 'text')
			//pending (waiting for the store), approved (shown) or rejected
			->addColumn('status', 'string', ['limit' => 20, 'default' => 'pending'])
			->addColumn('reply', 'text', ['null' => true])
			->addColumn('replied_at', 'datetime', ['null' => true])
			->addColumn('approved_at', 'datetime', ['null' => true])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['order_id', 'product_id'], ['unique' => true])
			->addIndex(['product_id', 'status', 'created_at'])
			->addIndex(['status', 'created_at'])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'SET_NULL'])
			->create();
		//Approved reviews, kept on the product for its page and listings
		$this->table('products')
			->addColumn('review_count', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('rating_total', 'integer', ['signed' => false, 'default' => 0])
			->update();
		//When the "how was it?" email went out
		$this->table('orders')
			->addColumn('review_requested_at', 'datetime', ['null' => true])
			->update();
	}
}
