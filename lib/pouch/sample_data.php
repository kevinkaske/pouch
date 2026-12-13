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
		array('sample-desk', 'Sample Gift Card', 'SAMPLE-GIFT', 2500, null, 0, 'A gift card, emailed to whoever it\'s for with a code to spend in the store. This is sample data.', false),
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
				//The one without stock is a gift card
				'is_gift_card' => isset($p[7]) && $p[7] === false ? 1 : 0,
				'status' => 'active',
				'is_sample' => 1,
				'created_at' => $now,
				'updated_at' => $now,
			));
			$added++;
		}
		if(self::loadApron($db, $category_ids['sample-bags'], $now)){
			$added++;
		}
		return $added;
	}

	//A product with options, to show variants: two colors in two sizes
	private static function loadApron($db, $category_id, $now){
		$db->where('slug', 'sample-linen-apron');
		if($db->has('products')){
			return false;
		}
		$options = array(
			array('name' => 'Color', 'values' => array('Natural', 'Slate')),
			array('name' => 'Size', 'values' => array('S/M', 'L/XL')),
		);
		$id = $db->insert('products', array(
			'category_id' => $category_id,
			'name' => 'Sample Linen Apron',
			'slug' => 'sample-linen-apron',
			'description' => 'A linen apron in two colors and two sizes, to show product options. One combination is sold out. This is sample data.',
			'options_json' => json_encode($options),
			'price_cents' => 3200,
			'inventory' => 0,
			'track_inventory' => 1,
			'status' => 'active',
			'is_sample' => 1,
			'created_at' => $now,
			'updated_at' => $now,
		));
		PouchVariants::sync($db, $id, $options, array(), array('price_cents' => 3200, 'inventory' => 0));
		$stock = array('Natural S/M' => 8, 'Natural L/XL' => 5, 'Slate S/M' => 2, 'Slate L/XL' => 0);
		foreach(PouchVariants::forProduct($db, $id) as $variant){
			$large = $variant['option2'] === 'L/XL';
			$db->where('id', $variant['id']);
			$db->update('product_variants', array(
				'price_cents' => $large ? 3600 : 3200,
				'inventory' => $stock[$variant['option1'].' '.$variant['option2']],
				'sku' => 'SAMPLE-APRON-'.strtoupper(substr($variant['option1'], 0, 3)).'-'.($large ? 'LXL' : 'SM'),
			));
		}
		PouchVariants::syncProduct($db, $id);
		return true;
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
	//history stays intact. With $files, image files are deleted too. Returns the
	//number of products deleted.
	public static function delete($db, ?PoochImages\Images $files = null){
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
			if($files !== null){
				PouchImages::deleteFilesFor($db, array($product['id']), $files);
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
