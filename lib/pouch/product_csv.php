<?php
//Products as CSV, for export and import. One row per product, or one row per
//variant for products with options; product details (name, description and so
//on) are on the first row of each product. Products are matched by Handle (the
//URL handle). The file describes each product completely: variants it doesn't
//list are removed. Images aren't part of the file.
final class PouchProductCsv{
	const HEADER = array('Handle', 'Name', 'Description', 'Status', 'Category', 'Option1 Name', 'Option1 Value', 'Option2 Name',
		'Option2 Value', 'Option3 Name', 'Option3 Value', 'SKU', 'Price', 'Compare-at price', 'Track inventory', 'Stock', 'Weight (g)');

	const MAX_ERRORS = 50;

	//Every product, ready for PouchCsv::build()
	public static function rows($db){
		$db->join('categories c', 'c.id = p.category_id', 'LEFT');
		$db->orderBy('p.id', 'asc');
		$products = $db->get('products p', null, array('p.*', 'c.name AS category_name'));
		$variants = array();
		$db->orderBy('position', 'asc');
		foreach($db->get('product_variants') as $variant){
			$variants[(int)$variant['product_id']][] = $variant;
		}
		$money = function($cents){ return PouchMoney::toDecimalString($cents); };
		$grams = function($weight){ return $weight === null ? '' : (string)(int)$weight; };
		$rows = array();
		foreach($products as $p){
			$details = array($p['slug'], $p['name'], (string)$p['description'], $p['status'], (string)$p['category_name']);
			$track = $p['track_inventory'] ? 'yes' : 'no';
			$options = PouchVariants::options($p);
			if(count($options) === 0 || !isset($variants[(int)$p['id']])){
				$rows[] = array_merge($details, array('', '', '', '', '', ''), array((string)$p['sku'], $money($p['price_cents']), $money($p['compare_at_cents']), $track, (string)$p['inventory'], $grams($p['weight_grams'])));
				continue;
			}
			foreach($variants[(int)$p['id']] as $n => $v){
				$option_cells = array();
				for($i = 0; $i < 3; $i++){
					$option_cells[] = $n === 0 ? ($options[$i]['name'] ?? '') : '';
					$option_cells[] = (string)$v['option'.($i + 1)];
				}
				$rows[] = array_merge(
					$n === 0 ? $details : array($p['slug'], '', '', '', ''),
					$option_cells,
					array((string)$v['sku'], $money($v['price_cents']), $money($v['compare_at_cents']), $n === 0 ? $track : '', (string)$v['inventory'], $grams($v['weight_grams'] ?? $p['weight_grams']))
				);
			}
		}
		return $rows;
	}

	//Imports parsed rows (from PouchCsv::read()). Everything is saved, or nothing
	//when any row has a problem. Returns array($summary, $errors): $summary has
	//created, updated and variants counts; $errors are "Row 4: ..." messages.
	public static function import($db, array $header, array $rows, ?array $admin){
		$columns = array();
		foreach($header as $index => $name){
			$key = PouchCsv::key($name);
			if(in_array($key, array_map(array('PouchCsv', 'key'), self::HEADER), true)){
				$columns[$index] = $key;
			}
		}
		if(!in_array('name', $columns, true) && !in_array('handle', $columns, true)){
			return array(null, array('The file needs a Name or Handle column. Export your products to see the format.'));
		}

		//Rows grouped into products by handle, in file order
		$groups = array();
		$errors = array();
		foreach($rows as $i => $cells){
			$line = $i + 2;
			$data = array();
			foreach($columns as $index => $key){
				$data[$key] = $cells[$index] ?? '';
			}
			if(implode('', $data) === ''){
				continue;
			}
			$handle = strtolower($data['handle'] ?? '');
			if($handle === ''){
				$handle = PouchText::slug($data['name'] ?? '');
			}
			if($handle === ''){
				$errors[] = 'Row '.$line.': add a Handle or a Name.';
				continue;
			}
			$groups[$handle][] = array('line' => $line, 'data' => $data);
		}
		if(count($groups) === 0 && count($errors) === 0){
			return array(null, array('The file has no products in it.'));
		}

		$summary = array('created' => 0, 'updated' => 0, 'variants' => 0);
		$context = array('skus' => array(), 'categories' => array(), 'admin' => $admin);
		$db->startTransaction();
		try{
			foreach($groups as $handle => $group){
				if(count($errors) >= self::MAX_ERRORS){
					break;
				}
				self::importProduct($db, (string)$handle, $group, $summary, $errors, $context);
			}
			if(count($errors) > 0){
				$db->rollback();
				return array(null, array_slice($errors, 0, self::MAX_ERRORS));
			}
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		return array($summary, array());
	}

	private static function importProduct($db, $handle, array $group, array &$summary, array &$errors, array &$context){
		$first = $group[0]['data'];
		$line = $group[0]['line'];
		$error = function($line, $message) use (&$errors){
			$errors[] = 'Row '.$line.': '.$message;
		};
		$db->where('slug', $handle);
		$existing = $db->getOne('products') ?: null;
		//A column left out of the file keeps the product's current value
		$value = function($key, $current) use ($first){
			return array_key_exists($key, $first) ? $first[$key] : $current;
		};

		//Options: names from the first row, values from every row
		$options = array();
		$existing_options = $existing ? PouchVariants::options($existing) : array();
		$has_option_columns = array_key_exists('option1name', $first) || array_key_exists('option1value', $first);
		if($has_option_columns){
			for($i = 1; $i <= 3; $i++){
				$name = $first['option'.$i.'name'] ?? '';
				$values = array();
				foreach($group as $row){
					$v = $row['data']['option'.$i.'value'] ?? '';
					if($name === '' && $v !== ''){
						$error($row['line'], 'Option'.$i.' Value is filled in, but the product\'s first row has no Option'.$i.' Name.');
						return;
					}
					if($name !== '' && $v === ''){
						$error($row['line'], 'Add a value for '.$name.'.');
						return;
					}
					if(strpos($v, ',') !== false){
						$error($row['line'], 'Option values can\'t contain commas: "'.$v.'".');
						return;
					}
					if($name !== '' && !in_array($v, $values, true)){
						$values[] = $v;
					}
				}
				if($name !== ''){
					$options[] = array('name' => $name, 'values' => $values);
				}
			}
		}elseif(count($existing_options) > 0){
			$error($line, $existing['name'].' has options, so the file needs the Option columns.');
			return;
		}
		if(count($options) === 0 && count($group) > 1){
			$error($group[1]['line'], 'Rows '.implode(', ', array_column($group, 'line')).' have the same handle ('.$handle.'). Give each its own handle, or add Option columns to make them variants.');
			return;
		}
		if(count($options) > 0){
			list($options, $option_errors) = PouchVariants::validateOptions(array(
				'option_name' => array_column($options, 'name'),
				'option_values' => array_map(function($o){ return implode(',', $o['values']); }, $options),
			));
			foreach($option_errors as $message){
				$error($line, $message);
			}
			if(count($option_errors) > 0){
				return;
			}
		}
		$has_options = count($options) > 0;

		$category_id = self::category($db, $value('category', $existing ? self::categoryName($db, $existing['category_id']) : ''), $context);

		$track = strtolower($value('trackinventory', $existing ? ($existing['track_inventory'] ? 'yes' : 'no') : 'yes'));
		if(!in_array($track, array('yes', 'no', 'true', 'false', '1', '0', 'y', 'n', ''), true)){
			$error($line, 'Track inventory should be yes or no.');
			return;
		}
		$input = array(
			'name' => $value('name', $existing ? $existing['name'] : ''),
			'slug' => $handle,
			'description' => $value('description', $existing ? (string)$existing['description'] : ''),
			'status' => strtolower(($first['status'] ?? '') !== '' ? $first['status'] : ($existing ? $existing['status'] : 'draft')),
			'category_id' => $category_id === null ? '' : (string)$category_id,
			'track_inventory' => in_array($track, array('yes', 'true', '1', 'y'), true) ? '1' : '',
		);
		if(!$has_options){
			$input['price'] = $value('price', $existing ? PouchMoney::toDecimalString($existing['price_cents']) : '');
			$input['compare_at'] = $value('compareatprice', $existing ? PouchMoney::toDecimalString($existing['compare_at_cents']) : '');
			$input['sku'] = $value('sku', $existing ? (string)$existing['sku'] : '');
			$input['inventory'] = $value('stock', $existing ? (string)$existing['inventory'] : '0');
			if($input['inventory'] === ''){
				$input['inventory'] = '0';
			}
			//Files without the column keep the product's weight
			if(array_key_exists('weightg', $first)){
				$input['weight'] = $first['weightg'];
			}
		}
		list($product, $product_errors) = PouchCatalog::validateProduct($db, $input, $existing ? $existing['id'] : null, $has_options, 'g');
		if(isset($product_errors['sku']) && strpos($product_errors['sku'], 'already uses') !== false){
			$product_errors['sku'] = 'Another product or variant already uses the SKU '.$input['sku'].'.';
		}
		if(isset($product_errors['slug'])){
			$product_errors['slug'] = 'The handle "'.$handle.'" should use lowercase letters, numbers and dashes.';
		}
		if(!$has_options && $product['sku'] !== null && !isset($product_errors['sku'])){
			if(isset($context['skus'][strtolower($product['sku'])])){
				$product_errors['sku'] = 'The SKU '.$product['sku'].' is used more than once in the file.';
			}
			$context['skus'][strtolower($product['sku'])] = true;
		}
		foreach($product_errors as $message){
			$error($line, $message);
		}
		if(count($product_errors) > 0){
			return;
		}

		//Save the product
		$now = date('Y-m-d H:i:s');
		$product['options_json'] = $has_options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null;
		$product['updated_at'] = $now;
		if($existing){
			$product_id = (int)$existing['id'];
			$db->where('id', $product_id);
			$db->update('products', $product);
			$summary['updated']++;
		}else{
			$product['created_at'] = $now;
			if($has_options){
				//Filled in from the variants below
				$product += array('price_cents' => 0, 'inventory' => 0);
			}
			$product_id = (int)$db->insert('products', $product);
			$summary['created']++;
		}
		if(!$has_options){
			//It had options before: its variants go
			if($existing && count($existing_options) > 0){
				PouchVariants::sync($db, $product_id, array(), array(), array('price_cents' => $product['price_cents']));
			}
			PouchInventory::record($db, $product_id, null, (int)$product['inventory'] - ($existing ? (int)$existing['inventory'] : 0), $existing ? 'imported' : 'created', null, $context['admin']);
			return;
		}

		//Variants: make the set match the options, then fill each in from its row
		$before = array();
		foreach(PouchVariants::forProduct($db, $product_id) as $variant){
			$before[(int)$variant['id']] = $variant;
		}
		PouchVariants::sync($db, $product_id, $options, array(), array('price_cents' => 0, 'inventory' => 0));
		$variants = PouchVariants::forProduct($db, $product_id);
		$posted = array();
		$lines = array();
		foreach($group as $row){
			$values = array();
			for($i = 1; $i <= count($options); $i++){
				$values[] = $row['data']['option'.$i.'value'];
			}
			$variant = PouchVariants::find($db, $product_id, $values);
			if(isset($posted[$variant['id']])){
				$error($row['line'], implode(' / ', $values).' is listed more than once for '.$handle.'.');
				return;
			}
			$current = $before[(int)$variant['id']] ?? null;
			$cell = function($key, $saved) use ($row){
				return array_key_exists($key, $row['data']) ? $row['data'][$key] : $saved;
			};
			$posted[$variant['id']] = array(
				'price' => $cell('price', $current ? PouchMoney::toDecimalString($current['price_cents']) : ''),
				'compare_at' => $cell('compareatprice', $current ? PouchMoney::toDecimalString($current['compare_at_cents']) : ''),
				'sku' => $cell('sku', $current ? (string)$current['sku'] : ''),
				'inventory' => $cell('stock', $current ? (string)$current['inventory'] : '0'),
				'image_id' => $current && $current['image_id'] ? (string)$current['image_id'] : '',
				'weight' => $cell('weightg', $current && $current['weight_grams'] !== null ? (string)$current['weight_grams'] : ''),
			);
			//Exports list the product's weight for variants without their own; keep those inheriting it
			if(($current === null || $current['weight_grams'] === null) && $existing && $existing['weight_grams'] !== null && trim($posted[$variant['id']]['weight']) === (string)(int)$existing['weight_grams']){
				$posted[$variant['id']]['weight'] = '';
			}
			$lines[(int)$variant['id']] = $row['line'];
		}
		list($edits, $variant_errors) = PouchVariants::validateVariants($db, $variants, array('variants' => $posted), $product_id, 'g');
		foreach($edits as $id => $edit){
			if($edit['sku'] !== null && !isset($variant_errors['variant_'.$id.'_sku'])){
				if(isset($context['skus'][strtolower($edit['sku'])])){
					$variant_errors['variant_'.$id.'_sku'] = 'The SKU '.$edit['sku'].' is used more than once in the file.';
				}
				$context['skus'][strtolower($edit['sku'])] = true;
			}
		}
		foreach($variant_errors as $key => $message){
			preg_match('/^variant_(\d+)_/', $key, $m);
			$error($lines[(int)$m[1]] ?? $line, $message);
		}
		if(count($variant_errors) > 0){
			return;
		}
		PouchVariants::sync($db, $product_id, $options, $edits, array('price_cents' => 0, 'inventory' => 0));
		foreach(PouchVariants::forProduct($db, $product_id) as $variant){
			$was = isset($before[(int)$variant['id']]) ? (int)$before[(int)$variant['id']]['inventory'] : 0;
			PouchInventory::record($db, $product_id, $variant, (int)$variant['inventory'] - $was, $existing ? 'imported' : 'created', null, $context['admin']);
		}
		$summary['variants'] += count($variants);
	}

	//The id of the category with this name (any case), made if it doesn't exist
	private static function category($db, $name, array &$context){
		$name = PouchText::input($name);
		if($name === ''){
			return null;
		}
		$key = mb_strtolower($name);
		if(isset($context['categories'][$key])){
			return $context['categories'][$key];
		}
		foreach(PouchCatalog::categories($db) as $category){
			if(mb_strtolower($category['name']) === $key){
				return $context['categories'][$key] = (int)$category['id'];
			}
		}
		$base = PouchText::slug($name);
		$base = $base === '' ? 'category' : substr($base, 0, 130);
		$slug = $base;
		for($n = 2; ; $n++){
			$db->where('slug', $slug);
			if(!$db->has('categories')){
				break;
			}
			$slug = $base.'-'.$n;
		}
		$now = date('Y-m-d H:i:s');
		return $context['categories'][$key] = (int)$db->insert('categories', array(
			'name' => mb_substr($name, 0, 120), 'slug' => $slug, 'description' => '', 'position' => 0, 'created_at' => $now, 'updated_at' => $now,
		));
	}

	private static function categoryName($db, $id){
		if($id === null){
			return '';
		}
		$db->where('id', (int)$id);
		return (string)$db->getValue('categories', 'name');
	}
}
?>
