<?php
//A software product's releases: upload a draft, publish it, withdraw it
class AdminReleasesController extends AdminController{
	public $post_only_actions = array('create', 'update', 'publish', 'withdraw', 'delete');

	//GET /admin/releases/product/{product id}
	function product(){
		$this->page($this->findOr404('products'), array());
	}

	//POST /admin/releases/create/{product id} with version, notes and file
	function create(){
		$product = $this->findOr404('products');
		//A file over PHP's post_max_size arrives as an empty form
		list($id, $errors) = PouchReleases::create($this->db, $this->config, $product, $_POST, $_FILES['file'] ?? null, $this->admin);
		if($id === null){
			http_response_code(422);
			$this->page($product, $errors);
			return;
		}
		flash('notice', 'The draft was saved. Buyers can\'t see it until you publish it.');
		$this->back($product['id']);
	}

	//POST /admin/releases/update/{id} with notes
	function update(){
		$release = $this->findOr404('product_releases');
		list($clean, $errors) = PouchReleases::validate($_POST);
		if(count($errors) > 0){
			flash('error', $errors['notes']);
		}else{
			$this->db->where('id', $release['id']);
			$this->db->update('product_releases', $clean);
			flash('notice', 'The notes for '.$release['version'].' were saved.');
		}
		$this->back($release['product_id']);
	}

	//POST /admin/releases/publish/{id}
	function publish(){
		$release = $this->findOr404('product_releases');
		if(!is_file(PouchDownloads::path($this->config, $release))){
			flash('error', 'The file for '.$release['version'].' is missing from the downloads folder. Delete the draft and upload it again.');
		}elseif(PouchReleases::publish($this->db, $release)){
			flash('notice', 'Version '.$release['version'].' is published. Buyers whose updates haven\'t ended can download it now.');
		}else{
			flash('error', 'Version '.$release['version'].' isn\'t a draft any more.');
		}
		$this->back($release['product_id']);
	}

	//POST /admin/releases/withdraw/{id}
	function withdraw(){
		$release = $this->findOr404('product_releases');
		$done = PouchReleases::withdraw($this->db, $release);
		flash($done ? 'notice' : 'error', $done ? 'Version '.$release['version'].' was withdrawn. Nobody can download it any more.' : 'Version '.$release['version'].' isn\'t published.');
		$this->back($release['product_id']);
	}

	//POST /admin/releases/delete/{id}: drafts only
	function delete(){
		$release = $this->findOr404('product_releases');
		$done = PouchReleases::deleteDraft($this->db, $this->config, $release);
		flash($done ? 'notice' : 'error', $done ? 'The draft was deleted.' : 'Only drafts can be deleted. Withdraw a published version instead.');
		$this->back($release['product_id']);
	}

	//GET /admin/releases/file/{id}: to check a release before publishing it
	function file(){
		$release = $this->findOr404('product_releases');
		$path = PouchDownloads::path($this->config, $release);
		if(!is_file($path)){
			$this->notFound();
		}
		$this->sendFile($path, $release['name']);
	}

	private function back($product_id){
		$this->redirect('/admin/releases/product/'.(int)$product_id);
	}

	private function page(array $product, array $errors){
		$this->values['product'] = $product;
		$this->values['releases'] = PouchReleases::forProduct($this->db, $product['id']);
		$this->values['errors'] = $errors;
		$this->values['fields'] = array(
			'version' => is_string($_POST['version'] ?? null) ? $_POST['version'] : '',
			'notes' => is_string($_POST['notes'] ?? null) ? $_POST['notes'] : '',
		);
		$this->title('Releases of '.$product['name']);
	}
}
?>
