<?php
use Phinx\Migration\AbstractMigration;

//Storefront search ranks products with MySQL full-text search on their name
//and description; filters and sorts use the price and date indexes
final class AddCatalogSearch extends AbstractMigration{
	public function change(): void{
		$this->table('products')
			->addIndex(['name', 'description'], ['type' => 'fulltext', 'name' => 'products_search'])
			->addIndex(['status', 'price_cents'])
			->addIndex(['status', 'created_at'])
			->update();
	}
}
