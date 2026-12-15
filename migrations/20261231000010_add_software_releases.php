<?php
use Phinx\Migration\AbstractMigration;

//Software: digital products whose files are versioned releases, with updates
//for a number of months (or for good) after each purchase
final class AddSoftwareReleases extends AbstractMigration{
	public function change(): void{
		$this->table('products')
			->addColumn('is_software', 'boolean', ['default' => false, 'after' => 'is_digital'])
			//Null: updates for good
			->addColumn('update_months', 'integer', ['signed' => false, 'null' => true, 'after' => 'is_software'])
			->update();

		//What was sold, whatever the product says later
		$this->table('order_items')
			->addColumn('is_software', 'boolean', ['default' => false, 'after' => 'is_digital'])
			->addColumn('update_months', 'integer', ['signed' => false, 'null' => true, 'after' => 'is_software'])
			//Set when the store takes a buyer's access away
			->addColumn('access_revoked_at', 'datetime', ['null' => true, 'after' => 'update_months'])
			->update();

		$this->table('product_releases')
			->addColumn('product_id', 'integer', ['signed' => false])
			->addColumn('version', 'string', ['limit' => 50])
			->addColumn('notes', 'text', ['null' => true])
			//The name buyers download it as
			->addColumn('name', 'string', ['limit' => 255])
			->addColumn('stored_name', 'char', ['limit' => 64])
			->addColumn('size_bytes', 'biginteger', ['signed' => false])
			->addColumn('sha256', 'char', ['limit' => 64])
			//draft, published or withdrawn
			->addColumn('status', 'string', ['limit' => 20, 'default' => 'draft'])
			->addColumn('published_at', 'datetime', ['null' => true])
			->addColumn('withdrawn_at', 'datetime', ['null' => true])
			->addColumn('admin_user_id', 'integer', ['signed' => false, 'null' => true])
			->addColumn('created_at', 'datetime')
			->addIndex(['product_id', 'version'], ['unique' => true])
			->addIndex(['stored_name'], ['unique' => true])
			->addForeignKey('product_id', 'products', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('admin_user_id', 'admin_users', 'id', ['delete' => 'SET_NULL'])
			->create();

		$this->table('release_downloads')
			->addColumn('order_item_id', 'integer', ['signed' => false])
			->addColumn('release_id', 'integer', ['signed' => false])
			->addColumn('created_at', 'datetime')
			->addIndex(['order_item_id', 'release_id'])
			->addForeignKey('order_item_id', 'order_items', 'id', ['delete' => 'CASCADE'])
			->addForeignKey('release_id', 'product_releases', 'id', ['delete' => 'CASCADE'])
			->create();
	}
}
