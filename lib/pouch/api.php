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

	//Counts a request against the key's limit per minute. Returns array($allowed,
	//$remaining, $seconds until the count starts again). A limit of 0 is no limit.
	public static function hit($db, array $key, $limit, $now = null){
		$now = $now ?? time();
		$minute = intdiv($now, 60);
		$reset = 60 - ($now % 60);
		if((int)$limit <= 0){
			return array(true, null, $reset);
		}
		//rate_count is set first, so it still sees the old rate_minute
		$db->rawQuery('UPDATE api_keys SET rate_count = IF(rate_minute = ?, rate_count + 1, 1), rate_minute = ? WHERE id = ?', array($minute, $minute, (int)$key['id']));
		$db->where('id', (int)$key['id']);
		$count = (int)$db->getValue('api_keys', 'rate_count');
		return array($count <= (int)$limit, max(0, (int)$limit - $count), $reset);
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
			'software' => (bool)$product['is_software'],
			'update_months' => $product['update_months'] === null ? null : (int)$product['update_months'],
			'gift_card' => (bool)$product['is_gift_card'],
			'weight_grams' => $product['weight_grams'] === null ? null : (int)$product['weight_grams'],
			'tax_class' => self::taxClass($db, $product['tax_class_id']),
			'options' => array_map(function($option){ return $option['name']; }, $options),
			'variants' => array_map(function($variant) use ($options){
				return self::variant($variant, count($options));
			}, $variants),
			'images' => array_map(function($image) use ($base_url){
				return self::image($image, $base_url);
			}, PouchImages::forProduct($db, $product['id'])),
			'created_at' => self::time($product['created_at']),
			'updated_at' => self::time($product['updated_at']),
		);
	}

	//$option_count: how many options its product has
	public static function variant(array $variant, $option_count){
		return array(
			'id' => (int)$variant['id'],
			'product_id' => (int)$variant['product_id'],
			'name' => PouchVariants::label($variant),
			'options' => array_values(array_slice(array_filter(array($variant['option1'], $variant['option2'], $variant['option3']), 'is_string'), 0, $option_count)),
			'price_cents' => (int)$variant['price_cents'],
			'compare_at_cents' => $variant['compare_at_cents'] === null ? null : (int)$variant['compare_at_cents'],
			'sku' => $variant['sku'],
			'inventory' => (int)$variant['inventory'],
			'weight_grams' => $variant['weight_grams'] === null ? null : (int)$variant['weight_grams'],
			'image_id' => $variant['image_id'] === null ? null : (int)$variant['image_id'],
		);
	}

	public static function image(array $image, $base_url){
		return array(
			'id' => (int)$image['id'],
			'product_id' => (int)$image['product_id'],
			'url' => $base_url.'/'.$image['path'],
			'alt' => $image['alt_text'] ?? '',
			'position' => (int)$image['position'],
		);
	}

	//Never includes the code, which only POST /gift_cards shows, once.
	//$history adds the card's balance changes, newest first.
	public static function giftCard($db, array $card, $history = false){
		$data = array(
			'id' => (int)$card['id'],
			'last4' => $card['last4'],
			'status' => array('Active' => 'active', 'Used up' => 'used_up', 'Disabled' => 'disabled')[PouchGiftCards::status($card)],
			'currency' => $card['currency'],
			'initial_cents' => (int)$card['initial_cents'],
			'balance_cents' => (int)$card['balance_cents'],
			'email' => $card['email'],
			'note' => $card['note'],
			'source' => $card['source'],
			'order_id' => $card['order_id'] === null ? null : (int)$card['order_id'],
			'disabled_at' => self::time($card['disabled_at']),
			'created_at' => self::time($card['created_at']),
			'updated_at' => self::time($card['updated_at']),
		);
		if($history){
			$data['transactions'] = array_map(function($row){
				return array(
					'kind' => $row['kind'],
					'amount_cents' => (int)$row['amount_cents'],
					'order_id' => $row['order_id'] === null ? null : (int)$row['order_id'],
					'note' => $row['note'],
					'created_at' => self::time($row['created_at']),
				);
			}, PouchGiftCards::history($db, $card['id']));
		}
		return $data;
	}

	//Never includes the order's access token, which opens its private page
	public static function order($db, array $order){
		$db->where('order_id', $order['id']);
		$db->orderBy('id', 'asc');
		$items = $db->get('order_items');
		return array(
			'id' => (int)$order['id'],
			'number' => (int)$order['number'],
			'external_id' => $order['external_id'] ?? null,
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
			//open, won or lost when the customer disputed the payment, otherwise null
			'dispute' => $order['dispute_status'] ?? null,
			'refunds' => array_map(array(self::class, 'refund'), PouchRefunds::forOrder($db, $order['id'])),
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
					'software' => (bool)$item['is_software'],
					'update_months' => $item['update_months'] === null ? null : (int)$item['update_months'],
					'gift_card' => (bool)$item['is_gift_card'],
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
		'is_software' => 'software', 'update_months' => 'update_months',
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
			'is_software' => $existing['is_software'] ? '1' : '',
			'update_months' => $existing['update_months'],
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
		foreach(array('weight_grams', 'tax_class_id', 'update_months') as $field){
			if(array_key_exists($field, $body)){
				if($body[$field] !== null && !is_int($body[$field])){
					$errors[$field] = 'Must be a whole number or null.';
				}else{
					$input[$field] = $body[$field];
				}
			}
		}
		foreach(array('track_inventory' => 'track_inventory', 'digital' => 'is_digital', 'software' => 'is_software') as $field => $form){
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

	//A row from PouchRefunds::forOrder()
	public static function refund(array $refund){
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
	}

	public static function category($db, array $category, $base_url){
		$db->where('category_id', (int)$category['id']);
		return array(
			'id' => (int)$category['id'],
			'name' => $category['name'],
			'handle' => $category['slug'],
			'description' => $category['description'],
			'position' => (int)$category['position'],
			'url' => $base_url.'/category/'.rawurlencode($category['slug']),
			'products_count' => (int)$db->getValue('products', 'COUNT(*)'),
			'created_at' => self::time($category['created_at']),
			'updated_at' => self::time($category['updated_at']),
		);
	}

	public static function discount(array $discount){
		return array(
			'id' => (int)$discount['id'],
			'code' => $discount['code'],
			'kind' => $discount['kind'],
			//Hundredths of a percent: 1500 is 15% (percent discounts only)
			'percent_bps' => $discount['kind'] === 'percent' ? (int)$discount['value'] : null,
			'amount_cents' => $discount['kind'] === 'fixed' ? (int)$discount['value'] : null,
			'min_subtotal_cents' => $discount['min_subtotal_cents'] === null ? null : (int)$discount['min_subtotal_cents'],
			'starts_on' => $discount['starts_at'] === null ? null : substr($discount['starts_at'], 0, 10),
			'ends_on' => $discount['ends_at'] === null ? null : substr($discount['ends_at'], 0, 10),
			'usage_limit' => $discount['usage_limit'] === null ? null : (int)$discount['usage_limit'],
			'used_count' => (int)$discount['used_count'],
			'once_per_customer' => (bool)$discount['once_per_customer'],
			'active' => (bool)$discount['active'],
			'created_at' => self::time($discount['created_at']),
			'updated_at' => self::time($discount['updated_at']),
		);
	}

	//A request from PouchReturns::find(), with its order's number
	public static function returnRequest($db, array $request){
		$db->where('id', (int)$request['order_id']);
		return array(
			'id' => (int)$request['id'],
			'order_id' => (int)$request['order_id'],
			'order_number' => (string)$db->getValue('orders', 'number'),
			'status' => $request['status'],
			'refund_to' => $request['refund_to'],
			'reason' => $request['reason'],
			'response' => $request['response'],
			'refund_id' => $request['refund_id'] === null ? null : (int)$request['refund_id'],
			'exchange_order_id' => ($request['exchange_order_id'] ?? null) === null ? null : (int)$request['exchange_order_id'],
			'exchange_refund_cents' => (int)($request['exchange_refund_cents'] ?? 0),
			'items' => array_map(function($item){
				return array('order_item_id' => (int)$item['order_item_id'], 'name' => $item['name'], 'variant_name' => $item['variant_name'], 'quantity' => (int)$item['quantity'],
					'exchange_variant_id' => ($item['exchange_variant_id'] ?? null) === null ? null : (int)$item['exchange_variant_id']);
			}, $request['items']),
			'decided_at' => self::time($request['decided_at']),
			'created_at' => self::time($request['created_at']),
			'updated_at' => self::time($request['updated_at']),
		);
	}

	public static function review(array $review){
		return array(
			'id' => (int)$review['id'],
			'product_id' => (int)$review['product_id'],
			'product_name' => $review['product_name'] ?? null,
			'order_id' => $review['order_id'] === null ? null : (int)$review['order_id'],
			'status' => $review['status'],
			'rating' => (int)$review['rating'],
			'title' => $review['title'],
			'body' => $review['body'],
			'name' => $review['name'],
			'email' => $review['email'],
			'reply' => $review['reply'],
			'replied_at' => self::time($review['replied_at']),
			'approved_at' => self::time($review['approved_at']),
			'created_at' => self::time($review['created_at']),
			'updated_at' => self::time($review['updated_at']),
		);
	}

	//Checks $body has only $fields and that each has the right type, for a
	//create or update. $types maps a field to string, int, bool or date, with
	//a trailing ? when null is allowed. Returns errors keyed by field.
	public static function checkTypes(array $body, array $types){
		$errors = array();
		foreach($body as $field => $value){
			if(!isset($types[$field])){
				$errors[$field] = 'This field isn\'t known. Send: '.implode(', ', array_keys($types)).'.';
				continue;
			}
			$type = rtrim($types[$field], '?');
			if($value === null){
				if(substr($types[$field], -1) !== '?'){
					$errors[$field] = 'Can\'t be null.';
				}
				continue;
			}
			$ok = array(
				'string' => is_string($value),
				'int' => is_int($value) && $value >= 0 && $value <= 99999999,
				'bool' => is_bool($value),
				'date' => is_string($value),
				'list' => is_array($value) && array_is_list($value),
				'object' => is_array($value) && ($value === array() || !array_is_list($value)),
			)[$type];
			if(!$ok){
				$errors[$field] = array('string' => 'Must be a string.', 'int' => 'Must be a whole number of 0 or more.', 'bool' => 'Must be true or false.', 'date' => 'Must be a date, such as 2026-12-31.', 'list' => 'Must be a list.', 'object' => 'Must be an object.')[$type];
			}
		}
		return $errors;
	}

	const CATEGORY_TYPES = array('name' => 'string', 'handle' => 'string?', 'description' => 'string?', 'position' => 'int');

	//An API category body as the admin form's input, starting from $existing.
	//Returns array($input, $errors).
	public static function categoryInput(array $body, ?array $existing){
		$errors = self::checkTypes($body, self::CATEGORY_TYPES);
		$input = $existing === null ? array() : array('name' => $existing['name'], 'slug' => $existing['slug'], 'description' => (string)$existing['description'], 'position' => (string)$existing['position']);
		foreach(array('name' => 'name', 'handle' => 'slug', 'description' => 'description', 'position' => 'position') as $field => $form){
			if(array_key_exists($field, $body) && !isset($errors[$field])){
				$input[$form] = $body[$field] === null ? '' : (string)$body[$field];
			}
		}
		return array($input, $errors);
	}

	const DISCOUNT_TYPES = array(
		'code' => 'string', 'kind' => 'string', 'percent_bps' => 'int?', 'amount_cents' => 'int?', 'min_subtotal_cents' => 'int?',
		'starts_on' => 'date?', 'ends_on' => 'date?', 'usage_limit' => 'int?', 'once_per_customer' => 'bool', 'active' => 'bool',
	);

	//An API discount body as the admin form's input, starting from $existing.
	//Returns array($input, $errors).
	public static function discountInput(array $body, ?array $existing){
		$errors = self::checkTypes($body, self::DISCOUNT_TYPES);
		$input = $existing === null ? array('active' => '1') : array(
			'code' => $existing['code'],
			'kind' => $existing['kind'],
			'percent' => $existing['kind'] === 'percent' ? self::decimal($existing['value']) : '',
			'amount' => $existing['kind'] === 'fixed' ? self::decimal($existing['value']) : '',
			'min_subtotal' => $existing['min_subtotal_cents'] === null ? '' : self::decimal($existing['min_subtotal_cents']),
			'starts_on' => $existing['starts_at'] === null ? '' : substr($existing['starts_at'], 0, 10),
			'ends_on' => $existing['ends_at'] === null ? '' : substr($existing['ends_at'], 0, 10),
			'usage_limit' => $existing['usage_limit'] === null ? '' : (string)$existing['usage_limit'],
			'once_per_customer' => $existing['once_per_customer'] ? '1' : '',
			'active' => $existing['active'] ? '1' : '',
		);
		$map = array('code' => 'code', 'kind' => 'kind', 'percent_bps' => 'percent', 'amount_cents' => 'amount', 'min_subtotal_cents' => 'min_subtotal',
			'starts_on' => 'starts_on', 'ends_on' => 'ends_on', 'usage_limit' => 'usage_limit', 'once_per_customer' => 'once_per_customer', 'active' => 'active');
		foreach($map as $field => $form){
			if(!array_key_exists($field, $body) || isset($errors[$field])){
				continue;
			}
			$value = $body[$field];
			if($value === null){
				$input[$form] = '';
			}elseif(is_bool($value)){
				$input[$form] = $value ? '1' : '';
			}elseif(in_array($field, array('percent_bps', 'amount_cents', 'min_subtotal_cents'), true)){
				$input[$form] = self::decimal($value);
			}else{
				$input[$form] = (string)$value;
			}
		}
		return array($input, $errors);
	}

	//Form errors from PouchDiscounts::validate(), keyed by API field name
	public static function discountErrors(array $errors){
		$names = array('percent' => 'percent_bps', 'amount' => 'amount_cents', 'min_subtotal' => 'min_subtotal_cents');
		$out = array();
		foreach($errors as $field => $message){
			$out[$names[$field] ?? $field] = $message;
		}
		return $out;
	}

	const REFUND_TYPES = array('amount_cents' => 'int', 'to' => 'string', 'items' => 'list', 'reason' => 'string?', 'restock' => 'bool', 'notify_customer' => 'bool', 'return_id' => 'int?');

	//An API refund body as the refund form's input. Returns array($input, $errors).
	public static function refundInput(array $body){
		$types = self::REFUND_TYPES;
		$types['items'] = 'string?';
		$items = $body['items'] ?? null;
		unset($body['items']);
		$errors = self::checkTypes($body, $types);
		$input = array(
			'amount' => self::decimal($body['amount_cents'] ?? 0),
			'to' => $body['to'] ?? 'original',
			'reason' => $body['reason'] ?? '',
			'restock' => !empty($body['restock']) ? '1' : '',
			'notify' => ($body['notify_customer'] ?? true) ? '1' : '',
			'quantity' => array(),
		);
		if(isset($body['to']) && !isset($errors['to']) && !in_array($body['to'], array('original', PouchRefunds::STORE_CREDIT), true)){
			$errors['to'] = 'Must be original or store_credit.';
		}
		if($items !== null){
			if(!is_array($items) || !array_is_list($items)){
				$errors['items'] = 'Must be a list of {"order_item_id": 1, "quantity": 1}.';
			}else{
				foreach($items as $item){
					if(!is_array($item) || !is_int($item['order_item_id'] ?? null) || !is_int($item['quantity'] ?? null) || $item['quantity'] < 0){
						$errors['items'] = 'Must be a list of {"order_item_id": 1, "quantity": 1}.';
						break;
					}
					$input['quantity'][$item['order_item_id']] = (string)$item['quantity'];
				}
			}
		}
		return array($input, $errors);
	}

	const VARIANT_TYPES = array('price_cents' => 'int', 'compare_at_cents' => 'int?', 'sku' => 'string?', 'inventory' => 'int', 'weight_grams' => 'int?', 'image_id' => 'int?');

	//An API variant body, checked with PouchVariants::validateVariants() from
	//$variant's current values. Returns array($changes, $errors), errors keyed
	//by API field name. $changes has inventory only when it was sent.
	public static function variantInput($db, array $body, array $variant){
		$errors = self::checkTypes($body, self::VARIANT_TYPES);
		$row = array(
			'price' => self::decimal(is_int($body['price_cents'] ?? null) && !isset($errors['price_cents']) ? $body['price_cents'] : $variant['price_cents']),
			'compare_at' => array_key_exists('compare_at_cents', $body) ? (is_int($body['compare_at_cents']) && !isset($errors['compare_at_cents']) ? self::decimal($body['compare_at_cents']) : '') : ($variant['compare_at_cents'] === null ? '' : self::decimal($variant['compare_at_cents'])),
			'sku' => array_key_exists('sku', $body) ? (is_string($body['sku']) ? $body['sku'] : '') : (string)$variant['sku'],
			'inventory' => (string)(is_int($body['inventory'] ?? null) && !isset($errors['inventory']) ? $body['inventory'] : (int)$variant['inventory']),
			'image_id' => array_key_exists('image_id', $body) ? (is_int($body['image_id']) ? (string)$body['image_id'] : '') : (string)$variant['image_id'],
		);
		if(array_key_exists('weight_grams', $body)){
			$row['weight'] = is_int($body['weight_grams']) ? (string)$body['weight_grams'] : '';
		}
		list($clean, $form_errors) = PouchVariants::validateVariants($db, array($variant), array('variants' => array((int)$variant['id'] => $row)), $variant['product_id'], 'g');
		$names = array('price' => 'price_cents', 'compare_at' => 'compare_at_cents', 'sku' => 'sku', 'inventory' => 'inventory', 'weight' => 'weight_grams');
		foreach($form_errors as $key => $message){
			$field = substr($key, strlen('variant_'.(int)$variant['id'].'_'));
			$errors[$names[$field] ?? $field] = $errors[$names[$field] ?? $field] ?? $message;
		}
		$changes = $clean[(int)$variant['id']] ?? array();
		//validateVariants() only compares a product's variants with each other when they're all sent
		if(!isset($errors['sku']) && ($changes['sku'] ?? null) !== null){
			$db->where('sku', $changes['sku']);
			$db->where('id', (int)$variant['id'], '!=');
			if((int)$db->getValue('product_variants', 'COUNT(*)') > 0){
				$errors['sku'] = 'Another product or variant already uses the SKU '.$changes['sku'].'.';
			}
		}
		if(is_int($body['image_id'] ?? null) && ($changes['image_id'] ?? null) !== $body['image_id']){
			$errors['image_id'] = 'Must be the id of one of this product\'s images, or null.';
		}
		if(!array_key_exists('inventory', $body)){
			unset($changes['inventory']);
		}
		return array($changes, $errors);
	}

	//A product body's "options" ([{"name": "Size", "values": ["S", "M"]}]) as the
	//product form's input for PouchVariants::validateOptions(). Returns array($input, $error).
	public static function optionsInput($options){
		$shape = 'Must be a list of up to '.PouchVariants::MAX_OPTIONS.' options, such as [{"name": "Size", "values": ["S", "M"]}].';
		if(!is_array($options) || !array_is_list($options) || count($options) > PouchVariants::MAX_OPTIONS){
			return array(array(), $shape);
		}
		$input = array('option_name' => array(), 'option_values' => array());
		foreach($options as $i => $option){
			if(!is_array($option) || !is_string($option['name'] ?? null) || !is_array($option['values'] ?? null) || !array_is_list($option['values']) || count(array_diff(array_keys($option), array('name', 'values'))) > 0){
				return array(array(), $shape);
			}
			foreach($option['values'] as $value){
				if(!is_string($value)){
					return array(array(), $shape);
				}
				if(strpos($value, ',') !== false){
					return array(array(), 'Choices can\'t contain commas ("'.$value.'").');
				}
			}
			$input['option_name'][$i] = $option['name'];
			$input['option_values'][$i] = implode(',', $option['values']);
		}
		return array($input, null);
	}

	const GIFT_CARD_TYPES = array('amount_cents' => 'int', 'email' => 'string?', 'note' => 'string?', 'notify_customer' => 'bool');

	//An API gift card body as the issue form's input. Returns array($clean, $errors, $notify).
	public static function giftCardInput(array $body, $currency){
		$errors = self::checkTypes($body, self::GIFT_CARD_TYPES);
		if(!array_key_exists('amount_cents', $body)){
			$errors['amount_cents'] = 'Required.';
		}
		list($clean, $form_errors) = PouchGiftCards::validate(array(
			'amount' => self::decimal(is_int($body['amount_cents'] ?? null) ? $body['amount_cents'] : 0),
			'email' => is_string($body['email'] ?? null) ? $body['email'] : '',
			'note' => is_string($body['note'] ?? null) ? $body['note'] : '',
		), $currency);
		foreach($form_errors as $field => $message){
			$field = $field === 'amount' ? 'amount_cents' : $field;
			$errors[$field] = $errors[$field] ?? $message;
		}
		$notify = ($body['notify_customer'] ?? true) === true && $clean['email'] !== '';
		return array($clean, $errors, $notify);
	}

	//Cents as the "12.34" a form would send
	private static function decimal($cents){
		return intdiv((int)$cents, 100).'.'.str_pad((string)((int)$cents % 100), 2, '0', STR_PAD_LEFT);
	}
}
?>
