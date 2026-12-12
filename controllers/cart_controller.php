<?php
class CartController extends ApplicationController{
	public $post_only_actions = array('add', 'update', 'remove', 'apply_discount', 'remove_discount');

	//GET /cart
	function index(){
		$cart = PouchCart::fromSession();
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		list($discount, $reason) = count($lines) > 0 ? $this->cartDiscount($subtotal) : array(null, null);
		if($reason !== null){
			$notices[] = $reason.' It was removed from your cart.';
		}
		$this->values['lines'] = $lines;
		$this->values['notices'] = $notices;
		$this->values['discount'] = $discount;
		//Only offer the code box when the store has codes
		$this->db->where('active', 1);
		$this->values['has_discounts'] = $this->db->has('discounts');
		$this->values['totals'] = PouchTotals::calculate($subtotal, $this->settings, $discount);
		$this->addToApplicationData('cart_count', $cart->count());
		$this->title('Your cart');
		$this->seo(array('noindex' => true));
	}

	//POST /cart/add with product_id and quantity, plus option[] values for a
	//product with options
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

		$variant = null;
		$name = $product['name'];
		if(PouchVariants::hasOptions($product)){
			$chosen = isset($_POST['option']) && is_array($_POST['option']) ? array_map(function($v){
				return PouchText::input(is_string($v) ? $v : '');
			}, array_values($_POST['option'])) : array();
			$variant = count($chosen) === count(PouchVariants::options($product)) ? PouchVariants::find($this->db, $product['id'], $chosen) : null;
			if($variant === null){
				flash('error', 'Choose '.implode(' and ', array_map(function($o){ return strtolower($o['name']); }, PouchVariants::options($product))).' first.');
				$this->redirect('/products/'.$product['slug']);
			}
			$name .= ' ('.PouchVariants::label($variant).')';
		}

		$cart = PouchCart::fromSession();
		if($product['track_inventory'] && (int)($variant ? $variant['inventory'] : $product['inventory']) <= 0){
			flash('error', $name.' is sold out.');
			$this->redirect('/products/'.$product['slug'].($variant ? '?variant='.$variant['id'] : ''));
		}
		if(!$cart->add($product_id, $quantity, $variant ? $variant['id'] : null)){
			flash('error', 'Your cart is full. Check out or remove something first.');
			$this->redirect('/cart');
		}
		flash('notice', $name.' was added to your cart.');
		$this->redirect('/cart');
	}

	//POST /cart/update with quantities[line key] = quantity
	function update(){
		$cart = PouchCart::fromSession();
		$quantities = isset($_POST['quantities']) && is_array($_POST['quantities']) ? $_POST['quantities'] : array();
		foreach($quantities as $key => $quantity){
			$cart->set($key, is_string($quantity) && ctype_digit($quantity) ? (int)$quantity : 0);
		}
		flash('notice', 'Your cart was updated.');
		$this->redirect('/cart');
	}

	//POST /cart/discount with code
	function apply_discount(){
		list(, $subtotal) = PouchCart::fromSession()->lines($this->db);
		list($discount, $reason) = PouchDiscounts::check($this->db, $_POST['code'] ?? '', $subtotal, $this->settings['currency']);
		if($discount === null){
			flash('error', PouchDiscounts::normalize($_POST['code'] ?? '') === '' ? 'Enter a discount code.' : $reason);
		}else{
			$_SESSION[PouchDiscounts::SESSION_KEY] = $discount['code'];
			flash('notice', 'Discount code '.$discount['code'].' was applied: '.PouchDiscounts::describe($discount, $this->settings['currency']).'.');
		}
		$this->redirect('/cart');
	}

	//POST /cart/discount/remove
	function remove_discount(){
		unset($_SESSION[PouchDiscounts::SESSION_KEY]);
		flash('notice', 'The discount code was removed.');
		$this->redirect('/cart');
	}

	//POST /cart/remove with key (a line key from the cart page)
	function remove(){
		PouchCart::fromSession()->remove(is_string($_POST['key'] ?? null) ? $_POST['key'] : '');
		flash('notice', 'The item was removed from your cart.');
		$this->redirect('/cart');
	}
}
?>
