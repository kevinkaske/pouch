<?php
//The JSON API at /api/v1 (see docs/API.md). Requests carry an API key in
//"Authorization: Bearer ..." instead of a session, so the path is sessionless
//and has no CSRF token. Read keys can only GET.
class ApiController extends ApplicationController{
	public $csrf_exempt_actions = array('index', 'products', 'product', 'inventory', 'orders', 'order', 'fulfill', 'customers', 'customer');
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
	//?created_since and ?updated_since
	function orders(){
		$this->allow('GET');
		$status = $this->query_string['status'] ?? null;
		if($status !== null){
			if(!isset(PouchOrders::STATUSES[$status])){
				$this->error(400, 'invalid_filter', 'status must be pending, paid, fulfilled or cancelled.');
			}
			$this->db->where('status', $status);
		}
		foreach(array('email' => 'email', 'customer_id' => 'customer_id', 'number' => 'number') as $param => $column){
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

	private function createProduct(){
		list($input, $type_errors) = PouchApi::productInput($this->body(), null);
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $input);
		$errors = array_merge(PouchApi::productErrors($errors), $type_errors);
		if(count($errors) > 0){
			$this->error(422, 'invalid', 'Some fields need fixing.', $errors);
		}
		$id = $this->transaction(function($db) use ($product){
			$now = date('Y-m-d H:i:s');
			$id = $db->insert('products', $product + array('created_at' => $now, 'updated_at' => $now));
			if($product['track_inventory'] && $product['inventory'] > 0){
				PouchInventory::record($db, $id, null, $product['inventory'], 'created');
			}
			return $id;
		});
		$this->db->where('id', $id);
		$this->json(array('data' => PouchApi::product($this->db, $this->db->getOne('products'), $this->baseUrl())), 201);
	}

	private function updateProduct(array $existing){
		$body = $this->body();
		$has_variants = count(PouchVariants::forProduct($this->db, $existing['id'])) > 0;
		if($has_variants){
			$variant_fields = array_intersect(array_keys($body), array('price_cents', 'compare_at_cents', 'sku', 'inventory'));
			if(count($variant_fields) > 0){
				$errors = array();
				foreach($variant_fields as $field){
					$errors[$field] = 'This product has variants, which each have their own price, SKU and stock. Change '.($field === 'inventory' ? 'stock with POST /api/v1/inventory' : 'variants in the admin').'.';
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
	private function listOf($table, callable $show){
		list($page, $per_page) = PouchApi::paging($this->query_string);
		$rows = $this->db->withTotalCount()->get($table, array(($page - 1) * $per_page, $per_page));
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
