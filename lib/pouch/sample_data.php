<?php
//Sample catalog for trying Pouch out. Every row is marked is_sample = 1 and the
//admin dashboard offers to delete it all. Names say "Sample" so they are never
//mistaken for a real store's products.
final class PouchSampleData{
	const CATEGORIES = array(
		array('name' => 'Sample: Bags', 'slug' => 'sample-bags', 'description' => 'Sample category for trying Pouch out.'),
		array('name' => 'Sample: Desk', 'slug' => 'sample-desk', 'description' => 'Sample category for trying Pouch out.'),
		array('name' => 'Sample: Kitchen', 'slug' => 'sample-kitchen', 'description' => 'Sample category for trying Pouch out.'),
	);

	//The images in sample/images/ (drawn by sample/make-images.mjs)
	const IMAGES = 'sample/images';

	//Each product: category, name, price (cents), compare-at price, weight (grams),
	//description and images (files in IMAGES, the first is the main one). A
	//product without options has a sku and inventory. One with options has
	//options (name => choices) and variants: sku (a prefix, with each choice's
	//first three letters added), prices and compare (choice => cents, for choices
	//that change them), stock (variant label => count, others get default_stock)
	//and image_by (the option whose choices each have their own image, in order).
	const PRODUCTS = array(
		array('category' => 'sample-bags', 'name' => 'Sample Canvas Tote', 'price' => 2800, 'weight' => 350,
			'description' => 'A sturdy everyday tote in heavy cotton canvas, in three colors. This is sample data: edit it, or delete all sample data from the dashboard.',
			'images' => array('tote-natural', 'tote-black', 'tote-olive'),
			'options' => array('Color' => array('Natural', 'Black', 'Olive')),
			'variants' => array('sku' => 'SAMPLE-TOTE', 'stock' => array('Natural' => 12, 'Black' => 8, 'Olive' => 4), 'image_by' => 'Color')),
		array('category' => 'sample-bags', 'name' => 'Sample Zip Pouch', 'price' => 1600, 'compare' => 2000, 'weight' => 90,
			'description' => 'A small zip pouch for cables and pens, in two colors and two sizes. The small one is on sale. This is sample data.',
			'images' => array('zip-pouch-mustard', 'zip-pouch-navy'),
			'options' => array('Color' => array('Mustard', 'Navy'), 'Size' => array('Small', 'Large')),
			'variants' => array('sku' => 'SAMPLE-ZIP', 'prices' => array('Large' => 2000), 'compare' => array('Small' => 2000), 'default_stock' => 10, 'stock' => array('Navy / Large' => 3), 'image_by' => 'Color')),
		array('category' => 'sample-bags', 'name' => 'Sample Market Bag', 'sku' => 'SAMPLE-MARKET', 'price' => 3400, 'inventory' => 0, 'weight' => 200,
			'description' => 'A roomy string market bag, shown here as sold out. This is sample data.',
			'images' => array('market-bag')),
		array('category' => 'sample-bags', 'name' => 'Sample Top-Handle Bag', 'price' => 4800, 'compare' => 5600, 'weight' => 600,
			'description' => 'A structured bag with a flap and a brass clasp, in two colors. On sale. This is sample data.',
			'images' => array('crossbody-tan', 'crossbody-black'),
			'options' => array('Color' => array('Tan', 'Black')),
			'variants' => array('sku' => 'SAMPLE-BAG', 'compare' => array('Tan' => 5600, 'Black' => 5600), 'stock' => array('Tan' => 5, 'Black' => 3), 'image_by' => 'Color')),
		array('category' => 'sample-desk', 'name' => 'Sample Notebook', 'price' => 1200, 'weight' => 250,
			'description' => 'A cloth-bound notebook with a ribbon marker, with dot grid, lined or blank pages, in two sizes. One combination is sold out. This is sample data.',
			'images' => array('notebook', 'notebook-open'),
			'options' => array('Pages' => array('Dot grid', 'Lined', 'Blank'), 'Size' => array('A5', 'A6')),
			'variants' => array('sku' => 'SAMPLE-NOTE', 'prices' => array('A6' => 900), 'default_stock' => 20, 'stock' => array('Blank / A6' => 0))),
		array('category' => 'sample-desk', 'name' => 'Sample Desk Tray', 'price' => 2200, 'weight' => 700,
			'description' => 'A simple wooden tray to keep a desk tidy, in oak or walnut. This is sample data.',
			'images' => array('desk-tray-oak', 'desk-tray-walnut'),
			'options' => array('Wood' => array('Oak', 'Walnut')),
			'variants' => array('sku' => 'SAMPLE-TRAY', 'prices' => array('Walnut' => 2600), 'stock' => array('Oak' => 9, 'Walnut' => 4), 'image_by' => 'Wood')),
		array('category' => 'sample-desk', 'name' => 'Sample Pen Set', 'sku' => 'SAMPLE-PENS', 'price' => 1400, 'inventory' => 30, 'weight' => 60,
			'description' => 'Three smooth gel pens in black, blue and red. This is sample data.',
			'images' => array('pens')),
		array('category' => 'sample-desk', 'name' => 'Sample Gift Card', 'price' => 2500, 'gift_card' => true,
			'description' => 'A gift card, emailed to whoever it\'s for with a code to spend in the store. This is sample data.',
			'images' => array('gift-card'),
			'options' => array('Amount' => array('$25', '$50', '$100')),
			'variants' => array('sku' => 'SAMPLE-GIFT', 'prices' => array('$50' => 5000, '$100' => 10000))),
		array('category' => 'sample-kitchen', 'name' => 'Sample Linen Apron', 'price' => 3200, 'weight' => 300,
			'description' => 'A linen apron in two colors and two sizes, to show product options. One combination is sold out. This is sample data.',
			'images' => array('apron-natural', 'apron-slate'),
			'options' => array('Color' => array('Natural', 'Slate'), 'Size' => array('S/M', 'L/XL')),
			'variants' => array('sku' => 'SAMPLE-APRON', 'prices' => array('L/XL' => 3600), 'stock' => array('Natural / S/M' => 8, 'Natural / L/XL' => 5, 'Slate / S/M' => 2, 'Slate / L/XL' => 0), 'image_by' => 'Color')),
		array('category' => 'sample-kitchen', 'name' => 'Sample Enamel Mug', 'price' => 1800, 'weight' => 280,
			'description' => 'A camp-style enamel mug with a dark rim, in three colors. This is sample data.',
			'images' => array('mug-white', 'mug-sage', 'mug-rust'),
			'options' => array('Color' => array('White', 'Sage', 'Rust')),
			'variants' => array('sku' => 'SAMPLE-MUG', 'stock' => array('White' => 15, 'Sage' => 10, 'Rust' => 6), 'image_by' => 'Color')),
	);

	//Adds the sample catalog, skipping products already there (by handle).
	//With $files, the products get their images too. Returns how many products were added.
	public static function load($db, ?PoochImages\Images $files = null){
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
			$slug = PouchText::slug($p['name']);
			$db->where('slug', $slug);
			if($db->has('products')){
				continue;
			}
			$gift = !empty($p['gift_card']);
			$options = array();
			foreach($p['options'] ?? array() as $name => $values){
				$options[] = array('name' => $name, 'values' => $values);
			}
			$id = $db->insert('products', array(
				'category_id' => $category_ids[$p['category']],
				'name' => $p['name'],
				'slug' => $slug,
				'sku' => $p['sku'] ?? null,
				'price_cents' => $p['price'],
				'compare_at_cents' => $p['compare'] ?? null,
				'inventory' => $p['inventory'] ?? 0,
				'weight_grams' => $p['weight'] ?? null,
				'description' => $p['description'],
				'options_json' => count($options) > 0 ? json_encode($options) : null,
				//Gift cards have no stock to track
				'track_inventory' => $gift ? 0 : 1,
				'is_gift_card' => $gift ? 1 : 0,
				'status' => 'active',
				'is_sample' => 1,
				'created_at' => $now,
				'updated_at' => $now,
			));
			$images = $files !== null ? self::images($db, $files, $id, $p) : array();
			if(count($options) > 0){
				self::variants($db, $id, $p, $options, $images);
			}
			$added++;
		}
		return $added;
	}

	//Saves a product's images. Returns file name => image id.
	private static function images($db, PoochImages\Images $files, $product_id, array $p){
		$paths = array();
		foreach($p['images'] as $name){
			$file = ROOT.'/'.self::IMAGES.'/'.$name.'.jpg';
			if(is_file($file)){
				$paths[$name] = $files->saveFile($file, PouchImages::FOLDER);
			}
		}
		PouchImages::attach($db, $product_id, array_values($paths));
		$ids = array();
		foreach(PouchImages::forProduct($db, $product_id) as $image){
			$name = array_search($image['path'], $paths, true);
			if($name !== false){
				$ids[$name] = (int)$image['id'];
				$db->where('id', $image['id']);
				$db->update('product_images', array('alt_text' => $p['name'].(count($paths) > 1 && isset($p['variants']['image_by']) ? ' in '.self::choiceFor($p, $name) : '')));
			}
		}
		return $ids;
	}

	//The choice an image shows, such as "Olive" for tote-olive
	private static function choiceFor(array $p, $image){
		$values = $p['options'][$p['variants']['image_by']];
		$at = array_search($image, $p['images'], true);
		return $values[$at] ?? '';
	}

	private static function variants($db, $product_id, array $p, array $options, array $images){
		$v = $p['variants'];
		PouchVariants::sync($db, $product_id, $options, array(), array('price_cents' => $p['price'], 'inventory' => 0));
		$names = array_keys($p['options']);
		foreach(PouchVariants::forProduct($db, $product_id) as $variant){
			$choices = array_values(array_filter(array($variant['option1'], $variant['option2'], $variant['option3']), 'is_string'));
			$price = $p['price'];
			$compare = null;
			foreach($choices as $choice){
				$price = $v['prices'][$choice] ?? $price;
				$compare = $v['compare'][$choice] ?? $compare;
			}
			$label = implode(' / ', $choices);
			$image = null;
			if(isset($v['image_by'])){
				$at = array_search($choices[array_search($v['image_by'], $names, true)], $p['options'][$v['image_by']], true);
				$image = $images[$p['images'][$at] ?? ''] ?? null;
			}
			$db->where('id', $variant['id']);
			$db->update('product_variants', array(
				'price_cents' => $price,
				'compare_at_cents' => $compare !== null && $compare > $price ? $compare : null,
				'inventory' => !empty($p['gift_card']) ? 0 : ($v['stock'][$label] ?? $v['default_stock'] ?? 0),
				'sku' => $v['sku'].'-'.implode('-', array_map(function($choice){
					return strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $choice), 0, 3));
				}, $choices)),
				'image_id' => $image,
			));
		}
		PouchVariants::syncProduct($db, $product_id);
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
