<?php
use Phinx\Migration\AbstractMigration;

//Digital products: files a buyer downloads after paying, with no shipping
final class AddDigitalProducts extends AbstractMigration{
	public function change(): void{
		$this->table('products')
			->addColumn('is_digital', 'boolean', ['default' => false, 'after' => 'track_inventory'])
			->update();

		//Files for a digital product, kept outside the public folder under a random name
		$this->table('product_files')
			->addColumn('product_id', 'integer', ['signed' => false])
			//The name buyers download it as
			->addColumn('name', 'string', ['limit' => 255])
			->addColumn('stored_name', 'char', ['limit' => 64])
			->addColumn('size_bytes', 'biginteger', ['signed' => false])
			->addColumn('created_at', 'datetime')
			->addIndex(['product_id'])
			->addIndex(['stored_name'], ['unique' => true])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'CASCADE'])
			->create();

		$this->table('order_items')
			->addColumn('is_digital', 'boolean', ['default' => false, 'after' => 'variant_name'])
			->update();

		//False when every item is a download: nothing to ship
		$this->table('orders')
			->addColumn('requires_shipping', 'boolean', ['default' => true, 'after' => 'weight_grams'])
			->update();

		//How many times each file was downloaded for an order
		$this->table('order_downloads')
			->addColumn('order_id', 'integer', ['signed' => false])
			->addColumn('product_file_id', 'integer', ['signed' => false])
			->addColumn('download_count', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('last_downloaded_at', 'datetime', ['null' => true])
			->addIndex(['order_id', 'product_file_id'], ['unique' => true])
			->addForeignKey('order_id', 'orders', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('product_file_id', 'product_files', 'id', ['delete' => 'CASCADE'])
			->create();
	}
}
