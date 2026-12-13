<?php
//Product options and variants. A product has up to 3 options (such as Size and
//Color), each with a list of values, kept in products.options_json. Every
//combination of values is a variant with its own price, SKU, stock and image.
//Products without options are sold as they are and have no variants.
final class PouchVariants{
	const MAX_OPTIONS = 3;
	const MAX_VALUES = 20;
	const MAX_VARIANTS = 100;

	//The product's options: array of array('name' => 'Size', 'values' => array('S', 'M'))
	public static function options(array $product){
		$options = json_decode((string)($product['options_json'] ?? ''), true);
		return is_array($options) ? $options : array();
	}

	public static function hasOptions(array $product){
		return count(self::options($product)) > 0;
	}

	//"Small / Blue"
	public static function label(array $variant){
		return implode(' / ', array_values(array_filter(array($variant['option1'] ?? null, $variant['option2'] ?? null, $variant['option3'] ?? null), function($v){
			return $v !== null && $v !== '';
		})));
	}

	public static function forProduct($db, $product_id){
		$db->where('product_id', (int)$product_id);
		$db->orderBy('position', 'asc');
		$db->orderBy('id', 'asc');
		return $db->get('product_variants');
	}

	//Validates the options part of the product form: option_name[i] and
	//option_values[i] (comma-separated). Returns array($options, $errors).
	public static function validateOptions(array $input){
		$names = isset($input['option_name']) && is_array($input['option_name']) ? $input['option_name'] : array();
		$lists = isset($input['option_values']) && is_array($input['option_values']) ? $input['option_values'] : array();
		$options = array();
		$errors = array();
		$seen_names = array();
		for($i = 0; $i < self::MAX_OPTIONS; $i++){
			$name = PouchText::input(is_string($names[$i] ?? null) ? $names[$i] : '');
			$raw = PouchText::input(is_string($lists[$i] ?? null) ? $lists[$i] : '');
			if($name === '' && $raw === ''){
				continue;
			}
			$key = 'option_'.$i;
			$values = array();
			foreach(explode(',', $raw) as $value){
				$value = PouchText::input($value);
				if($value !== '' && !in_array(mb_strtolower($value), array_map('mb_strtolower', $values), true)){
					$values[] = $value;
				}
			}
			if($name === ''){
				$errors[$key] = 'Name this option, such as Size or Color.';
			}elseif(PouchText::length($name) > 40){
				$errors[$key] = 'Keep option names to 40 characters or fewer.';
			}elseif(in_array(mb_strtolower($name), $seen_names, true)){
				$errors[$key] = 'Each option needs a different name.';
			}elseif(count($values) === 0){
				$errors[$key] = 'List the choices for '.$name.', separated by commas.';
			}elseif(count($values) > self::MAX_VALUES){
				$errors[$key] = 'An option can have up to '.self::MAX_VALUES.' choices.';
			}else{
				foreach($values as $value){
					if(PouchText::length($value) > 60){
						$errors[$key] = 'Keep each choice to 60 characters or fewer.';
						break;
					}
				}
			}
			$seen_names[] = mb_strtolower($name);
			$options[] = array('name' => $name, 'values' => $values);
		}
		if(count($errors) === 0 && count($options) > 0 && count(self::combinations($options)) > self::MAX_VARIANTS){
			$errors['option_0'] = 'These options make '.count(self::combinations($options)).' variants. A product can have up to '.self::MAX_VARIANTS.'.';
		}
		return array($options, $errors);
	}

	//Every combination of option values, in order: array(array('S', 'Blue'), ...)
	public static function combinations(array $options){
		$combinations = array(array());
		foreach($options as $option){
			$next = array();
			foreach($combinations as $combination){
				foreach($option['values'] as $value){
					$next[] = array_merge($combination, array($value));
				}
			}
			$combinations = $next;
		}
		return count($options) === 0 ? array() : $combinations;
	}

	//Validates the variants table of the product form: variants[id][price],
	//[compare_at], [sku], [inventory], [weight] and [image_id]. Returns array($clean, $errors)
	//with $clean keyed by variant id. Error keys are variant_{id}_{field}.
	public static function validateVariants($db, array $variants, array $input, $product_id, $weight_unit = 'lb'){
		$posted = isset($input['variants']) && is_array($input['variants']) ? $input['variants'] : array();
		$db->where('product_id', (int)$product_id);
		$image_ids = array_map('intval', array_column($db->get('product_images', null, array('id')), 'id'));
		$clean = array();
		$errors = array();
		$skus = array();
		foreach($variants as $variant){
			$id = (int)$variant['id'];
			$row = isset($posted[$id]) && is_array($posted[$id]) ? $posted[$id] : null;
			if($row === null){
				continue;
			}
			$field = function($name) use ($row){
				return PouchText::input(is_string($row[$name] ?? null) ? $row[$name] : '');
			};
			$label = self::label($variant);
			$c = array();

			$price = PouchMoney::parse($field('price'));
			if($price === null){
				$errors['variant_'.$id.'_price'] = 'Enter a price for '.$label.', such as 24.00.';
			}
			$c['price_cents'] = (int)$price;

			$compare = $field('compare_at');
			$c['compare_at_cents'] = null;
			if($compare !== ''){
				$compare_cents = PouchMoney::parse($compare);
				if($compare_cents === null){
					$errors['variant_'.$id.'_compare_at'] = 'Enter a compare-at price for '.$label.', or leave it blank.';
				}elseif($price !== null && $compare_cents <= $price){
					$errors['variant_'.$id.'_compare_at'] = 'The compare-at price for '.$label.' should be higher than its price.';
				}else{
					$c['compare_at_cents'] = $compare_cents;
				}
			}

			$sku = $field('sku');
			$c['sku'] = $sku === '' ? null : $sku;
			if($sku !== '' && preg_match('/^[A-Za-z0-9._\-]{1,64}$/', $sku) !== 1){
				$errors['variant_'.$id.'_sku'] = 'Use up to 64 letters, numbers, dots, dashes or underscores for the SKU of '.$label.'.';
			}elseif($sku !== '' && (isset($skus[strtolower($sku)]) || PouchCatalog::skuTaken($db, $sku, $product_id))){
				$errors['variant_'.$id.'_sku'] = 'Another product or variant already uses the SKU '.$sku.'.';
			}
			if($sku !== ''){
				$skus[strtolower($sku)] = true;
			}

			$inventory = $field('inventory');
			if($inventory === ''){
				$inventory = '0';
			}
			if(preg_match('/^\d{1,7}$/', $inventory) !== 1){
				$errors['variant_'.$id.'_inventory'] = 'Enter the stock for '.$label.' as a whole number of 0 or more.';
			}
			$c['inventory'] = (int)$inventory;

			//Blank is the product's weight; only read when the form has the field
			if(array_key_exists('weight', $row)){
				$weight = PouchWeight::parse($field('weight'), $weight_unit);
				if($weight === false){
					$errors['variant_'.$id.'_weight'] = PouchWeight::error('the weight of '.$label, $weight_unit);
				}else{
					$c['weight_grams'] = $weight;
				}
			}

			$image = $field('image_id');
			$c['image_id'] = $image !== '' && in_array((int)$image, $image_ids, true) ? (int)$image : null;

			$clean[$id] = $c;
		}
		return array($clean, $errors);
	}

	//Before sync(): carries the product's variants over to its edited options,
	//so they keep their price, SKU, stock and image instead of being replaced.
	//For each option, choices that were removed and added in equal numbers are
	//renames, paired in order ("Sm, Md" to "Small, Medium"), and a change of
	//case is a rename too. An option added after the existing ones gives the
	//existing variants its first choice. Returns how many choices were renamed.
	public static function carryOver($db, $product_id, array $old, array $new){
		$renamed = 0;
		foreach($old as $i => $option){
			if(!isset($new[$i])){
				break;
			}
			$column = 'option'.($i + 1);
			$lower_new = array_map('mb_strtolower', $new[$i]['values']);
			$lower_old = array_map('mb_strtolower', $option['values']);
			$renames = array();
			foreach($option['values'] as $value){
				$at = array_search(mb_strtolower($value), $lower_new, true);
				if($at !== false && $new[$i]['values'][$at] !== $value){
					$renames[$value] = $new[$i]['values'][$at];
				}
			}
			$removed = array_values(array_filter($option['values'], function($v) use ($lower_new){ return !in_array(mb_strtolower($v), $lower_new, true); }));
			$added = array_values(array_filter($new[$i]['values'], function($v) use ($lower_old){ return !in_array(mb_strtolower($v), $lower_old, true); }));
			if(count($removed) > 0 && count($removed) === count($added)){
				$renames += array_combine($removed, $added);
			}
			foreach($renames as $from => $to){
				$db->where('product_id', (int)$product_id);
				$db->where($column, $from);
				$db->update('product_variants', array($column => $to));
				$renamed++;
			}
		}
		//Options added after the existing ones: variants become their first choice
		$count = count($old);
		if($count > 0 && count($new) > $count && count($new) <= self::MAX_OPTIONS){
			$changes = array();
			for($i = $count; $i < count($new); $i++){
				$changes['option'.($i + 1)] = $new[$i]['values'][0];
			}
			$db->where('product_id', (int)$product_id);
			$db->update('product_variants', $changes);
		}
		return $renamed;
	}

	//Saves variant edits, then makes the variants match the options: new
	//combinations are added (with $defaults for price and stock), and variants
	//whose combination is gone are deleted. Returns how many were added.
	public static function sync($db, $product_id, array $options, array $edits, array $defaults){
		$now = date('Y-m-d H:i:s');
		foreach($edits as $id => $changes){
			$db->where('id', (int)$id);
			$db->where('product_id', (int)$product_id);
			$db->update('product_variants', array_merge($changes, array('updated_at' => $now)));
		}

		$existing = array();
		foreach(self::forProduct($db, $product_id) as $variant){
			$existing[self::key(array($variant['option1'], $variant['option2'], $variant['option3']))] = $variant;
		}
		$added = 0;
		$keep = array();
		foreach(self::combinations($options) as $position => $values){
			$values = array_pad($values, 3, null);
			$key = self::key($values);
			if(isset($existing[$key])){
				$keep[] = (int)$existing[$key]['id'];
				$db->where('id', $existing[$key]['id']);
				$db->update('product_variants', array('position' => $position));
				continue;
			}
			$keep[] = (int)$db->insert('product_variants', array(
				'product_id' => (int)$product_id,
				'option1' => $values[0],
				'option2' => $values[1],
				'option3' => $values[2],
				'price_cents' => (int)$defaults['price_cents'],
				'compare_at_cents' => $defaults['compare_at_cents'] ?? null,
				'inventory' => (int)($defaults['inventory'] ?? 0),
				'position' => $position,
				'created_at' => $now,
				'updated_at' => $now,
			));
			$added++;
		}
		$db->where('product_id', (int)$product_id);
		if(count($keep) > 0){
			$db->where('id', $keep, 'NOT IN');
		}
		$db->delete('product_variants');
		if(count($keep) === 0){
			$db->where('id', (int)$product_id);
			$db->update('products', array('max_price_cents' => null));
		}
		self::syncProduct($db, $product_id);
		return $added;
	}

	//Keeps the product's listing price, sale price and stock in step with its
	//variants: the lowest and highest price, the cheapest variant's compare-at
	//price, and the total stock. Products without variants are left alone.
	public static function syncProduct($db, $product_id){
		$db->rawQuery(
			'UPDATE products p
			JOIN (SELECT product_id, MIN(price_cents) AS low, MAX(price_cents) AS high, SUM(GREATEST(inventory, 0)) AS stock
				FROM product_variants WHERE product_id = ? GROUP BY product_id) v ON v.product_id = p.id
			SET p.price_cents = v.low, p.max_price_cents = v.high, p.inventory = v.stock, p.sku = NULL,
				p.compare_at_cents = (SELECT MAX(compare_at_cents) FROM product_variants WHERE product_id = p.id AND price_cents = v.low)
			WHERE p.id = ?',
			array((int)$product_id, (int)$product_id)
		);
	}

	//The variant with these option values, or null
	public static function find($db, $product_id, array $values){
		foreach(self::forProduct($db, $product_id) as $variant){
			if(self::key(array($variant['option1'], $variant['option2'], $variant['option3'])) === self::key(array_pad(array_values($values), 3, null))){
				return $variant;
			}
		}
		return null;
	}

	private static function key(array $values){
		return implode("\x1f", array_map(function($v){
			return mb_strtolower((string)$v);
		}, array_slice(array_pad($values, 3, null), 0, 3)));
	}
}
?>
