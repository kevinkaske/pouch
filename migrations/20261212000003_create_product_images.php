<?php
use Phinx\Migration\AbstractMigration;

//Several images per product. products.image_path stays as the cover image (the
//first one), kept in step by Pouch, so listings don't need to look up images.
final class CreateProductImages extends AbstractMigration{
	public function up(): void{
		$this->table('product_images')
			->addColumn('product_id', 'integer', ['signed' => false])
			->addColumn('path', 'string', ['limit' => 255])
			->addColumn('alt_text', 'string', ['limit' => 255, 'null' => true])
			->addColumn('position', 'integer', ['default' => 0])
			->addColumn('created_at', 'datetime')
			->addIndex(['product_id', 'position'])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->create();

		$this->execute("INSERT INTO product_images (product_id, path, position, created_at) SELECT id, image_path, 0, NOW() FROM products WHERE image_path IS NOT NULL");
	}

	public function down(): void{
		$this->table('product_images')->drop()->save();
	}
}
