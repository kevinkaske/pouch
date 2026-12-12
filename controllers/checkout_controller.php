<?php
class CheckoutController extends ApplicationController{
	public $post_only_actions = array('place');

	//GET /checkout
	function index(){
		$this->prepare(array(
			'email' => '', 'customer_name' => '', 'phone' => '', 'address_line1' => '', 'address_line2' => '',
			'city' => '', 'region' => '', 'postal_code' => '', 'country' => 'US', 'notes' => '',
		), array());
	}

	//POST /checkout/place
	function place(){
		list($customer, $errors) = PouchOrders::validateCustomer($_POST);
		if(count($errors) === 0){
			try{
				$provider = PouchPayments::active($this->settings, $this->config);
				$order = PouchOrders::place($this->db, PouchCart::fromSession(), $customer, $this->settings, $provider ? $provider->id() : 'manual', $_SESSION[PouchDiscounts::SESSION_KEY] ?? null);
				unset($_SESSION[PouchDiscounts::SESSION_KEY]);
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
				$this->redirect('/orders/'.$order['access_token']);
			}catch(PouchCheckoutException $e){
				flash('error', $e->getMessage());
				$this->redirect('/cart');
			}
		}
		//Show the form again with the shopper's answers (views/checkout/place.php)
		$this->prepare($customer, $errors);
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

	private function prepare(array $customer, array $errors){
		$cart = PouchCart::fromSession();
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		if(count($lines) === 0 || count($notices) > 0){
			if(count($notices) > 0){
				flash('error', implode(' ', $notices));
			}
			$this->redirect('/cart');
		}
		list($discount, $reason) = $this->cartDiscount($subtotal);
		if($reason !== null){
			flash('error', $reason.' It was removed from your cart.');
			$this->redirect('/cart');
		}
		$this->values['lines'] = $lines;
		$this->values['discount'] = $discount;
		$this->values['totals'] = PouchTotals::calculate($subtotal, $this->settings, $discount);
		$this->values['customer'] = $customer;
		$this->values['errors'] = $errors;
		$provider = PouchPayments::active($this->settings, $this->config);
		$this->values['pay_online'] = $provider !== null && $this->values['totals']['total_cents'] > 0 ? $provider->name() : null;
		$this->title('Checkout');
		$this->seo(array('noindex' => true));
	}
}
?>
