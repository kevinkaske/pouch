<?php
use Phinx\Migration\AbstractMigration;

//Tax classes (products taxed at their own rates, such as reduced-rate or
//exempt goods) and weights (for shipping rates that depend on an order's weight)
final class AddTaxClassesAndWeights extends AbstractMigration{
	public function change(): void{
		$this->table('tax_classes')
			->addColumn('name', 'string', ['limit' => 40])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['name'], ['unique' => true])
			->create();

		//No class is the standard rate
		$this->table('tax_rates')
			->addColumn('tax_class_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'id'])
			->addForeignKey('tax_class_id', 'tax_classes', 'id', ['delete' => 'CASCADE'])
			->update();

		//Weights are in grams; the store's weight unit is only for display
		$this->table('products')
			->addColumn('tax_class_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'category_id'])
			->addColumn('weight_grams', 'integer', ['signed' => false, 'null' => true, 'after' => 'inventory'])
			->addForeignKey('tax_class_id', 'tax_classes', 'id', ['delete' => 'SET_NULL'])
			->update();

		//No weight is the product's weight
		$this->table('product_variants')
			->addColumn('weight_grams', 'integer', ['signed' => false, 'null' => true, 'after' => 'inventory'])
			->update();

		//A rate applies to orders from its minimum weight up to its maximum
		$this->table('shipping_rates')
			->addColumn('min_weight_grams', 'integer', ['signed' => false, 'null' => true, 'after' => 'free_over_cents'])
			->addColumn('max_weight_grams', 'integer', ['signed' => false, 'null' => true, 'after' => 'min_weight_grams'])
			->update();

		//Each line's share of the order's discount and tax, for exact refunds.
		//Null on orders placed before Pouch kept them.
		$this->table('order_items')
			->addColumn('discount_cents', 'integer', ['signed' => false, 'null' => true])
			->addColumn('tax_cents', 'integer', ['signed' => false, 'null' => true])
			->addColumn('tax_rate_bps', 'integer', ['signed' => false, 'null' => true])
			->update();

		$this->table('orders')
			->addColumn('weight_grams', 'integer', ['signed' => false, 'null' => true, 'after' => 'shipping_rate_name'])
			->update();
	}
}
