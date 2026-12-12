<?php
//Places, as zones and tax rates store them: "*" (everywhere else), a country
//code ("US") or a country and region code ("US-CA"). An address matches the
//most specific place: its region, then its country, then "*".
final class PouchPlaces{
	const EVERYWHERE = '*';

	//The places for an address, most specific first
	public static function forAddress($country, $region){
		$places = array();
		if($region !== null && $region !== '' && PouchRegions::has($country)){
			$places[] = $country.'-'.$region;
		}
		$places[] = $country;
		$places[] = self::EVERYWHERE;
		return $places;
	}

	//"California (US)", "Canada" or "Everywhere else"
	public static function name($code){
		if($code === self::EVERYWHERE){
			return 'Everywhere else';
		}
		if(strpos($code, '-') !== false){
			list($country, $region) = explode('-', $code, 2);
			return PouchRegions::name($country, $region).' ('.$country.')';
		}
		return PouchCountries::LIST[$code] ?? $code;
	}

	//One place from what a merchant typed: a code, a country name, a state or
	//province name, "California (US)", or "Everywhere else". Null if unknown.
	public static function parse($text){
		$text = trim(preg_replace('/\s+/', ' ', (string)$text));
		if($text === ''){
			return null;
		}
		if($text === '*' || in_array(strtolower($text), array('everywhere else', 'everywhere', 'rest of world', 'rest of the world'), true)){
			return self::EVERYWHERE;
		}
		$upper = strtoupper($text);
		if(isset(PouchCountries::LIST[$upper])){
			return $upper;
		}
		if(preg_match('/^([A-Z]{2})-([A-Z]{2,3})$/', $upper, $m) === 1){
			return PouchRegions::find($m[1], $m[2]) !== null ? $m[1].'-'.$m[2] : null;
		}
		if(preg_match('/^(.+?) ?\(([A-Za-z]{2})\)$/', $text, $m) === 1){
			$region = PouchRegions::find(strtoupper($m[2]), $m[1]);
			return $region !== null ? strtoupper($m[2]).'-'.$region : null;
		}
		foreach(PouchCountries::LIST as $code => $name){
			if(strcasecmp($name, $text) === 0){
				return $code;
			}
		}
		foreach(array_keys(PouchRegions::LIST) as $country){
			$region = PouchRegions::find($country, $text);
			//Codes like "CA" are countries above; only names reach here
			if($region !== null && strlen($text) > 3){
				return $country.'-'.$region;
			}
		}
		return null;
	}

	//Places separated by commas or new lines. Returns array($codes, $unknown).
	public static function parseList($text){
		$codes = array();
		$unknown = array();
		foreach(preg_split('/[,;\n]+/', (string)$text) as $part){
			if(trim($part) === ''){
				continue;
			}
			$code = self::parse($part);
			if($code === null){
				$unknown[] = trim($part);
			}elseif(!in_array($code, $codes, true)){
				$codes[] = $code;
			}
		}
		return array($codes, $unknown);
	}
}

//Shipping zones (groups of places) and their rates. A shopper can only check
//out to an address in a zone, and chooses one of the zone's rates.
final class PouchShipping{
	const MAX_RATES = 10;

	//Every zone, with 'places' (codes) and 'rates', in order
	public static function zones($db){
		$db->orderBy('position', 'asc');
		$db->orderBy('id', 'asc');
		$zones = $db->get('shipping_zones');
		$rates = array();
		$db->orderBy('position', 'asc');
		$db->orderBy('id', 'asc');
		foreach($db->get('shipping_rates') as $rate){
			$rates[(int)$rate['zone_id']][] = $rate;
		}
		foreach($zones as $i => $zone){
			$zones[$i]['places'] = array_values(array_filter(explode(',', (string)$zone['places'])));
			$zones[$i]['rates'] = $rates[(int)$zone['id']] ?? array();
		}
		return $zones;
	}

	//The zone an address is in, or null when the store doesn't ship there
	public static function zoneFor($db, $country, $region){
		$zones = self::zones($db);
		foreach(PouchPlaces::forAddress($country, $region) as $place){
			foreach($zones as $zone){
				if(in_array($place, $zone['places'], true) && count($zone['rates']) > 0){
					return $zone;
				}
			}
		}
		return null;
	}

	//The rate with this id among $rates, or the first when $id is null. Null
	//when the id isn't one of them.
	public static function choose(array $rates, $id){
		if($id === null || $id === ''){
			return $rates[0] ?? null;
		}
		foreach($rates as $rate){
			if((int)$rate['id'] === (int)$id){
				return $rate;
			}
		}
		return null;
	}

	//The rates that apply to an order of this weight (in grams)
	public static function available(array $rates, $weight_grams){
		$weight = (int)$weight_grams;
		return array_values(array_filter($rates, function($rate) use ($weight){
			return ($rate['min_weight_grams'] === null || $weight >= (int)$rate['min_weight_grams'])
				&& ($rate['max_weight_grams'] === null || $weight <= (int)$rate['max_weight_grams']);
		}));
	}

	public static function tooHeavyMessage($where){
		return 'Sorry, we can\'t ship an order of this weight to '.$where.'. Try removing some items, or contact us.';
	}

	//What a rate costs for an order: free at or over its free_over amount
	public static function price(array $rate, $subtotal_cents){
		if($rate['free_over_cents'] !== null && (int)$subtotal_cents >= (int)$rate['free_over_cents']){
			return 0;
		}
		return (int)$rate['price_cents'];
	}

	//Validates the zone form. $input has name, places and rates (rows of id,
	//name, price, free_over, and min_weight and max_weight in $weight_unit).
	//Returns array($zone, $rates, $errors).
	public static function validateZone($db, array $input, $zone_id = null, $weight_unit = 'lb'){
		$errors = array();
		$zone = array('name' => PouchText::input($input['name'] ?? ''));
		if($zone['name'] === '' || PouchText::length($zone['name']) > 80){
			$errors['name'] = 'Enter a zone name of up to 80 characters, such as Domestic.';
		}

		list($places, $unknown) = PouchPlaces::parseList(is_string($input['places'] ?? null) ? $input['places'] : '');
		if(count($unknown) > 0){
			$errors['places'] = 'We don\'t recognize '.implode(', ', array_map(function($p){ return '"'.$p.'"'; }, $unknown)).'. Use country names, US states, Canadian provinces or Australian states, or "Everywhere else".';
		}elseif(count($places) === 0){
			$errors['places'] = 'Add at least one country or region.';
		}else{
			$taken = array();
			foreach(self::zones($db) as $other){
				if($zone_id !== null && (int)$other['id'] === (int)$zone_id){
					continue;
				}
				foreach(array_intersect($places, $other['places']) as $place){
					$taken[] = PouchPlaces::name($place).' (in '.$other['name'].')';
				}
			}
			if(count($taken) > 0){
				$errors['places'] = 'A place can only be in one zone: '.implode(', ', $taken).'.';
			}
		}
		$zone['places'] = implode(',', $places);

		$rates = array();
		$rows = is_array($input['rates'] ?? null) ? array_values($input['rates']) : array();
		foreach(array_slice($rows, 0, self::MAX_RATES) as $n => $row){
			$row = is_array($row) ? $row : array();
			$name = PouchText::input($row['name'] ?? '');
			$price = PouchText::input($row['price'] ?? '');
			$free_over = PouchText::input($row['free_over'] ?? '');
			$min_weight = PouchText::input($row['min_weight'] ?? '');
			$max_weight = PouchText::input($row['max_weight'] ?? '');
			if($name === '' && $price === '' && $free_over === '' && $min_weight === '' && $max_weight === ''){
				continue;
			}
			$rate = array('id' => ctype_digit((string)($row['id'] ?? '')) ? (int)$row['id'] : null, 'name' => $name, 'row' => $n);
			if($name === '' || PouchText::length($name) > 60){
				$errors['rates_'.$n.'_name'] = 'Name this rate (up to 60 characters), such as Standard.';
			}elseif(in_array(mb_strtolower($name), array_map(function($r){ return mb_strtolower($r['name']); }, $rates), true)){
				$errors['rates_'.$n.'_name'] = 'Two rates are named '.$name.'. Give each its own name.';
			}
			$rate['price_cents'] = PouchMoney::parse($price);
			if($rate['price_cents'] === null){
				$errors['rates_'.$n.'_price'] = 'Enter a price for '.($name !== '' ? $name : 'this rate').', such as 5.00 (or 0 for free).';
			}
			$rate['free_over_cents'] = null;
			if($free_over !== ''){
				$rate['free_over_cents'] = PouchMoney::parse($free_over);
				if($rate['free_over_cents'] === null || $rate['free_over_cents'] === 0){
					$errors['rates_'.$n.'_free_over'] = 'Enter an order amount, such as 75.00, or leave it blank.';
				}
			}
			$rate['min_weight_grams'] = PouchWeight::parse($min_weight, $weight_unit);
			$rate['max_weight_grams'] = PouchWeight::parse($max_weight, $weight_unit);
			if($rate['min_weight_grams'] === false){
				$errors['rates_'.$n.'_min_weight'] = PouchWeight::error('the lowest order weight for '.($name !== '' ? $name : 'this rate'), $weight_unit);
				$rate['min_weight_grams'] = null;
			}
			if($rate['max_weight_grams'] === false){
				$errors['rates_'.$n.'_max_weight'] = PouchWeight::error('the highest order weight for '.($name !== '' ? $name : 'this rate'), $weight_unit);
				$rate['max_weight_grams'] = null;
			}elseif($rate['max_weight_grams'] !== null && $rate['min_weight_grams'] !== null && $rate['max_weight_grams'] < $rate['min_weight_grams']){
				$errors['rates_'.$n.'_max_weight'] = 'The highest weight for '.($name !== '' ? $name : 'this rate').' should be at least its lowest.';
			}
			if($rate['min_weight_grams'] === 0){
				$rate['min_weight_grams'] = null;
			}
			$rates[] = $rate;
		}
		if(count($rates) === 0 && !isset($errors['rates_0_name'])){
			$errors['rates_0_name'] = 'Add at least one rate, such as Standard at 5.00.';
		}
		return array($zone, $rates, $errors);
	}

	//Saves a validated zone and its rates. Rates left out are removed. Returns
	//the zone id.
	public static function saveZone($db, array $zone, array $rates, $zone_id = null){
		$now = date('Y-m-d H:i:s');
		$db->startTransaction();
		try{
			if($zone_id === null){
				$position = (int)$db->getValue('shipping_zones', 'COALESCE(MAX(position), 0)') + 1;
				$zone_id = (int)$db->insert('shipping_zones', array_merge($zone, array('position' => $position, 'created_at' => $now, 'updated_at' => $now)));
			}else{
				$db->where('id', $zone_id);
				$db->update('shipping_zones', array_merge($zone, array('updated_at' => $now)));
			}
			$db->where('zone_id', $zone_id);
			$existing = array_map('intval', $db->getValue('shipping_rates', 'id', null) ?: array());
			$kept = array();
			foreach($rates as $position => $rate){
				$values = array('name' => $rate['name'], 'price_cents' => $rate['price_cents'], 'free_over_cents' => $rate['free_over_cents'],
					'min_weight_grams' => $rate['min_weight_grams'] ?? null, 'max_weight_grams' => $rate['max_weight_grams'] ?? null, 'position' => $position, 'updated_at' => $now);
				if($rate['id'] !== null && in_array($rate['id'], $existing, true)){
					$db->where('id', $rate['id']);
					$db->update('shipping_rates', $values);
					$kept[] = $rate['id'];
				}else{
					$db->insert('shipping_rates', array_merge($values, array('zone_id' => $zone_id, 'created_at' => $now)));
				}
			}
			$gone = array_diff($existing, $kept);
			if(count($gone) > 0){
				$db->where('id', array_values($gone), 'IN');
				$db->delete('shipping_rates');
			}
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		return $zone_id;
	}

	//"Free", "5.00" or "5.00, free over 75.00", plus the weights it's for, for lists
	public static function describe(array $rate, $currency, $weight_unit = 'lb'){
		$price = (int)$rate['price_cents'] === 0 ? 'Free' : PouchMoney::format($rate['price_cents'], $currency);
		if($rate['free_over_cents'] !== null && (int)$rate['price_cents'] > 0){
			$price .= ', free over '.PouchMoney::format($rate['free_over_cents'], $currency);
		}
		$weights = self::weightRange($rate, $weight_unit);
		return $weights !== null ? $price.', '.$weights : $price;
	}

	//"1 lb to 5 lb", "over 5 lb", "up to 1 lb", or null for any weight
	public static function weightRange(array $rate, $weight_unit){
		$min = $rate['min_weight_grams'] ?? null;
		$max = $rate['max_weight_grams'] ?? null;
		if($min === null && $max === null){
			return null;
		}
		if($max === null){
			return PouchWeight::format($min, $weight_unit).' and over';
		}
		return $min === null ? 'up to '.PouchWeight::format($max, $weight_unit) : PouchWeight::format($min, $weight_unit).' to '.PouchWeight::format($max, $weight_unit);
	}
}

//Tax rates by place. The most specific rate for an address applies; with
//none, there's no tax. Store settings say whether shipping is taxed and
//whether prices already include tax.
final class PouchTaxes{
	const MAX_RATES = 200;
	const MAX_CLASSES = 20;

	//Tax classes as id => name, by name
	public static function classes($db){
		$db->orderBy('name', 'asc');
		$classes = array();
		foreach($db->get('tax_classes') as $class){
			$classes[(int)$class['id']] = $class['name'];
		}
		return $classes;
	}

	//Validates the tax classes rows (id and name). Blank names remove a class.
	//Returns array($classes, $errors), $classes as rows of id (or null) and name.
	public static function validateClasses(array $rows, array $existing){
		$classes = array();
		$errors = array();
		$names = array();
		foreach(array_slice(array_values($rows), 0, self::MAX_CLASSES) as $n => $row){
			$row = is_array($row) ? $row : array();
			$name = PouchText::input($row['name'] ?? '');
			$id = ctype_digit((string)($row['id'] ?? '')) && isset($existing[(int)$row['id']]) ? (int)$row['id'] : null;
			if($name === ''){
				continue;
			}
			if(PouchText::length($name) > 40){
				$errors['class_'.$n.'_name'] = 'Use up to 40 characters for a class name.';
			}elseif(strcasecmp($name, 'Standard') === 0){
				$errors['class_'.$n.'_name'] = 'Standard is the rate for products without a class. Name this class something else, such as Reduced rate.';
			}elseif(isset($names[mb_strtolower($name)])){
				$errors['class_'.$n.'_name'] = 'Two classes are named '.$name.'. Give each its own name.';
			}
			$names[mb_strtolower($name)] = true;
			$classes[] = array('id' => $id, 'name' => $name);
		}
		return array($classes, $errors);
	}

	//Saves tax classes: renames, adds, and removes the ones left out (their
	//rates go, and their products pay the standard rate)
	public static function saveClasses($db, array $classes){
		$now = date('Y-m-d H:i:s');
		$kept = array();
		foreach($classes as $class){
			if($class['id'] !== null){
				$kept[] = (int)$class['id'];
			}
		}
		$db->startTransaction();
		try{
			if(count($kept) > 0){
				$db->where('id', $kept, 'NOT IN');
			}
			$db->delete('tax_classes');
			//Renames go through a temporary name, so two classes can swap names
			foreach($classes as $class){
				if($class['id'] !== null){
					$db->where('id', $class['id']);
					$db->update('tax_classes', array('name' => 'tmp-'.$class['id'].'-'.bin2hex(random_bytes(4))));
				}
			}
			foreach($classes as $class){
				if($class['id'] !== null){
					$db->where('id', $class['id']);
					$db->update('tax_classes', array('name' => $class['name'], 'updated_at' => $now));
				}else{
					$db->insert('tax_classes', array('name' => $class['name'], 'created_at' => $now, 'updated_at' => $now));
				}
			}
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	public static function rates($db){
		$db->orderBy('tax_class_id', 'asc');
		$db->orderBy('country', 'asc');
		$db->orderBy('region', 'asc');
		$rates = $db->get('tax_rates');
		//Standard rates first, then by class; within each, everywhere else last
		usort($rates, function($a, $b){
			return array((int)$a['tax_class_id'], $a['country'] === PouchPlaces::EVERYWHERE) <=> array((int)$b['tax_class_id'], $b['country'] === PouchPlaces::EVERYWHERE);
		});
		return $rates;
	}

	public static function place(array $rate){
		return $rate['region'] !== null && $rate['region'] !== '' ? $rate['country'].'-'.$rate['region'] : $rate['country'];
	}

	//The standard rate for an address, or null
	public static function rateFor($db, $country, $region){
		return self::ratesFor($db, $country, $region)[0];
	}

	//Rates for an address by tax class: 0 => the standard rate, and class id =>
	//the class's rate for each of $class_ids. A class uses its own most
	//specific rate for the address, and the standard rate where it has none.
	//Null is no tax.
	public static function ratesFor($db, $country, $region, array $class_ids = array()){
		$by_class = array();
		foreach(self::rates($db) as $rate){
			$by_class[(int)$rate['tax_class_id']][self::place($rate)] = $rate;
		}
		$places = PouchPlaces::forAddress($country, $region);
		$find = function($class) use ($by_class, $places){
			foreach($places as $place){
				if(isset($by_class[$class][$place])){
					return $by_class[$class][$place];
				}
			}
			return null;
		};
		$result = array(0 => $find(0));
		foreach($class_ids as $class){
			if($class !== null && (int)$class > 0 && !array_key_exists((int)$class, $result)){
				$result[(int)$class] = $find((int)$class) ?? $result[0];
			}
		}
		return $result;
	}

	//Validates the tax rates form: rows of place, class (a tax class id, or
	//blank for standard), name and rate (a percentage). Blank rows are skipped,
	//and so are rows for classes not in $classes (id => name), such as one
	//removed in the same save. Returns array($rates, $errors).
	public static function validate(array $rows, array $classes = array()){
		$rates = array();
		$errors = array();
		$seen = array();
		foreach(array_slice(array_values($rows), 0, self::MAX_RATES) as $n => $row){
			$row = is_array($row) ? $row : array();
			$place_text = PouchText::input($row['place'] ?? '');
			$name = PouchText::input($row['name'] ?? '');
			$rate_text = PouchText::input($row['rate'] ?? '');
			$class_text = PouchText::input($row['class'] ?? '');
			if($place_text === '' && $name === '' && $rate_text === ''){
				continue;
			}
			$class = ctype_digit($class_text) && (int)$class_text > 0 ? (int)$class_text : null;
			if($class !== null && !isset($classes[$class])){
				continue;
			}
			$place = PouchPlaces::parse($place_text);
			if($place === null){
				$errors['tax_'.$n.'_place'] = $place_text === '' ? 'Choose where this rate applies.' : 'We don\'t recognize "'.$place_text.'". Use a country, a US state, a Canadian province, an Australian state, or "Everywhere else".';
			}elseif(isset($seen[$place.'|'.$class])){
				$errors['tax_'.$n.'_place'] = PouchPlaces::name($place).' has two '.($class === null ? 'standard rates' : $classes[$class].' rates').'. Keep one.';
			}
			if($place !== null){
				$seen[$place.'|'.$class] = true;
			}
			if($name === '' || PouchText::length($name) > 40){
				$errors['tax_'.$n.'_name'] = 'Name this tax (up to 40 characters), such as Sales tax or VAT.';
			}
			if(preg_match('/^(\d{1,2})(?:\.(\d{1,3}))?$/', rtrim($rate_text, '%'), $m) !== 1){
				$errors['tax_'.$n.'_rate'] = 'Enter a rate between 0 and 99.99, such as 8.25.';
				$bps = 0;
			}else{
				$fraction = str_pad($m[2] ?? '', 3, '0');
				//Thousandths of a percent are rounded to hundredths
				$bps = (int)$m[1] * 100 + intdiv((int)$fraction + 5, 10);
			}
			list($country, $region) = $place !== null && strpos($place, '-') !== false ? explode('-', $place, 2) : array((string)$place, null);
			$rates[] = array('tax_class_id' => $class, 'country' => $country, 'region' => $region, 'name' => $name, 'rate_bps' => $bps, 'row' => $n);
		}
		return array($rates, $errors);
	}

	//Replaces every tax rate with $rates
	public static function save($db, array $rates){
		$now = date('Y-m-d H:i:s');
		$db->startTransaction();
		try{
			$db->delete('tax_rates');
			foreach($rates as $rate){
				unset($rate['row']);
				$db->insert('tax_rates', array_merge($rate, array('created_at' => $now, 'updated_at' => $now)));
			}
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	//"8.25%" for display
	public static function percent($bps){
		return rtrim(rtrim(PouchSettings::taxRateToString($bps), '0'), '.').'%';
	}
}
?>
