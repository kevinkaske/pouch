<?php
class AdminProductsController extends AdminController{
	public $post_only_actions = array('create', 'update', 'delete', 'remove_image');

	//GET /admin/products, with optional ?status= and ?q=
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? '');
		$q = PouchText::input($this->query_string['q'] ?? '');
		$page = max(1, (int)($this->query_string['page'] ?? 1));

		$this->db->join('categories c', 'c.id = p.category_id', 'LEFT');
		if(isset(PouchCatalog::PRODUCT_STATUSES[$status])){
			$this->db->where('p.status', $status);
		}
		if($q !== ''){
			$like = '%'.addcslashes($q, '%_\\').'%';
			$this->db->where('(p.name LIKE ? OR p.sku LIKE ?)', array($like, $like));
		}
		$this->db->orderBy('p.updated_at', 'desc');
		$this->db->pageLimit = 50;
		$this->values['products'] = $this->db->paginate('products p', $page, array('p.*', 'c.name AS category_name'));
		$this->values['total_pages'] = (int)$this->db->totalPages;
		$this->values['page'] = $page;
		$this->values['status'] = $status;
		$this->values['q'] = $q;
		$this->title('Products');
	}

	//GET /admin/products/new
	function new(){
		$this->form(array(
			'id' => null, 'name' => '', 'slug' => '', 'description' => '', 'price_cents' => '', 'compare_at_cents' => null,
			'sku' => '', 'track_inventory' => 1, 'inventory' => 0, 'status' => 'draft', 'category_id' => null, 'image_path' => null,
		), array(), 'New product');
	}

	//POST /admin/products/create
	function create(){
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $_POST);
		list($image, $image_error) = $this->upload();
		if($image_error){
			$errors['image'] = $image_error;
		}
		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$product['image_path'] = $image;
			$product['created_at'] = $now;
			$product['updated_at'] = $now;
			$id = $this->db->insert('products', $product);
			flash('notice', $product['name'].' was created.');
			$this->redirect('/admin/products/edit/'.$id);
		}
		PouchImages::delete($image, $this->config['pouch_upload_dir']);
		$this->form(array_merge($product, array('id' => null, 'image_path' => null)), $errors, 'New product', $_POST);
	}

	//GET /admin/products/edit/{id}
	function edit(){
		$product = $this->findOr404('products');
		$this->form($product, array(), $product['name']);
	}

	//POST /admin/products/update/{id}
	function update(){
		$existing = $this->findOr404('products');
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $_POST, $existing['id']);
		list($image, $image_error) = $this->upload();
		if($image_error){
			$errors['image'] = $image_error;
		}
		if(count($errors) === 0){
			$product['updated_at'] = date('Y-m-d H:i:s');
			if($image !== null){
				$product['image_path'] = $image;
			}
			$this->db->where('id', $existing['id']);
			$this->db->update('products', $product);
			if($image !== null){
				PouchImages::delete($existing['image_path'], $this->config['pouch_upload_dir']);
			}
			flash('notice', $product['name'].' was saved.');
			$this->redirect('/admin/products/edit/'.$existing['id']);
		}
		PouchImages::delete($image, $this->config['pouch_upload_dir']);
		$this->form(array_merge($existing, $product), $errors, $existing['name'], $_POST);
	}

	//POST /admin/products/remove-image/{id}
	function remove_image(){
		$product = $this->findOr404('products');
		$this->db->where('id', $product['id']);
		$this->db->update('products', array('image_path' => null, 'updated_at' => date('Y-m-d H:i:s')));
		PouchImages::delete($product['image_path'], $this->config['pouch_upload_dir']);
		flash('notice', 'The image was removed.');
		$this->redirect('/admin/products/edit/'.$product['id']);
	}

	//POST /admin/products/delete/{id}
	function delete(){
		$product = $this->findOr404('products');
		$this->db->where('product_id', $product['id']);
		if($this->db->has('order_items')){
			//Keep products that appear on orders; archiving hides them from the store
			$this->db->where('id', $product['id']);
			$this->db->update('products', array('status' => 'archived', 'updated_at' => date('Y-m-d H:i:s')));
			flash('notice', $product['name'].' appears on orders, so it was archived instead of deleted.');
		}else{
			$this->db->where('id', $product['id']);
			$this->db->delete('products');
			PouchImages::delete($product['image_path'], $this->config['pouch_upload_dir']);
			flash('notice', $product['name'].' was deleted.');
		}
		$this->redirect('/admin/products');
	}

	//$raw is the posted form, so fields show exactly what was typed when there are errors
	private function form(array $product, array $errors, $title, ?array $raw = null){
		$this->values['product'] = $product;
		$this->values['fields'] = array(
			'price' => $raw !== null ? PouchText::input($raw['price'] ?? '') : PouchMoney::toDecimalString($product['price_cents']),
			'compare_at' => $raw !== null ? PouchText::input($raw['compare_at'] ?? '') : PouchMoney::toDecimalString($product['compare_at_cents']),
			'inventory' => $raw !== null ? PouchText::input($raw['inventory'] ?? '') : (string)$product['inventory'],
		);
		$this->values['errors'] = $errors;
		$this->values['categories'] = PouchCatalog::categories($this->db);
		$this->title($title);
	}

	private function upload(){
		return PouchImages::saveUpload($_FILES['image'] ?? null, $this->config['pouch_upload_dir'], $this->config['pouch_upload_max_bytes']);
	}
}
?>
