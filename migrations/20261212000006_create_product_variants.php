<?php
use Phinx\Migration\AbstractMigration;

//Product options (such as Size and Color) and their variants. A product with
//options sells only its variants; each has its own price, SKU, stock and image.
//The product keeps its lowest and highest variant prices and total stock for
//listings.
final class CreateProductVariants extends AbstractMigration{
	public function change(): void{
		$this->table('products')
			->addColumn('options_json', 'text', ['null' => true, 'after' => 'description'])
			->addColumn('max_price_cents', 'integer', ['signed' => false, 'null' => true, 'after' => 'price_cents'])
			->update();

		$this->table('product_variants')
			->addColumn('product_id', 'integer', ['signed' => false])
			->addColumn('option1', 'string', ['limit' => 60, 'null' => true])
			->addColumn('option2', 'string', ['limit' => 60, 'null' => true])
			->addColumn('option3', 'string', ['limit' => 60, 'null' => true])
			->addColumn('price_cents', 'integer', ['signed' => false])
			->addColumn('compare_at_cents', 'integer', ['signed' => false, 'null' => true])
			->addColumn('sku', 'string', ['limit' => 64, 'null' => true])
			->addColumn('inventory', 'integer', ['default' => 0])
			->addColumn('image_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('position', 'integer', ['default' => 0])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['product_id', 'position'])
			->addIndex(['sku'])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->addForeignKey('image_id', 'product_images', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->create();

		$this->table('order_items')
			->addColumn('variant_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'product_id'])
			->addColumn('variant_name', 'string', ['limit' => 190, 'null' => true, 'after' => 'name'])
			->addForeignKey('variant_id', 'product_variants', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
			->update();
	}
}
