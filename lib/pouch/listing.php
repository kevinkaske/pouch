<?php
//Storefront product listings (all products, a category, search results), with
//filters and sorting from the query string, so every filter is a plain link:
//  ?q=tote            search names, descriptions, SKUs and option values
//  ?min=10&max=50     a price range, in the store's currency
//  ?in_stock=1        only what can be bought now
//  ?color=Black,Navy  option choices, keyed by the option's name
//  ?sort=newest       newest, price_asc, price_desc, best_selling or name
final class PouchListing{
	const SORTS = array(
		'relevance' => 'Best match',
		'name' => 'Name',
		'newest' => 'Newest',
		'price_asc' => 'Price, low to high',
		'price_desc' => 'Price, high to low',
		'best_selling' => 'Best selling',
	);
	//Query keys that aren't option filters
	const RESERVED = array('q', 'page', 'min', 'max', 'in_stock', 'sort', 'variant');
	const MAX_VALUES = 20;

	//The filters in a query string: array('q', 'min', 'max' (cents or null),
	//'in_stock', 'sort', 'options' => array(key => array(values))). Unknown
	//option keys are kept: facets() decides which mean anything.
	public static function filters(array $query){
		$text = function($key) use ($query){
			return is_string($query[$key] ?? null) ? PouchText::input($query[$key]) : '';
		};
		$filters = array(
			'q' => mb_substr($text('q'), 0, 100),
			'min' => null,
			'max' => null,
			'in_stock' => $text('in_stock') === '1',
			'sort' => $text('sort'),
			'options' => array(),
		);
		foreach(array('min', 'max') as $key){
			$cents = $text($key) !== '' ? PouchMoney::parse($text($key)) : null;
			$filters[$key] = $cents !== null && $cents >= 0 ? (int)$cents : null;
		}
		if($filters['min'] !== null && $filters['max'] !== null && $filters['min'] > $filters['max']){
			list($filters['min'], $filters['max']) = array($filters['max'], $filters['min']);
		}
		if(!isset(self::SORTS[$filters['sort']]) || ($filters['sort'] === 'relevance' && $filters['q'] === '')){
			$filters['sort'] = $filters['q'] !== '' ? 'relevance' : 'name';
		}
		foreach($query as $key => $value){
			if(!is_string($key) || !is_string($value) || in_array($key, self::RESERVED, true) || preg_match('/^[a-z0-9-]{1,60}$/', $key) !== 1){
				continue;
			}
			$values = array_values(array_unique(array_filter(array_map(function($v){ return PouchText::input($v); }, explode(',', $value)), 'strlen')));
			if(count($values) > 0){
				$filters['options'][$key] = array_slice($values, 0, self::MAX_VALUES);
			}
		}
		return $filters;
	}

	//True when anything narrows or reorders the list beyond the page it's on
	public static function filtered(array $filters){
		return $filters['min'] !== null || $filters['max'] !== null || $filters['in_stock'] || count($filters['options']) > 0
			|| !in_array($filters['sort'], array('name', 'relevance'), true);
	}

	//An option's query key: its name as a slug ("Color" → color)
	public static function optionKey($name){
		$key = PouchText::slug((string)$name);
		return in_array($key, self::RESERVED, true) || $key === '' ? 'option-'.$key : $key;
	}

	//The base conditions: active, in the category, matching the search.
	//Returns array($sql, $params) for a WHERE on products p.
	private static function base($category_id, $q){
		$where = array('p.status = \'active\'');
		$params = array();
		if($category_id !== null){
			$where[] = 'p.category_id = ?';
			$params[] = (int)$category_id;
		}
		if($q !== ''){
			$like = '%'.addcslashes($q, '%_\\').'%';
			$match = self::booleanQuery($q);
			$where[] = '('.($match !== '' ? 'MATCH(p.name, p.description) AGAINST (? IN BOOLEAN MODE) OR ' : '')
				.'p.name LIKE ? OR p.description LIKE ? OR p.sku LIKE ?
				OR EXISTS (SELECT 1 FROM product_variants sv WHERE sv.product_id = p.id AND (sv.sku LIKE ? OR sv.option1 LIKE ? OR sv.option2 LIKE ? OR sv.option3 LIKE ?)))';
			if($match !== ''){
				$params[] = $match;
			}
			array_push($params, $like, $like, $like, $like, $like, $like, $like);
		}
		return array(implode(' AND ', $where), $params);
	}

	//"linen apron" → "+linen* +apron*": every word, as a prefix. Words too
	//short for the index are left to the LIKE matches.
	private static function booleanQuery($q){
		$words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
		$words = array_filter($words, function($word){ return mb_strlen($word) >= 3; });
		return implode(' ', array_map(function($word){ return '+'.$word.'*'; }, array_slice($words, 0, 10)));
	}

	//What can be filtered on in a listing (before its filters): each option
	//with at least two choices, with how many products have each, and the
	//price range. Returns array('options' => array(key => array('name' =>
	//'Color', 'values' => array(value => count))), 'min' => cents, 'max' => cents).
	public static function facets($db, $category_id, $q){
		list($where, $params) = self::base($category_id, $q);
		$rows = self::query($db, 'SELECT p.id, p.options_json, v.option1, v.option2, v.option3 FROM products p
			JOIN product_variants v ON v.product_id = p.id WHERE '.$where.' ORDER BY p.id, v.position', $params);
		$found = array();
		foreach($rows as $row){
			$options = json_decode((string)$row['options_json'], true);
			if(!is_array($options)){
				continue;
			}
			foreach(array_values($options) as $i => $option){
				$value = $row['option'.($i + 1)] ?? null;
				if(!isset($option['name']) || $value === null || $value === '' || $i > 2){
					continue;
				}
				$key = self::optionKey($option['name']);
				$found[$key]['name'] = $found[$key]['name'] ?? $option['name'];
				$found[$key]['values'][$value][(int)$row['id']] = true;
			}
		}
		$facets = array();
		foreach($found as $key => $option){
			if(count($option['values']) < 2){
				continue;
			}
			$facets[$key] = array('name' => $option['name'], 'values' => array_map('count', $option['values']));
		}
		$range = self::query($db, 'SELECT MIN(p.price_cents) AS low, MAX(COALESCE(p.max_price_cents, p.price_cents)) AS high FROM products p WHERE '.$where, $params);
		return array('options' => $facets, 'min' => (int)($range[0]['low'] ?? 0), 'max' => (int)($range[0]['high'] ?? 0));
	}

	//A page of products. Returns array($products, $total).
	public static function find($db, array $filters, $category_id, $page, $per_page, array $facets){
		list($where, $params) = self::base($category_id, $filters['q']);
		$conditions = array($where);
		if($filters['min'] !== null){
			$conditions[] = 'COALESCE(p.max_price_cents, p.price_cents) >= ?';
			$params[] = $filters['min'];
		}
		if($filters['max'] !== null){
			$conditions[] = 'p.price_cents <= ?';
			$params[] = $filters['max'];
		}
		//Option choices (and stock) must all hold for one variant: Black in Small, not Black in Large and Navy in Small
		$variant = array();
		$variant_params = array();
		foreach($filters['options'] as $key => $values){
			if(!isset($facets['options'][$key])){
				continue;
			}
			$name = mb_strtolower($facets['options'][$key]['name']);
			$in = implode(', ', array_fill(0, count($values), '?'));
			$positions = array();
			for($i = 0; $i < 3; $i++){
				$positions[] = '(LOWER(JSON_UNQUOTE(JSON_EXTRACT(p.options_json, \'$['.$i.'].name\'))) = ? AND v.option'.($i + 1).' IN ('.$in.'))';
				$variant_params[] = $name;
				array_push($variant_params, ...$values);
			}
			$variant[] = '('.implode(' OR ', $positions).')';
		}
		if(count($variant) > 0){
			if($filters['in_stock']){
				$variant[] = '(p.track_inventory = 0 OR v.inventory > 0)';
			}
			$conditions[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND '.implode(' AND ', $variant).')';
			array_push($params, ...$variant_params);
		}elseif($filters['in_stock']){
			$conditions[] = '(p.track_inventory = 0 OR p.inventory > 0)';
		}
		$where = implode(' AND ', $conditions);

		$total = (int)self::value($db, 'SELECT COUNT(*) FROM products p WHERE '.$where.' LIMIT 1', $params);
		$select = 'p.*';
		$order_params = array();
		switch($filters['sort']){
			case 'relevance':
				//Name matches first (exact, then starting with, then containing), then full-text score
				$like = addcslashes($filters['q'], '%_\\');
				$match = self::booleanQuery($filters['q']);
				$order = 'CASE WHEN p.name = ? THEN 0 WHEN p.name LIKE ? THEN 1 WHEN p.name LIKE ? THEN 2 ELSE 3 END'
					.($match !== '' ? ', MATCH(p.name, p.description) AGAINST (? IN BOOLEAN MODE) DESC' : '').', p.name';
				array_push($order_params, $filters['q'], $like.'%', '%'.$like.'%');
				if($match !== ''){
					$order_params[] = $match;
				}
				break;
			case 'newest':
				$order = 'p.created_at DESC, p.id DESC';
				break;
			case 'price_asc':
				$order = 'p.price_cents, p.name';
				break;
			case 'price_desc':
				$order = 'COALESCE(p.max_price_cents, p.price_cents) DESC, p.name';
				break;
			case 'best_selling':
				$select .= ', (SELECT COALESCE(SUM(i.quantity), 0) FROM order_items i JOIN orders o ON o.id = i.order_id
					WHERE i.product_id = p.id AND o.status IN (\'paid\', \'fulfilled\')) AS sold';
				$order = 'sold DESC, p.name';
				break;
			default:
				$order = 'p.name';
		}
		$offset = (max(1, (int)$page) - 1) * (int)$per_page;
		$products = self::query($db, 'SELECT '.$select.' FROM products p WHERE '.$where.' ORDER BY '.$order.' LIMIT '.(int)$offset.', '.(int)$per_page,
			array_merge($params, $order_params));
		return array($products, $total);
	}

	//MysqliDb wants null, not an empty array, when there's nothing to bind
	private static function query($db, $sql, array $params){
		return $db->rawQuery($sql, count($params) > 0 ? $params : null);
	}

	private static function value($db, $sql, array $params){
		return $db->rawQueryValue($sql, count($params) > 0 ? $params : null);
	}

	//The query string for this listing with a filter changed: $changes maps
	//keys to a value, or null to drop it. Always back to the first page.
	public static function link(array $query, array $changes){
		unset($query['page']);
		foreach($changes as $key => $value){
			if($value === null || $value === ''){
				unset($query[$key]);
			}else{
				$query[$key] = $value;
			}
		}
		$query = array_filter($query, function($value){ return is_string($value) && $value !== ''; });
		return count($query) > 0 ? '?'.http_build_query($query) : '';
	}

	//The link that adds or removes one option choice
	public static function toggle(array $query, $key, $value, array $selected){
		$values = in_array($value, $selected, true)
			? array_values(array_diff($selected, array($value)))
			: array_merge($selected, array($value));
		return self::link($query, array($key => count($values) > 0 ? implode(',', $values) : null));
	}
}
?>
