<?php
//Sample catalog for trying Pouch out. Every row is marked is_sample = 1 and the
//admin dashboard offers to delete it all. Names say "Sample" so they are never
//mistaken for a real store's products.
final class PouchSampleData{
	const CATEGORIES = array(
		array('name' => 'Sample: Bags', 'slug' => 'sample-bags', 'description' => 'Sample category for trying Pouch out.'),
		array('name' => 'Sample: Desk', 'slug' => 'sample-desk', 'description' => 'Sample category for trying Pouch out.'),
	);

	const PRODUCTS = array(
		array('sample-bags', 'Sample Canvas Tote', 'SAMPLE-TOTE', 2800, null, 24, 'A sturdy everyday tote. This is sample data: edit it, or delete all sample data from the dashboard.'),
		array('sample-bags', 'Sample Zip Pouch', 'SAMPLE-ZIP', 1600, 2000, 40, 'A small zip pouch for cables and pens. This is sample data.'),
		array('sample-bags', 'Sample Market Bag', 'SAMPLE-MARKET', 3400, null, 0, 'A roomy market bag, shown here as sold out. This is sample data.'),
		array('sample-desk', 'Sample Notebook', 'SAMPLE-NOTE', 1200, null, 60, 'A dot-grid notebook. This is sample data.'),
		array('sample-desk', 'Sample Desk Tray', 'SAMPLE-TRAY', 2200, null, 15, 'A simple tray to keep a desk tidy. This is sample data.'),
		array('sample-desk', 'Sample Gift Card', 'SAMPLE-GIFT', 2500, null, 0, 'A gift card that does not track inventory. This is sample data.', false),
	);

	public static function load($db){
		$now = date('Y-m-d H:i:s');
		$category_ids = array();
		foreach(self::CATEGORIES as $position => $category){
			$db->where('slug', $category['slug']);
			$existing = $db->getOne('categories');
			$category_ids[$category['slug']] = $existing ? $existing['id'] : $db->insert('categories', array_merge($category, array(
				'position' => $position, 'is_sample' => 1, 'created_at' => $now, 'updated_at' => $now,
			)));
		}
		$added = 0;
		foreach(self::PRODUCTS as $p){
			$db->where('sku', $p[2]);
			if($db->has('products')){
				continue;
			}
			$db->insert('products', array(
				'category_id' => $category_ids[$p[0]],
				'name' => $p[1],
				'slug' => PouchText::slug($p[1]),
				'sku' => $p[2],
				'price_cents' => $p[3],
				'compare_at_cents' => $p[4],
				'inventory' => $p[5],
				'description' => $p[6],
				'track_inventory' => isset($p[7]) && $p[7] === false ? 0 : 1,
				'status' => 'active',
				'is_sample' => 1,
				'created_at' => $now,
				'updated_at' => $now,
			));
			$added++;
		}
		return $added;
	}

	public static function exists($db){
		$db->where('is_sample', 1);
		if($db->has('products')){
			return true;
		}
		$db->where('is_sample', 1);
		return $db->has('categories');
	}

	//Sample products that appear on orders are archived instead of deleted, so order
	//history stays intact. Returns the number of products deleted.
	public static function delete($db, $upload_dir = null){
		$db->where('is_sample', 1);
		$products = $db->get('products', null, array('id'));
		$deleted = 0;
		foreach($products as $product){
			$db->where('product_id', $product['id']);
			if($db->has('order_items')){
				$db->where('id', $product['id']);
				$db->update('products', array('status' => 'archived', 'category_id' => null));
				continue;
			}
			if($upload_dir !== null){
				PouchImages::deleteFilesFor($db, array($product['id']), $upload_dir);
			}
			$db->where('id', $product['id']);
			$db->delete('products');
			$deleted++;
		}
		$db->where('is_sample', 1);
		$db->update('products', array('category_id' => null));
		$db->where('is_sample', 1);
		$db->delete('categories');
		return $deleted;
	}
}
?>
