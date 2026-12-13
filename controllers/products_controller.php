<?php
class ProductsController extends ApplicationController{
	const PER_PAGE = 24;

	//GET /products, with optional ?q=search, filters (see PouchListing) and ?page=2
	function index(){
		$filters = $this->listProducts(null);
		$q = $filters['q'];
		$this->values['heading'] = $q === '' ? 'All products' : 'Results for “'.$q.'”';
		$this->title($q === '' ? 'Shop' : 'Search');
		$this->seo(array(
			'description' => 'Shop all products from '.$this->settings['store_name'].'.',
			'canonical' => $this->pagedPath('/products'),
			//Search results and filtered lists are endless and thin, so keep them out of search engines
			'noindex' => $q !== '' || PouchListing::filtered($filters),
		));
	}

	//GET /category/{slug}
	function category(){
		$this->db->where('slug', (string)$this->id);
		$category = $this->db->getOne('categories');
		if(!$category){
			$this->notFound();
		}
		$filters = $this->listProducts($category);
		$this->values['category'] = $category;
		$this->values['heading'] = $filters['q'] === '' ? $category['name'] : 'Results for “'.$filters['q'].'” in '.$category['name'];
		$this->title($category['name']);
		$this->seo(array(
			'description' => $category['description'] !== null && $category['description'] !== '' ? PouchText::excerpt($category['description']) : 'Shop '.$category['name'].' at '.$this->settings['store_name'].'.',
			'canonical' => $this->pagedPath('/category/'.$category['slug']),
			'noindex' => $filters['q'] !== '' || PouchListing::filtered($filters),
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

	//Lists the page's products with the query string's filters, which it returns
	private function listProducts($category){
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		$filters = PouchListing::filters($this->query_string);
		$category_id = $category ? (int)$category['id'] : null;
		$facets = PouchListing::facets($this->db, $category_id, $filters['q']);
		list($products, $total) = PouchListing::find($this->db, $filters, $category_id, $page, self::PER_PAGE, $facets);
		$this->values['products'] = $products;
		$this->values['total'] = $total;
		$this->values['page'] = $page;
		$this->values['total_pages'] = max(1, (int)ceil($total / self::PER_PAGE));
		$this->values['filters'] = $filters;
		$this->values['facets'] = $facets;
		$this->values['q'] = $filters['q'];
		$this->values['categories'] = PouchCatalog::categories($this->db);
		$this->values['current_category'] = $category;
		$this->values['listing_path'] = $category ? '/category/'.$category['slug'] : '/products';
		return $filters;
	}
}
?>
