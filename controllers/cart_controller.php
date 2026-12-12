<?php
class CartController extends ApplicationController{
	public $post_only_actions = array('add', 'update', 'remove');

	//GET /cart
	function index(){
		$cart = PouchCart::fromSession();
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		$this->values['lines'] = $lines;
		$this->values['notices'] = $notices;
		$this->values['totals'] = PouchTotals::calculate($subtotal, $this->settings);
		$this->addToApplicationData('cart_count', $cart->count());
		$this->title('Your cart');
		$this->seo(array('noindex' => true));
	}

	//POST /cart/add with product_id and quantity
	function add(){
		$product_id = (int)($_POST['product_id'] ?? 0);
		$quantity = max(1, (int)($_POST['quantity'] ?? 1));

		$this->db->where('id', $product_id);
		$this->db->where('status', 'active');
		$product = $this->db->getOne('products');
		if(!$product){
			flash('error', 'That product is no longer available.');
			$this->redirect('/products');
		}

		$cart = PouchCart::fromSession();
		if($product['track_inventory'] && (int)$product['inventory'] <= 0){
			flash('error', $product['name'].' is sold out.');
			$this->redirect('/products/'.$product['slug']);
		}
		if(!$cart->add($product_id, $quantity)){
			flash('error', 'Your cart is full. Check out or remove something first.');
			$this->redirect('/cart');
		}
		flash('notice', $product['name'].' was added to your cart.');
		$this->redirect('/cart');
	}

	//POST /cart/update with quantities[product_id] = quantity
	function update(){
		$cart = PouchCart::fromSession();
		$quantities = isset($_POST['quantities']) && is_array($_POST['quantities']) ? $_POST['quantities'] : array();
		foreach($quantities as $product_id => $quantity){
			$cart->set($product_id, is_string($quantity) && ctype_digit($quantity) ? (int)$quantity : 0);
		}
		flash('notice', 'Your cart was updated.');
		$this->redirect('/cart');
	}

	//POST /cart/remove with product_id
	function remove(){
		PouchCart::fromSession()->remove((int)($_POST['product_id'] ?? 0));
		flash('notice', 'The item was removed from your cart.');
		$this->redirect('/cart');
	}
}
?>
