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
				$order = PouchOrders::place($this->db, PouchCart::fromSession(), $customer, $this->settings);
				//This browser may see the order page without the link from the email
				$_SESSION['pouch_last_order'] = $order['access_token'];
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

	private function prepare(array $customer, array $errors){
		$cart = PouchCart::fromSession();
		list($lines, $subtotal, $notices) = $cart->lines($this->db);
		if(count($lines) === 0 || count($notices) > 0){
			if(count($notices) > 0){
				flash('error', implode(' ', $notices));
			}
			$this->redirect('/cart');
		}
		$this->values['lines'] = $lines;
		$this->values['totals'] = PouchTotals::calculate($subtotal, $this->settings);
		$this->values['customer'] = $customer;
		$this->values['errors'] = $errors;
		$this->title('Checkout');
		$this->seo(array('noindex' => true));
	}
}
?>
