<?php
final class PouchCatalog{
	const PRODUCT_STATUSES = array('draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived');

	//Validates the product form. Returns array($clean, $errors). With
	//$has_variants, price, SKU and stock belong to the variants, so they're
	//neither read nor returned. Weight (in $weight_unit, or weight_grams) and
	//tax_class_id are only read when $input has them, so imports and API
	//updates without them keep the product's.
	public static function validateProduct($db, array $input, $existing_id = null, $has_variants = false, $weight_unit = 'lb'){
		$errors = array();
		$clean = array();
		self::validateShippingAndTax($db, $input, $weight_unit, $clean, $errors);

		$clean['name'] = PouchText::input($input['name'] ?? '');
		if($clean['name'] === '' || PouchText::length($clean['name']) > 190){
			$errors['name'] = 'Enter a product name of up to 190 characters.';
		}

		$slug = PouchText::input($input['slug'] ?? '');
		$clean['slug'] = $slug === '' ? PouchText::slug($clean['name']) : $slug;
		if($slug === '' && $clean['slug'] === ''){
			//Made from the name, so the name's own error covers it
			if(!isset($errors['name'])){
				$errors['name'] = 'Use at least one letter or number in the name, or enter a URL handle.';
			}
		}elseif(!PouchText::isSlug($clean['slug']) || strlen($clean['slug']) > 200){
			$errors['slug'] = 'Use lowercase letters, numbers and dashes, such as canvas-tote.';
		}elseif(self::taken($db, 'products', 'slug', $clean['slug'], $existing_id)){
			$errors['slug'] = 'Another product already uses this URL.';
		}

		$clean['description'] = PouchText::input($input['description'] ?? '');
		if(PouchText::length($clean['description']) > 20000){
			$errors['description'] = 'Keep the description under 20,000 characters.';
		}

		if($has_variants){
			$clean['track_inventory'] = !empty($input['track_inventory']) && empty($clean['is_gift_card']) ? 1 : 0;
			self::validateStatusAndCategory($db, $input, $clean, $errors);
			return array($clean, $errors);
		}

		$price = PouchMoney::parse($input['price'] ?? '');
		if($price === null){
			$errors['price'] = 'Enter a price, such as 24.00.';
		}
		$clean['price_cents'] = (int)$price;

		$compare = PouchText::input($input['compare_at'] ?? '');
		$clean['compare_at_cents'] = null;
		if($compare !== ''){
			$compare_cents = PouchMoney::parse($compare);
			if($compare_cents === null){
				$errors['compare_at'] = 'Enter an amount, such as 30.00, or leave it blank.';
			}elseif($price !== null && $compare_cents <= $price){
				$errors['compare_at'] = 'The compare-at price should be higher than the price.';
			}else{
				$clean['compare_at_cents'] = $compare_cents;
			}
		}

		$sku = PouchText::input($input['sku'] ?? '');
		$clean['sku'] = $sku === '' ? null : $sku;
		if($sku !== '' && preg_match('/^[A-Za-z0-9._\-]{1,64}$/', $sku) !== 1){
			$errors['sku'] = 'Use up to 64 letters, numbers, dots, dashes or underscores.';
		}elseif($sku !== '' && self::skuTaken($db, $sku, $existing_id)){
			$errors['sku'] = 'Another product or variant already uses this SKU.';
		}

		//Gift cards never run out
		$clean['track_inventory'] = !empty($input['track_inventory']) && empty($clean['is_gift_card']) ? 1 : 0;
		$inventory = PouchText::input($input['inventory'] ?? '0');
		if(preg_match('/^\d{1,7}$/', $inventory) !== 1){
			$errors['inventory'] = 'Enter a whole number of 0 or more.';
		}
		$clean['inventory'] = (int)$inventory;

		self::validateStatusAndCategory($db, $input, $clean, $errors);

		return array($clean, $errors);
	}

	public static function validateCategory($db, array $input, $existing_id = null){
		$errors = array();
		$clean = array();

		$clean['name'] = PouchText::input($input['name'] ?? '');
		if($clean['name'] === '' || PouchText::length($clean['name']) > 120){
			$errors['name'] = 'Enter a category name of up to 120 characters.';
		}
		$slug = PouchText::input($input['slug'] ?? '');
		$clean['slug'] = $slug === '' ? PouchText::slug($clean['name']) : $slug;
		if($slug === '' && $clean['slug'] === ''){
			//Made from the name, so the name's own error covers it
			if(!isset($errors['name'])){
				$errors['name'] = 'Use at least one letter or number in the name, or enter a URL handle.';
			}
		}elseif(!PouchText::isSlug($clean['slug']) || strlen($clean['slug']) > 140){
			$errors['slug'] = 'Use lowercase letters, numbers and dashes, such as bags.';
		}elseif(self::taken($db, 'categories', 'slug', $clean['slug'], $existing_id)){
			$errors['slug'] = 'Another category already uses this URL.';
		}
		$clean['description'] = PouchText::input($input['description'] ?? '');
		if(PouchText::length($clean['description']) > 2000){
			$errors['description'] = 'Keep the description under 2,000 characters.';
		}
		$position = PouchText::input($input['position'] ?? '0');
		if(preg_match('/^-?\d{1,5}$/', $position) !== 1){
			$errors['position'] = 'Enter a whole number. Lower numbers are listed first.';
		}
		$clean['position'] = (int)$position;

		return array($clean, $errors);
	}

	private static function validateShippingAndTax($db, array $input, $weight_unit, array &$clean, array &$errors){
		//The admin form says it has the checkbox; imports and the API may not
		foreach(array('is_digital', 'is_gift_card') as $flag){
			if(array_key_exists($flag, $input) || !empty($input['has_digital_field'])){
				$clean[$flag] = !empty($input[$flag]) && $input[$flag] !== 'false' ? 1 : 0;
			}
		}
		if(array_key_exists('is_software', $input) || !empty($input['has_digital_field'])){
			$clean['is_software'] = !empty($input['is_software']) && $input['is_software'] !== 'false' ? 1 : 0;
			//Software is a digital product whose files are releases
			if($clean['is_software']){
				$clean['is_digital'] = 1;
			}
			$months = PouchText::input((string)(is_scalar($input['update_months'] ?? null) ? $input['update_months'] : ''));
			$clean['update_months'] = null;
			if($clean['is_software'] && $months !== ''){
				if(preg_match('/^\d{1,3}$/', $months) !== 1 || (int)$months < 1 || (int)$months > PouchReleases::MAX_MONTHS){
					$errors['update_months'] = 'Enter a number of months from 1 to '.PouchReleases::MAX_MONTHS.', or leave it blank for all future updates.';
				}
				$clean['update_months'] = (int)$months;
			}
		}
		if(!empty($clean['is_digital']) && !empty($clean['is_gift_card'])){
			$errors['is_gift_card'] = 'A product can be a gift card or a digital product, not both.';
		}
		if(array_key_exists('weight_grams', $input)){
			$grams = $input['weight_grams'];
			if($grams === null || $grams === ''){
				$clean['weight_grams'] = null;
			}elseif(is_int($grams) && $grams >= 0 && $grams <= PouchWeight::MAX_GRAMS){
				$clean['weight_grams'] = $grams;
			}else{
				$errors['weight_grams'] = 'Enter a whole number of grams from 0 to '.number_format(PouchWeight::MAX_GRAMS).', or null.';
			}
		}elseif(array_key_exists('weight', $input)){
			$grams = PouchWeight::parse(is_string($input['weight']) ? $input['weight'] : '', $weight_unit);
			if($grams === false){
				$errors['weight'] = PouchWeight::error('the weight', $weight_unit);
			}else{
				$clean['weight_grams'] = $grams;
			}
		}
		if(array_key_exists('tax_class_id', $input)){
			$class = is_int($input['tax_class_id']) ? (string)$input['tax_class_id'] : PouchText::input(is_string($input['tax_class_id']) ? $input['tax_class_id'] : '');
			$clean['tax_class_id'] = null;
			if($class !== ''){
				$db->where('id', (int)$class);
				if(!ctype_digit($class) || !$db->has('tax_classes')){
					$errors['tax_class_id'] = 'Choose a tax class from the list.';
				}else{
					$clean['tax_class_id'] = (int)$class;
				}
			}
		}
	}

	private static function validateStatusAndCategory($db, array $input, array &$clean, array &$errors){
		$clean['status'] = PouchText::input($input['status'] ?? '');
		if(!isset(self::PRODUCT_STATUSES[$clean['status']])){
			$errors['status'] = 'Choose a status.';
		}

		$category = PouchText::input($input['category_id'] ?? '');
		$clean['category_id'] = null;
		if($category !== ''){
			$db->where('id', (int)$category);
			if(!$db->has('categories')){
				$errors['category_id'] = 'Choose a category from the list.';
			}else{
				$clean['category_id'] = (int)$category;
			}
		}
	}

	//True when a product other than $product_id, or a variant of one, uses this SKU
	public static function skuTaken($db, $sku, $product_id = null){
		$db->where('sku', $sku);
		if($product_id !== null){
			$db->where('id', (int)$product_id, '!=');
		}
		if($db->has('products')){
			return true;
		}
		$db->where('sku', $sku);
		if($product_id !== null){
			$db->where('product_id', (int)$product_id, '!=');
		}
		return $db->has('product_variants');
	}

	private static function taken($db, $table, $column, $value, $existing_id){
		$db->where($column, $value);
		if($existing_id !== null){
			$db->where('id', (int)$existing_id, '!=');
		}
		return $db->has($table);
	}

	public static function categories($db){
		$db->orderBy('position', 'asc');
		$db->orderBy('name', 'asc');
		return $db->get('categories');
	}
}
?>
