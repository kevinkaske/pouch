<?php
class CartController extends ApplicationController{
	public $post_only_actions = array('add', 'update', 'remove', 'apply_discount', 'remove_discount', 'remove_gift_card', 'confirm_stop_reminders');

	//GET /cart
	function index(){
		$cart = PouchCart::fromSession();
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		list($discount, $reason) = count($lines) > 0 ? $this->cartDiscount(PouchCart::discountable($lines)) : array(null, null);
		if($reason !== null){
			$notices[] = $reason.' It was removed from your cart.';
		}
		list($gift_card, $reason) = $this->cartGiftCard();
		if($reason !== null){
			$notices[] = $reason.' It was removed from your cart.';
		}
		$this->values['lines'] = $lines;
		$this->values['later_note'] = PouchCart::laterNote($this->db, $lines, $this->settings);
		$this->values['notices'] = $notices;
		$this->values['discount'] = $discount;
		$this->values['gift_card'] = $gift_card;
		//Only offer the code box when the store has codes
		$this->db->where('active', 1);
		$this->values['has_discounts'] = $this->db->has('discounts');
		$this->db->where('disabled_at', null, 'IS');
		$this->values['has_gift_cards'] = $gift_card === null && $this->db->has('gift_cards');
		$this->values['totals'] = PouchTotals::calculate($subtotal, $this->settings, $discount, null, null, PouchCart::taxLines($lines));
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

		$gift = null;
		if($product['is_gift_card']){
			list($gift, $errors) = PouchGiftCardSales::validate($_POST);
			if(count($errors) > 0){
				$_SESSION[PouchGiftCardSales::FORM_KEY] = array('product_id' => (int)$product['id'], 'errors' => $errors, 'fields' => array_map(function($field){
					return PouchText::input(is_string($_POST[$field] ?? null) ? $_POST[$field] : '');
				}, array_combine(array('recipient_email', 'recipient_name', 'sender_name', 'message', 'send_on'), array('recipient_email', 'recipient_name', 'sender_name', 'message', 'send_on'))));
				flash('error', 'Check who the gift card is for: '.lcfirst(reset($errors)));
				$this->redirect('/products/'.$product['slug'].($variant ? '?variant='.$variant['id'] : ''));
			}
		}
		$cart = PouchCart::fromSession();
		if($product['track_inventory'] && (int)($variant ? $variant['inventory'] : $product['inventory']) <= 0){
			flash('error', $name.' is sold out.');
			$this->redirect('/products/'.$product['slug'].($variant ? '?variant='.$variant['id'] : ''));
		}
		if(!$cart->add($product_id, $quantity, $variant ? $variant['id'] : null, $gift)){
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

	//POST /cart/discount with code: a discount code or a gift card's code
	function apply_discount(){
		$code = (string)($_POST['code'] ?? '');
		//Gift card codes are long and random, so they can't be mistaken for a discount code
		if(strlen(PouchGiftCards::normalize($code)) === PouchGiftCards::CODE_LENGTH && PouchGiftCards::find($this->db, $code) !== null){
			list($card, $reason) = PouchGiftCards::check($this->db, $code, $this->settings['currency']);
			if($card !== null && PouchCart::fromSession()->hasGiftCards()){
				flash('error', PouchGiftCardSales::NO_GIFT_CARD_PAYMENT.' Check out the gift card on its own order to use yours.');
			}elseif($card === null){
				flash('error', $reason);
			}else{
				$_SESSION[PouchGiftCards::SESSION_KEY] = $card['code_hash'];
				flash('notice', 'Gift card '.PouchGiftCards::label($card).' was applied. Its balance is '.PouchMoney::format($card['balance_cents'], $card['currency']).'.');
			}
			$this->redirect('/cart');
		}
		list($lines) = PouchCart::fromSession()->lines($this->db);
		list($discount, $reason) = PouchDiscounts::check($this->db, $_POST['code'] ?? '', PouchCart::discountable($lines), $this->settings['currency']);
		if($discount === null){
			flash('error', PouchDiscounts::normalize($_POST['code'] ?? '') === '' ? 'Enter a discount code.' : $reason);
		}else{
			$_SESSION[PouchDiscounts::SESSION_KEY] = $discount['code'];
			flash('notice', 'Discount code '.$discount['code'].' was applied: '.PouchDiscounts::describe($discount, $this->settings['currency']).'.');
		}
		$this->redirect('/cart');
	}

	//GET /cart/restore/{token}: the link in a cart reminder. Puts the saved
	//items back in this browser's cart.
	function restore(){
		$checkout = PouchCartReminders::findByToken($this->db, $this->id);
		if($checkout === null){
			flash('error', 'That cart link has expired. Your items may still be in the store.');
			$this->redirect('/products');
		}
		PouchCartReminders::restoreInto(PouchCart::fromSession(), $checkout);
		//An order from here counts as recovered by the reminder
		if(in_array($checkout['status'], array('open', 'reminded'), true)){
			$_SESSION[PouchCartReminders::SESSION_KEY] = (int)$checkout['id'];
		}
		flash('notice', 'Welcome back! Your cart is ready.');
		$this->redirect('/cart');
	}

	//GET /cart/reminders/stop/{token}: asks before stopping, so link checkers
	//in email apps can't do it by opening the link
	function stop_reminders(){
		$this->values['checkout'] = $this->reminderCheckout();
		$this->title('Stop cart reminders');
		$this->seo(array('noindex' => true));
	}

	//POST /cart/reminders/stop/confirm/{token}
	function confirm_stop_reminders(){
		$checkout = $this->reminderCheckout();
		PouchCartReminders::optOut($this->db, $checkout['email']);
		flash('notice', 'Done. We won\'t send cart reminders to '.$checkout['email'].' again.');
		$this->redirect('/products');
	}

	private function reminderCheckout(){
		$checkout = PouchCartReminders::findByToken($this->db, $this->id);
		if($checkout === null){
			$this->notFound();
		}
		return $checkout;
	}

	//POST /cart/gift-card/remove
	function remove_gift_card(){
		unset($_SESSION[PouchGiftCards::SESSION_KEY]);
		flash('notice', 'The gift card was removed.');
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
