<?php
class AdminProductsController extends AdminController{
	public $post_only_actions = array('create', 'update', 'delete', 'remove_image', 'move_image');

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
		list($images, $image_error) = $this->upload(PouchImages::MAX_PER_PRODUCT);
		if($image_error){
			$errors['images'] = $image_error;
		}
		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$product['created_at'] = $now;
			$product['updated_at'] = $now;
			$id = $this->db->insert('products', $product);
			PouchImages::attach($this->db, $id, $images);
			flash('notice', $product['name'].' was created.');
			$this->redirect('/admin/products/edit/'.$id);
		}
		$this->discard($images);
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
		list($images, $image_error) = $this->upload(PouchImages::MAX_PER_PRODUCT - PouchImages::count($this->db, $existing['id']));
		if($image_error){
			$errors['images'] = $image_error;
		}
		if(count($errors) === 0){
			$product['updated_at'] = date('Y-m-d H:i:s');
			$this->db->where('id', $existing['id']);
			$this->db->update('products', $product);
			PouchImages::saveAltText($this->db, $existing['id'], isset($_POST['image_alt']) && is_array($_POST['image_alt']) ? $_POST['image_alt'] : array());
			PouchImages::attach($this->db, $existing['id'], $images);
			flash('notice', $product['name'].' was saved.');
			$this->redirect('/admin/products/edit/'.$existing['id']);
		}
		$this->discard($images);
		$this->form(array_merge($existing, $product), $errors, $existing['name'], $_POST);
	}

	//POST /admin/products/remove-image/{image id}
	function remove_image(){
		$image = $this->findOr404('product_images');
		PouchImages::remove($this->db, $image, $this->config['pouch_upload_dir']);
		flash('notice', 'The image was removed.');
		$this->redirect('/admin/products/edit/'.$image['product_id'].'#images');
	}

	//POST /admin/products/move-image/{image id} with direction=up or down
	function move_image(){
		$image = $this->findOr404('product_images');
		PouchImages::move($this->db, $image, ($_POST['direction'] ?? '') === 'up' ? -1 : 1);
		$this->redirect('/admin/products/edit/'.$image['product_id'].'#images');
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
			PouchImages::deleteFilesFor($this->db, array($product['id']), $this->config['pouch_upload_dir']);
			$this->db->where('id', $product['id']);
			$this->db->delete('products');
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
		$this->values['images'] = $product['id'] ? PouchImages::forProduct($this->db, $product['id']) : array();
		//Alt text as typed, when the form is shown again with errors
		$this->values['image_alt'] = $raw !== null && isset($raw['image_alt']) && is_array($raw['image_alt']) ? $raw['image_alt'] : array();
		$this->title($title);
	}

	//Saves the images chosen in the form, up to $room of them. Returns array($paths, $error).
	private function upload($room){
		return PouchImages::saveUploads(PouchImages::normalizeFiles($_FILES['images'] ?? null), $this->config['pouch_upload_dir'], $this->config['pouch_upload_max_bytes'], $room);
	}

	//Deletes files saved for a form that then had errors
	private function discard(array $paths){
		foreach($paths as $path){
			PouchImages::delete($path, $this->config['pouch_upload_dir']);
		}
	}
}
?>
