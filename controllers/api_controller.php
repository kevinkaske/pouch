<?php
//The JSON API at /api/v1 (see docs/API.md). Requests carry an API key in
//"Authorization: Bearer ..." instead of a session, so the path is sessionless
//and has no CSRF token. Read keys can only GET.
class ApiController extends ApplicationController{
	public $csrf_exempt_actions = array('index', 'products', 'product', 'inventory', 'orders', 'order', 'fulfill', 'refunds', 'customers', 'customer',
		'categories', 'category', 'discounts', 'discount', 'returns', 'return_request', 'reviews', 'review', 'variant', 'product_images', 'image',
		'gift_cards', 'gift_card');
	private $key;

	function __construct($controller, $action, $id) {
		parent::__construct($controller, $action, $id);
		$this->layout = 'none';
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');

		$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
		$this->key = PouchApiKeys::authenticate($this->db, $header);
		if($this->key === null){
			header('WWW-Authenticate: Bearer realm="Pouch API"');
			$this->error(401, 'unauthorized', 'Send a valid API key in the Authorization header, as "Authorization: Bearer pouch_...". Store owners make keys in Admin → API.');
		}
		list($allowed, $remaining, $reset) = PouchApiKeys::hit($this->db, $this->key, $this->config['api_rate_limit'] ?? 120);
		if($remaining !== null){
			header('X-RateLimit-Limit: '.(int)$this->config['api_rate_limit']);
			header('X-RateLimit-Remaining: '.$remaining);
			header('X-RateLimit-Reset: '.$reset);
		}
		if(!$allowed){
			header('Retry-After: '.$reset);
			$this->error(429, 'rate_limited', 'This key made too many requests. Try again in '.$reset.' '.($reset === 1 ? 'second' : 'seconds').'.');
		}
		if(!$this->reading() && $this->key['access'] !== 'write'){
			$this->error(403, 'read_only', 'This API key is read only. Use a read and write key to make changes.');
		}
	}

	//GET /api/v1: checks a key works
	function index(){
		$this->allow('GET');
		$this->json(array(
			'api_version' => PouchApi::VERSION,
			'store' => array('name' => $this->settings['store_name'], 'currency' => $this->settings['currency'], 'url' => appUrl('/')),
			'key' => array('name' => $this->key['name'], 'access' => $this->key['access']),
		));
	}

	//GET /api/v1/products: list, with ?status, ?category_id, ?updated_since
	//POST /api/v1/products: add a product (without options)
	function products(){
		$this->allow('GET', 'POST');
		if(!$this->reading()){
			$this->createProduct();
		}
		$status = $this->query_string['status'] ?? null;
		if($status !== null){
			if(!isset(PouchCatalog::PRODUCT_STATUSES[$status])){
				$this->error(400, 'invalid_filter', 'status must be draft, active or archived.');
			}
			$this->db->where('status', $status);
		}
		if(isset($this->query_string['category_id'])){
			$this->db->where('category_id', (int)$this->query_string['category_id']);
		}
		$this->whereSince('updated_at', 'updated_since');
		$this->db->orderBy('id', 'asc');
		$this->listOf('products', function($row){
			return PouchApi::product($this->db, $row, $this->baseUrl());
		});
	}

	//GET /api/v1/products/{id}
	//PATCH (or POST) /api/v1/products/{id}: change fields; ones left out keep their value
	function product(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST');
		$product = $this->find('products', 'product');
		if(!$this->reading()){
			$this->updateProduct($product);
		}
		$this->json(array('data' => PouchApi::product($this->db, $product, $this->baseUrl())));
	}

	//GET /api/v1/inventory: stock for each product without variants and each variant, with ?sku
	//POST /api/v1/inventory: set ("quantity") or change ("adjust") one item's stock
	function inventory(){
		$this->allow('GET', 'POST');
		if(!$this->reading()){
			$this->changeStock();
		}
		$items = 'SELECT p.id AS product_id, NULL AS variant_id, p.sku FROM products p
				WHERE NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id)
			UNION ALL SELECT v.product_id, v.id, v.sku FROM product_variants v';
		$params = array();
		$where = '';
		if(isset($this->query_string['sku'])){
			$where = ' WHERE i.sku = ?';
			$params[] = (string)$this->query_string['sku'];
		}
		//MysqliDb refuses an empty parameter list
		$params = count($params) > 0 ? $params : null;
		list($page, $per_page) = PouchApi::paging($this->query_string);
		$total = (int)$this->db->rawQueryValue('SELECT COUNT(*) FROM ('.$items.') i'.$where.' LIMIT 1', $params);
		$rows = $this->db->rawQuery('SELECT i.product_id, i.variant_id FROM ('.$items.') i'.$where.' ORDER BY i.product_id, i.variant_id LIMIT '.(($page - 1) * $per_page).', '.$per_page, $params);
		$data = array();
		foreach($rows as $row){
			list($product, $variant) = $this->stockRow((int)$row['product_id'], $row['variant_id'] === null ? null : (int)$row['variant_id']);
			if($product){
				$data[] = PouchApi::stockItem($product, $variant);
			}
		}
		$this->json(array('data' => $data, 'meta' => PouchApi::meta($page, $per_page, $total)));
	}

	//GET /api/v1/orders: newest first, with ?status, ?email, ?customer_id, ?number,
	//?external_id, ?created_since and ?updated_since
	//POST /api/v1/orders: make an order, such as a sale in a shop or on a marketplace
	function orders(){
		$this->allow('GET', 'POST');
		if(!$this->reading()){
			$this->createOrder();
		}
		$status = $this->query_string['status'] ?? null;
		if($status !== null){
			if(!isset(PouchOrders::STATUSES[$status])){
				$this->error(400, 'invalid_filter', 'status must be pending, paid, fulfilled or cancelled.');
			}
			$this->db->where('status', $status);
		}
		foreach(array('email' => 'email', 'customer_id' => 'customer_id', 'number' => 'number', 'external_id' => 'external_id') as $param => $column){
			if(isset($this->query_string[$param])){
				$this->db->where($column, (string)$this->query_string[$param]);
			}
		}
		$this->whereSince('created_at', 'created_since');
		$this->whereSince('updated_at', 'updated_since');
		$this->db->orderBy('id', 'desc');
		$this->listOf('orders', function($row){
			return PouchApi::order($this->db, $row);
		});
	}

	//GET /api/v1/orders/{id}
	function order(){
		$this->allow('GET');
		$this->json(array('data' => PouchApi::order($this->db, $this->find('orders', 'order'))));
	}

	//POST /api/v1/orders/{id}/fulfill with optional tracking_carrier,
	//tracking_number, tracking_url and notify_customer (default true)
	function fulfill(){
		$this->allow('POST');
		$order = $this->find('orders', 'order');
		$body = $this->body();
		$notify = $body['notify_customer'] ?? true;
		if(!is_bool($notify)){
			$this->error(422, 'invalid', 'Some fields need fixing.', array('notify_customer' => 'Must be true or false.'));
		}
		list($tracking, $errors) = PouchOrders::validateTracking(array_map(function($v){ return is_string($v) ? $v : ''; }, $body));
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		if(!PouchOrders::changeStatus($this->db, $order, 'fulfilled', null, $tracking, 'Marked as fulfilled through the API ('.$this->key['name'].').')){
			$this->error(409, 'invalid_status', 'Order '.$order['number'].' is '.strtolower(PouchOrders::label($order['status'])).', so it can\'t be fulfilled. Only paid orders can.');
		}
		if($notify){
			$this->notify('orderShipped', $order['id']);
		}
		$this->db->where('id', $order['id']);
		$this->json(array('data' => PouchApi::order($this->db, $this->db->getOne('orders'))));
	}

	//GET /api/v1/orders/{id}/refunds
	//POST /api/v1/orders/{id}/refunds: amount_cents, to (original or store_credit),
	//items, reason, restock, notify_customer (default true) and return_id
	function refunds(){
		$this->allow('GET', 'POST');
		$order = $this->find('orders', 'order');
		if(!$this->reading()){
			$this->createRefund($order);
		}
		$this->json(array('data' => array_map(array('PouchApi', 'refund'), PouchRefunds::forOrder($this->db, $order['id']))));
	}

	//GET /api/v1/categories, in the store's order
	//POST /api/v1/categories: name, handle, description and position
	function categories(){
		$this->allow('GET', 'POST');
		if(!$this->reading()){
			list($input, $errors) = PouchApi::categoryInput($this->body(), null);
			$this->saveCategory($input, $errors, null);
		}
		$this->db->orderBy('position', 'asc');
		$this->db->orderBy('name', 'asc');
		$this->listOf('categories', function($row){
			return PouchApi::category($this->db, $row, $this->baseUrl());
		});
	}

	//GET, PATCH or DELETE /api/v1/categories/{id}. Deleting keeps its
	//products, without a category.
	function category(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST', 'DELETE');
		$category = $this->find('categories', 'category');
		if($this->method() === 'DELETE'){
			$this->db->where('id', $category['id']);
			$this->db->delete('categories');
			$this->halt(204);
		}
		if(!$this->reading()){
			list($input, $errors) = PouchApi::categoryInput($this->body(), $category);
			$this->saveCategory($input, $errors, $category);
		}
		$this->json(array('data' => PouchApi::category($this->db, $category, $this->baseUrl())));
	}

	//GET /api/v1/discounts, newest first, with ?code and ?active
	//POST /api/v1/discounts: see docs/API.md
	function discounts(){
		$this->allow('GET', 'POST');
		if(!$this->reading()){
			list($input, $errors) = PouchApi::discountInput($this->body(), null);
			$this->saveDiscount($input, $errors, null);
		}
		if(isset($this->query_string['code'])){
			$this->db->where('code', PouchDiscounts::normalize($this->query_string['code']));
		}
		if(isset($this->query_string['active'])){
			$this->db->where('active', in_array($this->query_string['active'], array('true', '1'), true) ? 1 : 0);
		}
		$this->db->orderBy('id', 'desc');
		$this->listOf('discounts', function($row){
			return PouchApi::discount($row);
		});
	}

	//GET, PATCH or DELETE /api/v1/discounts/{id}. Orders keep the code they used.
	function discount(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST', 'DELETE');
		$discount = $this->find('discounts', 'discount');
		if($this->method() === 'DELETE'){
			$this->db->where('id', $discount['id']);
			$this->db->delete('discounts');
			$this->halt(204);
		}
		if(!$this->reading()){
			list($input, $errors) = PouchApi::discountInput($this->body(), $discount);
			$this->saveDiscount($input, $errors, $discount);
		}
		$this->json(array('data' => PouchApi::discount($discount)));
	}

	//GET /api/v1/returns: return requests, newest first, with ?status and ?order_id
	function returns(){
		$this->allow('GET');
		$status = $this->query_string['status'] ?? null;
		if($status !== null){
			if(!isset(PouchReturns::STATUSES[$status])){
				$this->error(400, 'invalid_filter', 'status must be '.implode(', ', array_keys(PouchReturns::STATUSES)).'.');
			}
			$this->db->where('status', $status);
		}
		if(isset($this->query_string['order_id'])){
			$this->db->where('order_id', (int)$this->query_string['order_id']);
		}
		$this->whereSince('updated_at', 'updated_since');
		$this->db->orderBy('id', 'desc');
		$this->listOf('return_requests', function($row){
			$row['items'] = PouchReturns::items($this->db, $row['id']);
			return PouchApi::returnRequest($this->db, $row);
		});
	}

	//GET /api/v1/reviews, with optional status, product_id and updated_since
	function reviews(){
		$this->allow('GET');
		$status = $this->query_string['status'] ?? null;
		if($status !== null){
			if(!isset(PouchReviews::STATUSES[$status])){
				$this->error(400, 'invalid_filter', 'status must be '.implode(', ', array_keys(PouchReviews::STATUSES)).'.');
			}
			$this->db->where('r.status', $status);
		}
		if(isset($this->query_string['product_id'])){
			$this->db->where('r.product_id', (int)$this->query_string['product_id']);
		}
		$this->whereSince('r.updated_at', 'updated_since');
		$this->db->join('products p', 'p.id = r.product_id');
		$this->db->orderBy('r.id', 'desc');
		$this->listOf('reviews r', function($row){
			return PouchApi::review($row);
		}, array('r.*', 'p.name AS product_name'));
	}

	//GET /api/v1/reviews/{id}
	//POST (or PATCH) /api/v1/reviews/{id} with status (approved or rejected)
	//and/or reply (the store's public reply; empty or null removes it)
	//DELETE /api/v1/reviews/{id}
	function review(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST', 'DELETE');
		$this->find('reviews', 'review');
		$review = PouchReviews::find($this->db, (int)$this->id);
		if($this->method() === 'DELETE'){
			PouchReviews::delete($this->db, $review);
			$this->halt(204);
		}
		if(!$this->reading()){
			$body = $this->body();
			$errors = PouchApi::checkTypes($body, array('status' => 'string', 'reply' => 'string?'));
			if(isset($body['status']) && !isset($errors['status']) && !in_array($body['status'], array('approved', 'rejected'), true)){
				$errors['status'] = 'Must be approved or rejected.';
			}
			if(array_key_exists('reply', $body) && !isset($errors['reply']) && PouchText::length((string)$body['reply']) > PouchReviews::MAX_REPLY){
				$errors['reply'] = 'Keep the reply to '.number_format(PouchReviews::MAX_REPLY).' characters or fewer.';
			}
			if(count($errors) > 0){
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
			if(isset($body['status'])){
				PouchReviews::moderate($this->db, $review, $body['status']);
			}
			if(array_key_exists('reply', $body)){
				PouchReviews::reply($this->db, $review, (string)$body['reply']);
			}
			$review = PouchReviews::find($this->db, $review['id']);
		}
		$this->json(array('data' => PouchApi::review($review)));
	}

	//GET /api/v1/returns/{id}
	//POST (or PATCH) /api/v1/returns/{id} with status (approved or declined),
	//response (the message to the customer) and notify_customer (default true)
	function return_request(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST');
		$this->find('return_requests', 'return request');
		$request = PouchReturns::find($this->db, (int)$this->id);
		if(!$this->reading()){
			$body = $this->body();
			$errors = PouchApi::checkTypes($body, array('status' => 'string', 'response' => 'string?', 'notify_customer' => 'bool'));
			$status = $body['status'] ?? null;
			if(!isset($errors['status']) && !in_array($status, array('approved', 'declined'), true)){
				$errors['status'] = 'Must be approved or declined.';
			}
			$response = PouchText::input($body['response'] ?? '');
			if(!isset($errors['response']) && PouchText::length($response) > 500){
				$errors['response'] = 'Keep the message to the customer to 500 characters or fewer.';
			}
			if(count($errors) > 0){
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
			if($status === 'approved' && $request['refund_to'] === PouchReturns::EXCHANGE && $request['status'] === 'requested'){
				$error = PouchExchanges::approve($this->db, $request, $response, null, $this->settings);
				if($error !== null){
					$this->error(409, 'exchange_failed', $error);
				}
			}elseif(!PouchReturns::decide($this->db, $request, $status, $response, null)){
				$this->error(409, 'invalid_status', 'This return request is '.$request['status'].', so it can\'t be '.$status.'. Only requests waiting on the store can.');
			}
			if($body['notify_customer'] ?? true){
				$this->notify('returnDecided', $request['id']);
			}
			$request = PouchReturns::find($this->db, $request['id']);
		}
		$this->json(array('data' => PouchApi::returnRequest($this->db, $request)));
	}

	//GET /api/v1/variants/{id}
	//PATCH (or POST) /api/v1/variants/{id}: price_cents, compare_at_cents, sku,
	//inventory, weight_grams and image_id; ones left out keep their value
	function variant(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST');
		$variant = $this->find('product_variants', 'variant');
		$this->db->where('id', $variant['product_id']);
		$product = $this->db->getOne('products');
		if(!$this->reading()){
			list($changes, $errors) = PouchApi::variantInput($this->db, $this->body(), $variant);
			if(isset($changes['inventory']) && !$product['track_inventory'] && $changes['inventory'] !== (int)$variant['inventory']){
				$errors['inventory'] = 'This product doesn\'t track stock. Turn on stock tracking for it first.';
			}
			if(count($errors) > 0){
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
			if(isset($changes['inventory'])){
				if($changes['inventory'] !== (int)$variant['inventory']){
					list(, $error) = PouchInventory::change($this->db, $product, $variant, $changes['inventory'], null, 'api');
					if($error !== null){
						$this->error(422, 'invalid', 'Some fields need fixing.', array('inventory' => $error));
					}
				}
				unset($changes['inventory']);
			}
			$this->transaction(function($db) use ($changes, $variant){
				$now = date('Y-m-d H:i:s');
				$db->where('id', $variant['id']);
				$db->update('product_variants', $changes + array('updated_at' => $now));
				PouchVariants::syncProduct($db, $variant['product_id']);
				$db->where('id', $variant['product_id']);
				$db->update('products', array('updated_at' => $now));
			});
			$this->db->where('id', $variant['id']);
			$variant = $this->db->getOne('product_variants');
		}
		$this->json(array('data' => PouchApi::variant($variant, count(PouchVariants::options($product)))));
	}

	//GET /api/v1/products/{id}/images, in order
	//POST /api/v1/products/{id}/images: the image as the body (Content-Type
	//image/jpeg, png, gif or webp, with ?alt=), or a form upload of "image" and "alt"
	function product_images(){
		$this->allow('GET', 'POST');
		$product = $this->find('products', 'product');
		if(!$this->reading()){
			$this->addImage($product);
		}
		$this->json(array('data' => array_map(function($image){
			return PouchApi::image($image, $this->baseUrl());
		}, PouchImages::forProduct($this->db, $product['id']))));
	}

	//GET /api/v1/images/{id}
	//PATCH (or POST) /api/v1/images/{id}: alt, and position (0 is first)
	//DELETE /api/v1/images/{id}
	function image(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST', 'DELETE');
		$image = $this->find('product_images', 'image');
		if($this->method() === 'DELETE'){
			PouchImages::remove($this->db, $image, PouchImages::files($this->config));
			$this->touchProduct($image['product_id']);
			$this->halt(204, '');
		}
		if(!$this->reading()){
			$body = $this->body();
			$errors = PouchApi::checkTypes($body, array('alt' => 'string?', 'position' => 'int'));
			if(count($errors) > 0){
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
			if(array_key_exists('alt', $body)){
				PouchImages::saveAltText($this->db, $image['product_id'], array($image['id'] => (string)$body['alt']));
			}
			if(isset($body['position'])){
				PouchImages::moveTo($this->db, $image, $body['position']);
			}
			$this->touchProduct($image['product_id']);
			$this->db->where('id', $image['id']);
			$image = $this->db->getOne('product_images');
		}
		$this->json(array('data' => PouchApi::image($image, $this->baseUrl())));
	}

	//GET /api/v1/gift_cards: newest first, with ?email, ?status (active,
	//used_up or disabled), ?code (a card's full code) and ?updated_since
	//POST /api/v1/gift_cards: issue one with amount_cents, email, note and
	//notify_customer (default true: emails the code when there's an email)
	function gift_cards(){
		$this->allow('GET', 'POST');
		if(!$this->reading()){
			list($clean, $errors, $notify) = PouchApi::giftCardInput($this->body(), $this->settings['currency']);
			if(count($errors) > 0){
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
			list($id, $code) = PouchGiftCards::issue($this->db, $clean['amount_cents'], $this->settings['currency'], $clean['email'], $clean['note'] !== '' ? $clean['note'] : 'Issued through the API ('.$this->key['name'].').', 'api', null);
			if($notify){
				$this->notify('giftCardIssued', $id, $code);
			}
			//The code is only ever shown here
			$this->json(array('data' => PouchApi::giftCard($this->db, PouchGiftCards::findById($this->db, $id), true) + array('code' => $code)), 201);
		}
		if(isset($this->query_string['code'])){
			$card = PouchGiftCards::find($this->db, (string)$this->query_string['code']);
			$this->db->where('id', $card ? (int)$card['id'] : 0);
		}
		if(isset($this->query_string['email'])){
			$this->db->where('email', trim((string)$this->query_string['email']));
		}
		$status = $this->query_string['status'] ?? null;
		if($status !== null){
			if($status === 'disabled'){
				$this->db->where('disabled_at', null, 'IS NOT');
			}elseif($status === 'active' || $status === 'used_up'){
				$this->db->where('disabled_at', null, 'IS');
				$this->db->where('balance_cents', 0, $status === 'active' ? '>' : '<=');
			}else{
				$this->error(400, 'invalid_filter', 'status must be active, used_up or disabled.');
			}
		}
		$this->whereSince('updated_at', 'updated_since');
		$this->db->orderBy('id', 'desc');
		$this->listOf('gift_cards', function($row){
			return PouchApi::giftCard($this->db, $row);
		});
	}

	//GET /api/v1/gift_cards/{id}, with its balance changes
	//PATCH (or POST) /api/v1/gift_cards/{id}: disabled (true or false), or
	//adjust_cents (such as 500 or -500) with a note
	function gift_card(){
		$this->allow('GET', 'PATCH', 'PUT', 'POST');
		$card = $this->find('gift_cards', 'gift card');
		if(!$this->reading()){
			$body = $this->body();
			$errors = PouchApi::checkTypes(array_diff_key($body, array('adjust_cents' => 1)), array('disabled' => 'bool', 'note' => 'string?'));
			$adjust = $body['adjust_cents'] ?? null;
			if($adjust !== null && !is_int($adjust)){
				$errors['adjust_cents'] = 'Must be a whole number, such as 500 or -500.';
			}
			if(count($errors) === 0 && $adjust !== null){
				list($cents, $note, $adjust_errors) = PouchGiftCards::validateAdjustment($card, array('adjust' => ($adjust < 0 ? '-' : '').PouchMoney::toDecimalString(abs($adjust)), 'note' => $body['note'] ?? ''));
				foreach($adjust_errors as $field => $message){
					$errors[$field === 'adjust' ? 'adjust_cents' : $field] = $message;
				}
			}elseif(isset($body['note']) && $adjust === null){
				$errors['note'] = 'Only used with adjust_cents.';
			}
			if(count($errors) > 0){
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
			if($adjust !== null){
				PouchGiftCards::credit($this->db, $card['id'], $cents, 'adjusted', null, null, $note.' (through the API: '.$this->key['name'].')');
			}
			if(isset($body['disabled']) && $body['disabled'] !== ($card['disabled_at'] !== null)){
				PouchGiftCards::setDisabled($this->db, $card, $body['disabled']);
			}
			$card = PouchGiftCards::findById($this->db, $card['id']);
		}
		$this->json(array('data' => PouchApi::giftCard($this->db, $card, true)));
	}

	//GET /api/v1/customers: newest first, with ?email
	function customers(){
		$this->allow('GET');
		if(isset($this->query_string['email'])){
			$this->db->where('email', strtolower(trim((string)$this->query_string['email'])));
		}
		$this->whereSince('updated_at', 'updated_since');
		$this->db->orderBy('id', 'desc');
		$this->listOf('customers', function($row){
			return PouchApi::customer($this->db, $row);
		});
	}

	//GET /api/v1/customers/{id}
	function customer(){
		$this->allow('GET');
		$this->json(array('data' => PouchApi::customer($this->db, $this->find('customers', 'customer'))));
	}

	private function createOrder(){
		$body = $this->body();
		$existing = PouchApiOrders::findExternal($this->db, $body['external_id'] ?? null);
		if($existing !== null){
			$this->duplicate($existing);
		}
		list($input, $errors) = PouchApiOrders::input($this->db, $body, $this->settings);
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		try{
			$placed = PouchApiOrders::create($this->db, $input, $this->settings, $this->key['name']);
		}catch(PouchCheckoutException $e){
			$this->error(422, 'cannot_place', $e->getMessage());
		}catch(mysqli_sql_exception $e){
			//Another request made the order for this external id first
			$existing = $e->getCode() === 1062 ? PouchApiOrders::findExternal($this->db, $input['external_id']) : null;
			if($existing === null){
				throw $e;
			}
			$this->duplicate($existing);
		}
		$this->notify('lowStock', $placed['low_stock']);
		if($input['notify']){
			$this->notify('orderConfirmation', $placed['id']);
		}
		$this->db->where('id', $placed['id']);
		$this->json(array('data' => PouchApi::order($this->db, $this->db->getOne('orders'))), 201);
	}

	private function duplicate(array $order){
		$this->json(array('error' => array('code' => 'duplicate', 'message' => 'Order '.$order['number'].' was already made for external_id '.$order['external_id'].'.', 'order_id' => (int)$order['id'])), 409);
	}

	private function addImage(array $product){
		$type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
		$files = PouchImages::files($this->config);
		if(str_starts_with($type, 'image/')){
			$alt = isset($this->query_string['alt']) ? (string)$this->query_string['alt'] : null;
			$temp = tempnam(sys_get_temp_dir(), 'pouch-api-image');
			try{
				$in = fopen('php://input', 'rb');
				$out = fopen($temp, 'wb');
				stream_copy_to_stream($in, $out);
				fclose($in);
				fclose($out);
				list($id, $error) = filesize($temp) > 0 ? PouchImages::addFile($this->db, $files, $product['id'], $temp, $alt) : array(null, 'Send the image as the request body.');
			}finally{
				@unlink($temp);
			}
		}elseif(isset($_FILES['image']) && count(PoochImages\Images::files($_FILES['image'])) !== 1){
			$error = 'Send one file, named image.';
		}elseif(isset($_FILES['image'])){
			list($paths, $error) = PouchImages::saveUploads($files, $_FILES['image'], PouchImages::MAX_PER_PRODUCT - PouchImages::count($this->db, $product['id']));
			$id = null;
			if($error === null && count($paths) === 1){
				PouchImages::attach($this->db, $product['id'], $paths);
				$this->db->where('product_id', $product['id']);
				$this->db->where('path', $paths[0]);
				$id = (int)$this->db->getValue('product_images', 'id');
				if(isset($_POST['alt']) && is_string($_POST['alt'])){
					PouchImages::saveAltText($this->db, $product['id'], array($id => $_POST['alt']));
				}
			}
		}else{
			$this->error(415, 'unsupported_media_type', 'Send the image as the body with its Content-Type (image/jpeg, image/png, image/gif or image/webp), or as a form upload named image.');
		}
		if($error !== null){
			$this->error(422, 'invalid', 'Some fields need fixing.', array('image' => $error));
		}
		$this->touchProduct($product['id']);
		$this->db->where('id', $id);
		$this->json(array('data' => PouchApi::image($this->db->getOne('product_images'), $this->baseUrl())), 201);
	}

	private function touchProduct($product_id){
		$this->db->where('id', (int)$product_id);
		$this->db->update('products', array('updated_at' => date('Y-m-d H:i:s')));
	}

	private function createRefund(array $order){
		$body = $this->body();
		list($input, $errors) = PouchApi::refundInput($body);
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		if(!PouchRefunds::canRefund($order)){
			$this->error(409, 'invalid_status', $order['paid_at'] === null ? 'Order '.$order['number'].' hasn\'t been paid, so there\'s nothing to refund.' : 'Order '.$order['number'].' has been refunded in full.');
		}
		$returnable = PouchRefunds::returnable($this->db, $order['id']);
		foreach(array_keys($input['quantity']) as $item_id){
			if(!isset($returnable[(int)$item_id])){
				$this->error(422, 'invalid', 'Some fields need fixing.', array('items' => 'Order item '.(int)$item_id.' isn\'t on this order.'));
			}
		}
		$request = null;
		if(isset($body['return_id'])){
			$request = PouchReturns::find($this->db, (int)$body['return_id']);
			if($request === null || (int)$request['order_id'] !== (int)$order['id'] || $request['status'] !== 'approved'){
				$this->error(422, 'invalid', 'Some fields need fixing.', array('return_id' => 'Must be an approved return request on this order.'));
			}
		}
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, $input);
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', array_combine(array_map(function($field){
				return array('amount' => 'amount_cents', 'quantity' => 'items')[$field] ?? $field;
			}, array_keys($errors)), $errors));
		}
		$provider = $order['payment_method'] !== 'manual' ? PouchPayments::forOrder($order, $this->config) : null;
		if($clean['to'] === 'original' && $order['payment_method'] !== 'manual' && $clean['amount_cents'] > 0 && !($provider instanceof PouchRefundingProvider)){
			$this->error(409, 'provider_unavailable', 'Pouch can\'t refund this payment, because its payment provider isn\'t set up or can\'t make refunds. Refund it with the provider, then record any returned items with amount_cents 0.');
		}
		$clean['return_request_id'] = $request !== null ? (int)$request['id'] : null;
		list($refund_id, $error, $code) = PouchRefunds::create($this->db, $order, $clean, null, $provider instanceof PouchRefundingProvider ? $provider : null);
		if($error !== null){
			$this->error(502, 'refund_failed', $error);
		}
		if($request !== null){
			PouchReturns::markRefunded($this->db, $request['id'], $refund_id);
		}
		PouchOrders::addEvent($this->db, $order['id'], 'refund', 'Refund made through the API ('.$this->key['name'].').');
		if($clean['notify']){
			$this->notify('orderRefunded', $refund_id, $code);
		}
		foreach(PouchRefunds::forOrder($this->db, $order['id']) as $refund){
			if((int)$refund['id'] === (int)$refund_id){
				$data = PouchApi::refund($refund);
				//A new gift card's code is only ever shown here
				$data['gift_card_code'] = $code;
				$this->json(array('data' => $data), 201);
			}
		}
	}

	private function saveCategory(array $input, array $errors, ?array $existing){
		if(count($errors) === 0){
			list($category, $errors) = PouchCatalog::validateCategory($this->db, $input, $existing ? $existing['id'] : null);
		}
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', array_combine(array_map(function($field){ return $field === 'slug' ? 'handle' : $field; }, array_keys($errors)), $errors));
		}
		$now = date('Y-m-d H:i:s');
		if($existing === null){
			$id = $this->db->insert('categories', $category + array('created_at' => $now, 'updated_at' => $now));
		}else{
			$id = $existing['id'];
			$this->db->where('id', $id);
			$this->db->update('categories', $category + array('updated_at' => $now));
		}
		$this->db->where('id', $id);
		$this->json(array('data' => PouchApi::category($this->db, $this->db->getOne('categories'), $this->baseUrl())), $existing === null ? 201 : 200);
	}

	private function saveDiscount(array $input, array $errors, ?array $existing){
		if(count($errors) === 0){
			list($discount, $form_errors) = PouchDiscounts::validate($this->db, $input, $existing ? $existing['id'] : null);
			$errors = PouchApi::discountErrors($form_errors);
		}
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		$now = date('Y-m-d H:i:s');
		if($existing === null){
			$id = $this->db->insert('discounts', $discount + array('created_at' => $now, 'updated_at' => $now));
		}else{
			$id = $existing['id'];
			$this->db->where('id', $id);
			$this->db->update('discounts', $discount + array('updated_at' => $now));
		}
		$this->db->where('id', $id);
		$this->json(array('data' => PouchApi::discount($this->db->getOne('discounts'))), $existing === null ? 201 : 200);
	}

	private function createProduct(){
		$body = $this->body();
		list($options, $option_errors) = $this->options($body);
		list($input, $type_errors) = PouchApi::productInput($body, null);
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $input);
		$errors = array_merge(PouchApi::productErrors($errors), $type_errors, $option_errors);
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		$id = $this->transaction(function($db) use ($product, $options){
			$now = date('Y-m-d H:i:s');
			$has_options = $options !== null && count($options) > 0;
			$id = $db->insert('products', $product + array('options_json' => $has_options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null, 'created_at' => $now, 'updated_at' => $now));
			if($has_options){
				//Each variant starts at the product's price, with no stock
				PouchVariants::sync($db, $id, $options, array(), array('price_cents' => $product['price_cents'], 'compare_at_cents' => $product['compare_at_cents'], 'inventory' => 0));
			}elseif($product['track_inventory'] && $product['inventory'] > 0){
				PouchInventory::record($db, $id, null, $product['inventory'], 'created');
			}
			return $id;
		});
		$this->db->where('id', $id);
		$this->json(array('data' => PouchApi::product($this->db, $this->db->getOne('products'), $this->baseUrl())), 201);
	}

	private function updateProduct(array $existing){
		$body = $this->body();
		list($options, $option_errors) = $this->options($body);
		if(count($option_errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $option_errors);
		}
		$has_variants = count(PouchVariants::forProduct($this->db, $existing['id'])) > 0;
		if($has_variants){
			$variant_fields = array_intersect(array_keys($body), array('price_cents', 'compare_at_cents', 'sku', 'inventory'));
			if(count($variant_fields) > 0){
				$errors = array();
				foreach($variant_fields as $field){
					$errors[$field] = 'This product has variants, which each have their own price, SKU and stock. Change them with PATCH /api/v1/variants/{id}.';
				}
				$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
			}
		}
		list($input, $type_errors) = PouchApi::productInput($body, $existing);
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $input, $existing['id'], $has_variants);
		$errors = array_merge(PouchApi::productErrors($errors), $type_errors);
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		$this->transaction(function($db) use ($product, $existing, $has_variants){
			$db->where('id', $existing['id']);
			$db->update('products', $product + array('updated_at' => date('Y-m-d H:i:s')));
			if(!$has_variants && (int)$product['inventory'] !== (int)$existing['inventory']){
				PouchInventory::record($db, $existing['id'], null, (int)$product['inventory'] - (int)$existing['inventory'], 'api');
			}
		});
		if($options !== null){
			//As the product form does: variants whose choices were renamed keep
			//their price, SKU and stock; new ones start at the lowest price, with no stock
			$this->transaction(function($db) use ($options, $existing){
				$db->where('id', $existing['id']);
				$current = $db->getOne('products');
				$db->where('id', $existing['id']);
				$db->update('products', array('options_json' => count($options) > 0 ? json_encode($options, JSON_UNESCAPED_UNICODE) : null));
				$prices = array_map('intval', array_column(PouchVariants::forProduct($db, $existing['id']), 'price_cents'));
				PouchVariants::carryOver($db, $existing['id'], PouchVariants::options($existing), $options);
				PouchVariants::sync($db, $existing['id'], $options, array(), array('price_cents' => count($prices) > 0 ? min($prices) : (int)$current['price_cents'], 'inventory' => 0));
			});
		}
		$this->db->where('id', $existing['id']);
		$this->json(array('data' => PouchApi::product($this->db, $this->db->getOne('products'), $this->baseUrl())));
	}

	private function changeStock(){
		$body = $this->body();
		$errors = array();
		foreach(array('product_id', 'variant_id', 'quantity', 'adjust') as $field){
			if(isset($body[$field]) && !is_int($body[$field])){
				$errors[$field] = 'Must be a whole number.';
			}
		}
		if(isset($body['sku']) && !is_string($body['sku'])){
			$errors['sku'] = 'Must be a string.';
		}
		if(isset($body['quantity']) === isset($body['adjust'])){
			$errors['quantity'] = 'Send either quantity (the new stock level) or adjust (the change, such as -2).';
		}
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}

		if(isset($body['sku'])){
			$this->db->where('sku', $body['sku']);
			$variant = $this->db->getOne('product_variants');
			if($variant){
				list($product, $variant) = $this->stockRow((int)$variant['product_id'], (int)$variant['id']);
			}else{
				$this->db->where('sku', $body['sku']);
				$product = $this->db->getOne('products');
			}
		}elseif(isset($body['product_id'])){
			list($product, $variant) = $this->stockRow($body['product_id'], $body['variant_id'] ?? null);
		}else{
			$this->error(422, 'invalid', 'Some fields need fixing.', array('sku' => 'Send the sku, or product_id (and variant_id for a variant).'));
		}
		if(empty($product) || (isset($body['variant_id']) && empty($variant))){
			$this->error(404, 'not_found', 'No product or variant matches.');
		}
		if(!$variant && count(PouchVariants::forProduct($this->db, $product['id'])) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', array('variant_id' => 'This product has variants. Send the variant_id or the variant\'s sku.'));
		}
		list($after, $error) = PouchInventory::change($this->db, $product, $variant, $body['quantity'] ?? null, $body['adjust'] ?? null, 'api');
		if($error !== null){
			$this->error(422, 'invalid', $error);
		}
		list($product, $variant) = $this->stockRow((int)$product['id'], $variant ? (int)$variant['id'] : null);
		$this->json(array('data' => PouchApi::stockItem($product, $variant)));
	}

	//The body's "options", taken out of it: array(null when not sent or the
	//options, $errors). An empty list removes a product's options.
	private function options(array &$body){
		if(!array_key_exists('options', $body)){
			return array(null, array());
		}
		list($input, $error) = PouchApi::optionsInput($body['options']);
		unset($body['options']);
		if($error !== null){
			return array(null, array('options' => $error));
		}
		list($options, $errors) = PouchVariants::validateOptions($input);
		return count($errors) > 0 ? array(null, array('options' => implode(' ', array_unique($errors)))) : array($options, array());
	}

	//array($product or null, $variant or null)
	private function stockRow($product_id, $variant_id){
		$this->db->where('id', (int)$product_id);
		$product = $this->db->getOne('products');
		$variant = null;
		if($product && $variant_id !== null){
			$this->db->where('id', (int)$variant_id);
			$this->db->where('product_id', (int)$product_id);
			$variant = $this->db->getOne('product_variants');
		}
		return array($product ?: null, $variant ?: null);
	}

	//One page of $table, with the filters already set on $this->db
	private function listOf($table, callable $show, $columns = '*'){
		list($page, $per_page) = PouchApi::paging($this->query_string);
		$rows = $this->db->withTotalCount()->get($table, array(($page - 1) * $per_page, $per_page), $columns);
		$total = $this->db->totalCount;
		$this->json(array('data' => array_map($show, $rows), 'meta' => PouchApi::meta($page, $per_page, $total)));
	}

	private function whereSince($column, $param){
		$since = PouchApi::since($this->query_string[$param] ?? null);
		if($since === false){
			$this->error(400, 'invalid_filter', $param.' must be a date or time, such as 2026-12-01T00:00:00Z.');
		}
		if($since !== null){
			$this->db->where($column, $since, '>=');
		}
	}

	private function find($table, $name){
		if(!ctype_digit((string)$this->id)){
			$this->error(404, 'not_found', 'No '.$name.' has that id.');
		}
		$this->db->where('id', (int)$this->id);
		$row = $this->db->getOne($table);
		if(!$row){
			$this->error(404, 'not_found', 'No '.$name.' has that id.');
		}
		return $row;
	}

	private function body(){
		$body = PouchApi::body(file_get_contents('php://input'), $_SERVER['CONTENT_TYPE'] ?? '', $_POST);
		if($body === null){
			$this->error(400, 'invalid_json', 'The request body isn\'t a JSON object.');
		}
		return $body;
	}

	private function method(){
		return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
	}

	private function reading(){
		return in_array($this->method(), array('GET', 'HEAD'), true);
	}

	private function allow(...$methods){
		$methods[] = 'HEAD';
		if(!in_array($this->method(), $methods, true)){
			header('Allow: '.implode(', ', array_unique($methods)));
			$this->error(405, 'method_not_allowed', 'Use '.implode(' or ', array_diff($methods, array('HEAD'))).' here.');
		}
	}

	private function baseUrl(){
		return rtrim(appUrl('/'), '/');
	}

	private function error($status, $code, $message, array $fields = array()){
		$error = array('code' => $code, 'message' => $message);
		if(count($fields) > 0){
			$error['fields'] = $fields;
		}
		$this->json(array('error' => $error), $status);
	}
}
?>
