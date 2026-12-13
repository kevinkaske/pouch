<?php
//API keys, made by store owners in Admin → API. A key is shown once when it's
//made; only its SHA-256 hash is stored. Read keys can only GET; write keys can
//also change products, stock and orders.
final class PouchApiKeys{
	const ACCESS = array('read' => 'Read only', 'write' => 'Read and write');
	const PREFIX = 'pouch_';

	//Returns array($clean, $errors)
	public static function validate(array $input){
		$clean = array(
			'name' => PouchText::input($input['name'] ?? ''),
			'access' => PouchText::input($input['access'] ?? ''),
		);
		$errors = array();
		if($clean['name'] === '' || PouchText::length($clean['name']) > 80){
			$errors['name'] = 'Enter a name of up to 80 characters, such as the app or service that will use the key.';
		}
		if(!isset(self::ACCESS[$clean['access']])){
			$errors['access'] = 'Choose what the key can do.';
		}
		return array($clean, $errors);
	}

	//Makes a key. Returns array($id, $token); the token is never stored.
	public static function create($db, array $clean, ?array $admin){
		$token = self::PREFIX.bin2hex(random_bytes(24));
		$id = $db->insert('api_keys', array(
			'name' => $clean['name'],
			'token_prefix' => substr($token, 0, 12),
			'token_hash' => hash('sha256', $token),
			'access' => $clean['access'],
			'admin_user_id' => $admin ? (int)$admin['id'] : null,
			'created_at' => date('Y-m-d H:i:s'),
		));
		return array((int)$id, $token);
	}

	//The key for an "Authorization: Bearer ..." header, or null
	public static function authenticate($db, $header){
		if(!is_string($header) || preg_match('/^Bearer\s+('.self::PREFIX.'[a-f0-9]{48})\s*$/', $header, $m) !== 1){
			return null;
		}
		$db->where('token_hash', hash('sha256', $m[1]));
		$key = $db->getOne('api_keys');
		if(!$key){
			return null;
		}
		//Note when it was last used, at most once a minute
		if($key['last_used_at'] === null || strtotime($key['last_used_at']) < time() - 60){
			$db->where('id', $key['id']);
			$db->update('api_keys', array('last_used_at' => date('Y-m-d H:i:s')));
		}
		return $key;
	}

	public static function all($db){
		$db->join('admin_users a', 'a.id = k.admin_user_id', 'LEFT');
		$db->orderBy('k.id', 'asc');
		return $db->get('api_keys k', null, array('k.*', 'a.name AS admin_name'));
	}

	public static function delete($db, $id){
		$db->where('id', (int)$id);
		$db->delete('api_keys');
		return $db->count === 1;
	}
}

//How the API reads requests and shows records. Money is in minor units (cents)
//with the store's currency; times are ISO 8601.
final class PouchApi{
	const VERSION = 'v1';
	const PER_PAGE = 25;
	const MAX_PER_PAGE = 100;

	//The request body: JSON (Content-Type: application/json) or a form post.
	//Returns null when the JSON can't be read.
	public static function body($raw, $content_type, array $post){
		if(stripos((string)$content_type, 'application/json') === false){
			return $post;
		}
		if(trim((string)$raw) === ''){
			return array();
		}
		$data = json_decode((string)$raw, true, 32);
		//{} decodes to an empty array, the same as []: both mean "no fields"
		return is_array($data) && ($data === array() || !array_is_list($data)) ? $data : null;
	}

	//array($page, $per_page) from ?page= and ?per_page=
	public static function paging(array $query){
		$page = ctype_digit((string)($query['page'] ?? '')) ? max(1, (int)$query['page']) : 1;
		$per_page = ctype_digit((string)($query['per_page'] ?? '')) ? (int)$query['per_page'] : self::PER_PAGE;
		return array($page, min(self::MAX_PER_PAGE, max(1, $per_page)));
	}

	public static function meta($page, $per_page, $total){
		return array('page' => $page, 'per_page' => $per_page, 'total' => (int)$total, 'total_pages' => (int)ceil($total / $per_page));
	}

	//A database time in ISO 8601, or null
	public static function time($value){
		return $value === null ? null : date('c', strtotime($value));
	}

	//A "since" filter (ISO 8601 or a date) as a database time, or false if it can't be read
	public static function since($value){
		if(!is_string($value) || $value === ''){
			return null;
		}
		$time = strtotime($value);
		return $time === false ? false : date('Y-m-d H:i:s', $time);
	}

	public static function product($db, array $product, $base_url){
		$variants = PouchVariants::forProduct($db, $product['id']);
		$category = null;
		if($product['category_id'] !== null){
			$db->where('id', $product['category_id']);
			$row = $db->getOne('categories', array('id', 'name', 'slug'));
			$category = $row ? array('id' => (int)$row['id'], 'name' => $row['name'], 'handle' => $row['slug']) : null;
		}
		$options = PouchVariants::options($product);
		return array(
			'id' => (int)$product['id'],
			'name' => $product['name'],
			'handle' => $product['slug'],
			'description' => $product['description'],
			'status' => $product['status'],
			'category' => $category,
			'url' => $base_url.'/products/'.rawurlencode($product['slug']),
			'price_cents' => (int)$product['price_cents'],
			'max_price_cents' => $product['max_price_cents'] === null ? (int)$product['price_cents'] : (int)$product['max_price_cents'],
			'compare_at_cents' => $product['compare_at_cents'] === null ? null : (int)$product['compare_at_cents'],
			'sku' => $product['sku'],
			'track_inventory' => (bool)$product['track_inventory'],
			'inventory' => (int)$product['inventory'],
			'digital' => (bool)$product['is_digital'],
			'weight_grams' => $product['weight_grams'] === null ? null : (int)$product['weight_grams'],
			'tax_class' => self::taxClass($db, $product['tax_class_id']),
			'options' => array_map(function($option){ return $option['name']; }, $options),
			'variants' => array_map(function($variant) use ($options){
				return array(
					'id' => (int)$variant['id'],
					'name' => PouchVariants::label($variant),
					'options' => array_values(array_slice(array_filter(array($variant['option1'], $variant['option2'], $variant['option3']), 'is_string'), 0, count($options))),
					'price_cents' => (int)$variant['price_cents'],
					'compare_at_cents' => $variant['compare_at_cents'] === null ? null : (int)$variant['compare_at_cents'],
					'sku' => $variant['sku'],
					'inventory' => (int)$variant['inventory'],
					'weight_grams' => $variant['weight_grams'] === null ? null : (int)$variant['weight_grams'],
				);
			}, $variants),
			'images' => array_map(function($image) use ($base_url){
				return array('url' => $base_url.'/'.$image['path'], 'alt' => $image['alt_text'] ?? '');
			}, PouchImages::forProduct($db, $product['id'])),
			'created_at' => self::time($product['created_at']),
			'updated_at' => self::time($product['updated_at']),
		);
	}

	//Never includes the order's access token, which opens its private page
	public static function order($db, array $order){
		$db->where('order_id', $order['id']);
		$db->orderBy('id', 'asc');
		$items = $db->get('order_items');
		return array(
			'id' => (int)$order['id'],
			'number' => (int)$order['number'],
			'status' => $order['status'],
			'email' => $order['email'],
			'customer_id' => $order['customer_id'] === null ? null : (int)$order['customer_id'],
			'shipping_address' => self::address($order),
			'notes' => $order['notes'],
			'currency' => $order['currency'],
			'subtotal_cents' => (int)$order['subtotal_cents'],
			'discount' => $order['discount_code'] === null ? null : array('code' => $order['discount_code'], 'amount_cents' => (int)$order['discount_cents']),
			'requires_shipping' => (bool)$order['requires_shipping'],
			'shipping' => array('name' => $order['shipping_rate_name'], 'amount_cents' => (int)$order['shipping_cents'], 'weight_grams' => $order['weight_grams'] === null ? null : (int)$order['weight_grams']),
			'tax' => array(
				'name' => $order['tax_name'],
				'rate_bps' => $order['tax_rate_bps'] === null ? null : (int)$order['tax_rate_bps'],
				'amount_cents' => (int)$order['tax_cents'],
				'included_in_prices' => (bool)$order['tax_included'],
			),
			'total_cents' => (int)$order['total_cents'],
			//What a gift card paid; the rest (due_cents) is paid as usual
			'gift_card_cents' => (int)$order['gift_card_cents'],
			'due_cents' => PouchOrders::due($order),
			'refunded_cents' => (int)$order['refunded_cents'],
			'refunds' => array_map(function($refund){
				return array(
					'id' => (int)$refund['id'],
					'amount_cents' => (int)$refund['amount_cents'],
					'method' => $refund['method'],
					'status' => $refund['status'],
					'reference' => $refund['provider_reference'],
					'reason' => $refund['reason'],
					'restocked' => (bool)$refund['restocked'],
					'items' => array_map(function($item){
						return array('order_item_id' => (int)$item['order_item_id'], 'quantity' => (int)$item['quantity']);
					}, $refund['items']),
					'created_at' => self::time($refund['created_at']),
				);
			}, PouchRefunds::forOrder($db, $order['id'])),
			'payment' => array('method' => $order['payment_method'], 'reference' => $order['payment_reference']),
			'tracking' => $order['tracking_number'] === null ? null : array(
				'carrier' => $order['tracking_carrier'],
				'number' => $order['tracking_number'],
				'url' => $order['tracking_url'],
			),
			'items' => array_map(function($item){
				return array(
					'id' => (int)$item['id'],
					'product_id' => $item['product_id'] === null ? null : (int)$item['product_id'],
					'variant_id' => $item['variant_id'] === null ? null : (int)$item['variant_id'],
					'digital' => (bool)$item['is_digital'],
					'name' => $item['name'],
					'variant_name' => $item['variant_name'],
					'sku' => $item['sku'],
					'unit_price_cents' => (int)$item['unit_price_cents'],
					'quantity' => (int)$item['quantity'],
					'line_total_cents' => (int)$item['line_total_cents'],
					//The line's share of the order's discount and tax (null on orders placed before Pouch kept them)
					'discount_cents' => $item['discount_cents'] === null ? null : (int)$item['discount_cents'],
					'tax_cents' => $item['tax_cents'] === null ? null : (int)$item['tax_cents'],
					'tax_rate_bps' => $item['tax_rate_bps'] === null ? null : (int)$item['tax_rate_bps'],
				);
			}, $items),
			'paid_at' => self::time($order['paid_at']),
			'fulfilled_at' => self::time($order['fulfilled_at']),
			'cancelled_at' => self::time($order['cancelled_at']),
			'created_at' => self::time($order['created_at']),
			'updated_at' => self::time($order['updated_at']),
		);
	}

	public static function customer($db, array $customer){
		$db->where('customer_id', $customer['id']);
		$orders = (int)$db->getValue('orders', 'COUNT(*)');
		return array(
			'id' => (int)$customer['id'],
			'email' => $customer['email'],
			'name' => $customer['customer_name'],
			'phone' => $customer['phone'],
			'address' => PouchCustomers::hasAddress($customer) ? self::address($customer) : null,
			'orders_count' => $orders,
			'last_sign_in_at' => self::time($customer['last_sign_in_at']),
			'created_at' => self::time($customer['created_at']),
			'updated_at' => self::time($customer['updated_at']),
		);
	}

	private static function address(array $row){
		return array(
			'name' => $row['customer_name'],
			'phone' => $row['phone'],
			'line1' => $row['address_line1'],
			'line2' => $row['address_line2'],
			'city' => $row['city'],
			'region' => $row['region'],
			'postal_code' => $row['postal_code'],
			'country' => $row['country'],
		);
	}

	//One stock row: a product without variants, or one variant
	public static function stockItem(array $product, ?array $variant){
		return array(
			'product_id' => (int)$product['id'],
			'variant_id' => $variant ? (int)$variant['id'] : null,
			'name' => $product['name'],
			'variant_name' => $variant ? PouchVariants::label($variant) : null,
			'sku' => $variant ? $variant['sku'] : $product['sku'],
			'track_inventory' => (bool)$product['track_inventory'],
			'inventory' => (int)($variant ? $variant['inventory'] : $product['inventory']),
		);
	}

	//A product's tax class as array(id, name), or null for the standard rate
	private static function taxClass($db, $id){
		if($id === null){
			return null;
		}
		$db->where('id', (int)$id);
		$row = $db->getOne('tax_classes', array('id', 'name'));
		return $row ? array('id' => (int)$row['id'], 'name' => $row['name']) : null;
	}

	//API field names for the product form's
	const PRODUCT_FIELDS = array(
		'name' => 'name', 'slug' => 'handle', 'description' => 'description', 'price' => 'price_cents',
		'compare_at' => 'compare_at_cents', 'sku' => 'sku', 'track_inventory' => 'track_inventory',
		'inventory' => 'inventory', 'status' => 'status', 'category_id' => 'category_id',
		'weight_grams' => 'weight_grams', 'tax_class_id' => 'tax_class_id', 'is_digital' => 'digital',
	);

	//Turns an API product body into the admin form's input for
	//PouchCatalog::validateProduct(), starting from $existing (for updates)
	//so that fields left out keep their values. Returns array($input, $errors),
	//with errors for values of the wrong type, keyed by API field name.
	public static function productInput(array $body, ?array $existing){
		$input = $existing === null ? array('status' => 'draft', 'track_inventory' => '1', 'inventory' => '0') : array(
			'name' => $existing['name'],
			'slug' => $existing['slug'],
			'description' => $existing['description'],
			'price' => self::decimal($existing['price_cents']),
			'compare_at' => $existing['compare_at_cents'] === null ? '' : self::decimal($existing['compare_at_cents']),
			'sku' => (string)$existing['sku'],
			'track_inventory' => $existing['track_inventory'] ? '1' : '',
			'inventory' => (string)(int)$existing['inventory'],
			'status' => $existing['status'],
			'category_id' => $existing['category_id'] === null ? '' : (string)$existing['category_id'],
		);
		$errors = array();
		foreach(array_diff(array_keys($body), array_values(self::PRODUCT_FIELDS)) as $unknown){
			$errors[$unknown] = 'This field isn\'t known. Products take: '.implode(', ', self::PRODUCT_FIELDS).'.';
		}
		foreach(array('name' => 'name', 'handle' => 'slug', 'description' => 'description', 'sku' => 'sku', 'status' => 'status') as $field => $form){
			if(array_key_exists($field, $body)){
				if($body[$field] === null && in_array($field, array('description', 'sku', 'handle'), true)){
					$input[$form] = '';
				}elseif(!is_string($body[$field])){
					$errors[$field] = 'Must be a string.';
				}else{
					$input[$form] = $body[$field];
				}
			}
		}
		foreach(array('price_cents' => 'price', 'compare_at_cents' => 'compare_at', 'inventory' => 'inventory', 'category_id' => 'category_id') as $field => $form){
			if(!array_key_exists($field, $body)){
				continue;
			}
			$value = $body[$field];
			if($value === null && in_array($field, array('compare_at_cents', 'category_id'), true)){
				$input[$form] = '';
			}elseif(!is_int($value) || $value < 0 || $value > 99999999){
				$errors[$field] = 'Must be a whole number of 0 or more.';
			}else{
				$input[$form] = $form === 'price' || $form === 'compare_at' ? self::decimal($value) : (string)$value;
			}
		}
		//Checked by validateProduct()
		foreach(array('weight_grams', 'tax_class_id') as $field){
			if(array_key_exists($field, $body)){
				if($body[$field] !== null && !is_int($body[$field])){
					$errors[$field] = 'Must be a whole number or null.';
				}else{
					$input[$field] = $body[$field];
				}
			}
		}
		foreach(array('track_inventory' => 'track_inventory', 'digital' => 'is_digital') as $field => $form){
			if(array_key_exists($field, $body)){
				if(!is_bool($body[$field])){
					$errors[$field] = 'Must be true or false.';
				}else{
					$input[$form] = $body[$field] ? '1' : '';
				}
			}
		}
		return array($input, $errors);
	}

	//Form errors from PouchCatalog::validateProduct(), keyed by API field name
	public static function productErrors(array $errors){
		$out = array();
		foreach($errors as $field => $message){
			$out[self::PRODUCT_FIELDS[$field] ?? $field] = $message;
		}
		return $out;
	}

	//Cents as the "12.34" a form would send
	private static function decimal($cents){
		return intdiv((int)$cents, 100).'.'.str_pad((string)((int)$cents % 100), 2, '0', STR_PAD_LEFT);
	}
}
?>
