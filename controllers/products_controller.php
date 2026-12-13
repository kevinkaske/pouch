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
		$this->seo(array(
			'description' => 'Shop all products from '.$this->settings['store_name'].'.',
			'canonical' => $this->pagedPath('/products'),
			//Search results are endless and thin, so keep them out of search engines
			'noindex' => $q !== '',
		));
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
		$this->seo(array(
			'description' => $category['description'] !== null && $category['description'] !== '' ? PouchText::excerpt($category['description']) : 'Shop '.$category['name'].' at '.$this->settings['store_name'].'.',
			'canonical' => $this->pagedPath('/category/'.$category['slug']),
		));
	}

	//GET /products/{slug}
	function show(){
		$this->db->where('slug', (string)$this->id);
		$this->db->where('status', 'active');
		$product = $this->db->getOne('products');
		if(!$product){
			$this->notFound();
		}
		//A gift card's recipient fields as last typed, with any errors, after a failed add
		$form = $_SESSION[PouchGiftCardSales::FORM_KEY] ?? null;
		unset($_SESSION[PouchGiftCardSales::FORM_KEY]);
		$this->values['gift_form'] = is_array($form) && (int)($form['product_id'] ?? 0) === (int)$product['id'] ? $form : array('fields' => array(), 'errors' => array());
		$category = null;
		if($product['category_id']){
			$this->db->where('id', $product['category_id']);
			$category = $this->db->getOne('categories');
		}
		$this->values['product'] = $product;
		$this->values['category'] = $category;
		$this->values['reviews_on'] = PouchReviews::enabled($this->settings);
		$this->values['reviews'] = $this->values['reviews_on'] ? PouchReviews::forProduct($this->db, $product['id']) : array();
		$this->values['rating_breakdown'] = $this->values['reviews_on'] && (int)$product['review_count'] > 0 ? PouchReviews::breakdown($this->db, $product['id']) : array();
		$this->values['images'] = PouchImages::forProduct($this->db, $product['id']);
		$this->values['options'] = PouchVariants::options($product);
		$this->values['variants'] = array();
		$selected = null;
		if(count($this->values['options']) > 0){
			$this->db->join('product_images i', 'i.id = v.image_id', 'LEFT');
			$this->db->where('v.product_id', $product['id']);
			$this->db->orderBy('v.position', 'asc');
			$variants = $this->db->get('product_variants v', null, array('v.*', 'i.path AS image_path', 'i.alt_text AS image_alt'));
			$this->values['variants'] = $variants;
			//?variant= picks one (links from the cart use it); otherwise the first in stock
			$wanted = (int)($this->query_string['variant'] ?? 0);
			foreach($variants as $variant){
				if((int)$variant['id'] === $wanted){
					$selected = $variant;
					break;
				}
			}
			if($selected === null){
				foreach($variants as $variant){
					if(!$product['track_inventory'] || (int)$variant['inventory'] > 0){
						$selected = $variant;
						break;
					}
				}
			}
			$selected = $selected ?? ($variants[0] ?? null);
		}
		$this->values['selected'] = $selected;
		$this->title($product['name']);
		$image = productImageUrl($product);
		$this->seo(array(
			'description' => PouchText::excerpt($product['description'] !== null && $product['description'] !== '' ? $product['description'] : $product['name'].' from '.$this->settings['store_name'].'.'),
			'canonical' => '/products/'.$product['slug'],
			'image' => $image,
			'type' => 'product',
		));
	}

	//The listing's path, with ?page= after the first page
	private function pagedPath($path){
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		return $page > 1 ? $path.'?page='.$page : $path;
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
