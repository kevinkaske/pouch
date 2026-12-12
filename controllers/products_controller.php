<?php
class ProductsController extends ApplicationController{
	const PER_PAGE = 24;

	//GET /products, with optional ?q=search and ?page=2
	function index(){
		$q = PouchText::input($this->query_string['q'] ?? '');
		$this->listProducts(null, $q);
		$this->values['q'] = $q;
		$this->values['heading'] = $q === '' ? 'All products' : 'Results for “'.$q.'”';
		$this->title($q === '' ? 'Shop' : 'Search');
	}

	//GET /category/{slug}
	function category(){
		$this->db->where('slug', (string)$this->id);
		$category = $this->db->getOne('categories');
		if(!$category){
			$this->notFound();
		}
		$this->listProducts($category, '');
		$this->values['category'] = $category;
		$this->values['heading'] = $category['name'];
		$this->values['q'] = '';
		$this->title($category['name']);
	}

	//GET /products/{slug}
	function show(){
		$this->db->where('slug', (string)$this->id);
		$this->db->where('status', 'active');
		$product = $this->db->getOne('products');
		if(!$product){
			$this->notFound();
		}
		$category = null;
		if($product['category_id']){
			$this->db->where('id', $product['category_id']);
			$category = $this->db->getOne('categories');
		}
		$this->values['product'] = $product;
		$this->values['category'] = $category;
		$this->title($product['name']);
	}

	private function listProducts($category, $q){
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		$this->db->where('status', 'active');
		if($category){
			$this->db->where('category_id', $category['id']);
		}
		if($q !== ''){
			$like = '%'.addcslashes($q, '%_\\').'%';
			$this->db->where('(name LIKE ? OR description LIKE ? OR sku LIKE ?)', array($like, $like, $like));
		}
		$this->db->orderBy('name', 'asc');
		$this->db->pageLimit = self::PER_PAGE;
		$this->values['products'] = $this->db->paginate('products', $page);
		$this->values['page'] = $page;
		$this->values['total_pages'] = (int)$this->db->totalPages;
		$this->values['categories'] = PouchCatalog::categories($this->db);
		$this->values['current_category'] = $category;
	}
}
?>
