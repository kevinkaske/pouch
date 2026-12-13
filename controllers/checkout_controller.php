<?php
class CheckoutController extends ApplicationController{
	public $post_only_actions = array('place', 'remember');

	//GET /checkout
	function index(){
		$customer = array(
			'email' => '', 'customer_name' => '', 'phone' => '', 'address_line1' => '', 'address_line2' => '',
			'city' => '', 'region' => '', 'postal_code' => '', 'country' => 'US', 'notes' => '',
		);
		//A signed-in shopper starts from their saved address
		if($this->customer !== null){
			$customer['email'] = $this->customer['email'];
			if(PouchCustomers::hasAddress($this->customer)){
				$customer = array_merge($customer, PouchCustomers::address($this->customer));
			}
		}
		$this->values['save_address'] = true;
		$this->prepare($customer, array(), null);
		if($this->customer !== null){
			$this->rememberCheckout($this->customer['email']);
		}
	}

	//POST /checkout/remember with email: saves the checkout for a cart reminder,
	//called by the checkout page's script when the email is filled in
	function remember(){
		header('Cache-Control: no-store');
		$this->rememberCheckout(PouchText::input($_POST['email'] ?? ''));
		$this->halt(204, '');
	}

	//GET /checkout/quote?country=&region=&shipping_rate=: the shipping choices
	//and order summary for an address, as HTML for the checkout page's script
	function quote(){
		$customer = array(
			'country' => strtoupper(PouchText::input($this->query_string['country'] ?? '')),
			'region' => PouchText::input($this->query_string['region'] ?? ''),
		);
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		if(!isset(PouchCountries::LIST[$customer['country']])){
			$this->halt(400, json_encode(array('error' => 'Unknown country')));
		}
		$customer['region'] = PouchRegions::find($customer['country'], $customer['region']) ?? (PouchRegions::has($customer['country']) ? '' : $customer['region']);
		if(!$this->quoteFor($customer, PouchText::input($this->query_string['shipping_rate'] ?? ''))){
			$this->halt(409, json_encode(array('error' => 'The cart changed', 'reload' => true)));
		}
		global $view_data;
		$view_data = $this->values;
		$html = function($partial){
			ob_start();
			storePartial($partial);
			return ob_get_clean();
		};
		$this->halt(200, json_encode(array('shipping' => $html('checkout/_shipping'), 'summary' => $html('cart/_summary'))));
	}

	//POST /checkout/place
	function place(){
		$lines = PouchCart::fromSession()->lines($this->db)[0];
		$needs_shipping = PouchCart::needsShipping($lines);
		list($customer, $errors) = PouchOrders::validateCustomer($_POST, $needs_shipping);
		$rate_id = PouchText::input($_POST['shipping_rate'] ?? '');
		$rate = null;
		if(count($errors) === 0 && $needs_shipping){
			list($rate, $problem) = PouchOrders::shippingFor($this->db, $customer, $rate_id !== '' ? $rate_id : null, PouchCart::weight($lines));
			if($rate === null){
				$errors[PouchShipping::zoneFor($this->db, $customer['country'], $customer['region']) === null ? 'country' : 'shipping_rate'] = $problem;
			}
		}
		if(count($errors) === 0){
			try{
				$provider = PouchPayments::choose($this->settings, $this->config, PouchText::input($_POST['payment_provider'] ?? ''));
				$order = PouchOrders::place($this->db, PouchCart::fromSession(), $customer, $this->settings, $provider ? $provider->id() : 'manual', $_SESSION[PouchDiscounts::SESSION_KEY] ?? null, $rate ? $rate['id'] : null, $_SESSION[PouchGiftCards::SESSION_KEY] ?? null);
				unset($_SESSION[PouchDiscounts::SESSION_KEY], $_SESSION[PouchGiftCards::SESSION_KEY]);
				$this->db->where('id', $order['id']);
				PouchCartReminders::orderPlaced($this->db, $_SESSION[PouchCartReminders::SESSION_KEY] ?? null, $this->db->getOne('orders'));
				unset($_SESSION[PouchCartReminders::SESSION_KEY]);
				if($this->customer !== null){
					//The order belongs to the account it was placed from, whatever email was typed
					$this->db->where('id', $order['id']);
					$this->db->update('orders', array('customer_id' => $this->customer['id']));
					//An order of downloads may have no street address to save
					if(!empty($_POST['save_address']) && $needs_shipping){
						PouchCustomers::saveAddress($this->db, $this->customer, $customer);
					}
				}
				//This browser may see the order page without the link from the email
				$_SESSION['pouch_last_order'] = $order['access_token'];
				$this->notify('lowStock', $order['low_stock']);
				$this->db->where('id', $order['id']);
				$order = $this->db->getOne('orders');
				if(PouchPayments::canPay($order, $this->config)){
					//Emails wait until the payment is confirmed
					$this->sendToPayment($provider, $order);
				}
				$this->notify('orderPlaced', $order['id']);
				//Only sends anything when a gift card paid for the order in full
				$this->notify('giftCardsDue', $order['id']);
				$this->redirect('/orders/'.$order['access_token']);
			}catch(PouchCheckoutException $e){
				flash('error', $e->getMessage());
				$this->redirect('/cart');
			}
		}
		//Show the form again with the shopper's answers (views/checkout/place.php)
		if(!isset($errors['email'])){
			$this->rememberCheckout($customer['email']);
		}
		$this->values['save_address'] = !empty($_POST['save_address']);
		$this->prepare($customer, $errors, $rate_id);
	}

	private function rememberCheckout($email){
		if(!PouchCartReminders::enabled($this->settings)){
			return;
		}
		$cart = PouchCart::fromSession();
		list($lines, $subtotal) = $cart->lines($this->db);
		if(count($lines) === 0){
			return;
		}
		$id = PouchCartReminders::remember($this->db, $this->settings, $email, $this->customer !== null ? (int)$this->customer['id'] : null, $cart->items(), $subtotal, $_SESSION[PouchCartReminders::SESSION_KEY] ?? null);
		if($id !== null){
			$_SESSION[PouchCartReminders::SESSION_KEY] = $id;
		}
	}

	private function sendToPayment(PouchPaymentProvider $provider, array $order){
		try{
			$this->redirect(PouchPayments::start($this->db, $provider, $order, $this->settings), true);
		}catch(PouchPaymentException $e){
			error_log('Pouch: '.$e->getMessage());
			flash('error', 'Your order is saved, but we couldn\'t open the payment page. Please try again in a moment.');
			$this->redirect('/orders/'.$order['access_token']);
		}
	}

	private function prepare(array $customer, array $errors, $rate_id){
		if(!$this->quoteFor($customer, $rate_id)){
			$this->redirect('/cart');
		}
		$this->values['customer'] = $customer;
		$this->values['errors'] = $errors;
		$this->values['cart_reminders'] = PouchCartReminders::enabled($this->settings);
		//The online payment choices, as id => provider; none means manual payment
		$this->values['pay_options'] = $this->values['totals']['due_cents'] > 0 ? PouchPayments::enabled($this->settings, $this->config) : array();
		$choice = PouchText::input($_POST['payment_provider'] ?? '');
		$this->values['pay_choice'] = isset($this->values['pay_options'][$choice]) ? $choice : array_key_first($this->values['pay_options']);
		$this->title('Checkout');
		$this->seo(array('noindex' => true));
	}

	//Sets lines, discount, shipping rates, the chosen rate and totals for an
	//address. False (with a flash message) when the cart can't be checked out.
	private function quoteFor(array $customer, $rate_id){
		$cart = PouchCart::fromSession();
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		if(count($lines) === 0 || count($notices) > 0){
			if(count($notices) > 0){
				flash('error', implode(' ', $notices));
			}
			return false;
		}
		list($discount, $reason) = $this->cartDiscount(PouchCart::discountable($lines));
		if($reason !== null){
			flash('error', $reason.' It was removed from your cart.');
			return false;
		}
		list($gift_card, $reason) = $this->cartGiftCard();
		if($reason !== null){
			flash('error', $reason.' It was removed from your cart.');
			return false;
		}
		$needs_shipping = PouchCart::needsShipping($lines);
		$zone = $needs_shipping ? PouchShipping::zoneFor($this->db, $customer['country'], $customer['region']) : null;
		$weight = PouchCart::weight($lines);
		$rates = $zone ? PouchShipping::available($zone['rates'], $weight) : array();
		$rate = PouchShipping::choose($rates, $rate_id !== null && $rate_id !== '' ? $rate_id : null) ?? ($rates[0] ?? null);
		$this->values['needs_shipping'] = $needs_shipping;
		$tax_rates = PouchTaxes::ratesFor($this->db, $customer['country'], $customer['region'], array_column($lines, 'tax_class_id'));
		$this->values['lines'] = $lines;
		$this->values['discount'] = $discount;
		$this->values['rates'] = $rates;
		$this->values['rate'] = $rate;
		$this->values['ships_to'] = $zone !== null || !$needs_shipping;
		$this->values['country_name'] = PouchCountries::LIST[$customer['country']] ?? $customer['country'];
		$this->values['too_heavy'] = $needs_shipping && $zone !== null && count($rates) === 0;
		$this->values['totals'] = PouchTotals::calculate($subtotal, $this->settings, $discount, $rate, $tax_rates, PouchCart::taxLines($lines));
		$this->values['goods_cents'] = $subtotal - $this->values['totals']['discount_cents'];
		$this->values['gift_card'] = $gift_card;
		$this->values['totals']['gift_card_cents'] = PouchGiftCards::applied($gift_card, $this->values['totals']['total_cents']);
		$this->values['totals']['due_cents'] = $this->values['totals']['total_cents'] - $this->values['totals']['gift_card_cents'];
		return true;
	}
}
?>
