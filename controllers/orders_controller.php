<?php
//The shopper's order confirmation page. The URL holds a long random token, so
//only someone with the link can see the order.
class OrdersController extends ApplicationController{
	public $post_only_actions = array('pay', 'create_return', 'create_review');

	//GET /orders/{access_token}
	function show(){
		$order = $this->findOrder();
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['order'] = $order;
		$this->values['just_placed'] = ($_SESSION['pouch_last_order'] ?? null) === $order['access_token'];
		unset($_SESSION['pouch_last_order']);
		$provider = PouchPayments::forOrder($order, $this->config);
		$this->values['pay_with'] = PouchPayments::canPay($order, $this->config) ? $provider->name() : null;
		//Back from the payment page before the payment service has told us
		$this->values['confirming_payment'] = $this->values['pay_with'] !== null && ($_GET['payment'] ?? '') === 'done';
		$this->values['has_downloads'] = PouchDownloads::expectsFiles($this->db, $order['id']) || count(PouchDownloads::forOrder($this->db, $order, $this->settings)) > 0;
		$this->values['gift_cards'] = PouchGiftCardSales::forOrder($this->db, $order['id']);
		$this->values['downloads_problem'] = PouchDownloads::orderProblem($order, $this->settings);
		$this->values['downloads'] = $this->values['has_downloads'] && $this->values['downloads_problem'] === null ? PouchDownloads::forOrder($this->db, $order, $this->settings) : array();
		$this->values['software'] = PouchReleases::forOrder($this->db, $order, $this->settings, $this->config);
		$this->values['returns'] = PouchReturns::forOrder($this->db, $order['id']);
		$this->values['can_return'] = PouchReturns::problem($this->db, $order, $this->settings) === null;
		$this->values['return_ends'] = PouchReturns::windowEnds($order, $this->settings);
		$this->values['to_review'] = PouchReviews::enabled($this->settings) ? count(PouchReviews::unreviewed($this->db, $order)) : 0;
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		$this->title('Order '.$order['number']);
		$this->seo(array('noindex' => true));
	}

	//POST /orders/pay/{access_token}: back to the payment page
	function pay(){
		$order = $this->findOrder();
		if(!PouchPayments::canPay($order, $this->config)){
			$this->redirect('/orders/'.$order['access_token']);
		}
		try{
			$this->redirect(PouchPayments::start($this->db, PouchPayments::forOrder($order, $this->config), $order, $this->settings), true);
		}catch(PouchPaymentException $e){
			error_log('Pouch: '.$e->getMessage());
			flash('error', 'We couldn\'t open the payment page. Please try again in a moment.');
			$this->redirect('/orders/'.$order['access_token']);
		}
	}

	//GET /orders/reviews/{access_token}: review what's on the order
	function reviews(){
		$order = $this->reviewableOrder();
		$this->reviewForm($order, null, array(), array());
	}

	//POST /orders/review/create/{access_token} with product_id, rating, title, body and name
	function create_review(){
		$order = $this->reviewableOrder();
		$product_id = (int)($_POST['product_id'] ?? 0);
		list($clean, $errors) = PouchReviews::validate($_POST);
		if(count($errors) === 0){
			$review_id = PouchReviews::create($this->db, $order, $product_id, $clean);
			if($review_id !== null){
				$this->notify('reviewSubmitted', $review_id);
				flash('notice', 'Thanks for your review! It\'ll show on the product page once we\'ve checked it.');
			}else{
				flash('error', 'You\'ve already reviewed that product.');
			}
			$this->redirect('/orders/reviews/'.$order['access_token']);
		}
		$this->reviewForm($order, $product_id, $clean, $errors);
	}

	private function reviewableOrder(){
		$order = $this->findOrder();
		if(!PouchReviews::enabled($this->settings)){
			$this->notFound();
		}
		if(count(PouchReviews::reviewable($this->db, $order)) === 0){
			flash('error', $order['status'] === 'fulfilled' ? 'There\'s nothing on this order to review.' : 'You can review your items once your order has shipped.');
			$this->redirect('/orders/'.$order['access_token']);
		}
		return $order;
	}

	//$product_id is the product whose form was sent back with $errors
	private function reviewForm(array $order, $product_id, array $fields, array $errors){
		$this->values['order'] = $order;
		$this->values['reviewable'] = PouchReviews::reviewable($this->db, $order);
		$this->values['failed_product'] = $product_id;
		$this->values['fields'] = $fields + array('rating' => 0, 'title' => '', 'body' => '', 'name' => PouchReviews::displayName($order['customer_name']));
		$this->values['errors'] = $errors;
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		$this->title('Review your order');
		$this->seo(array('noindex' => true));
	}

	//GET /orders/return/{access_token}: the return request form
	function request_return(){
		$order = $this->returnableOrder();
		$this->returnForm($order, array('quantity' => array(), 'reason' => '', 'refund_to' => 'original', 'exchange' => array()), array());
	}

	//POST /orders/return/create/{access_token}
	function create_return(){
		$order = $this->returnableOrder();
		list($clean, $errors) = PouchReturns::validate($this->db, $order, $_POST);
		if(count($errors) === 0){
			$request_id = PouchReturns::create($this->db, $order, $clean);
			$this->notify('returnRequested', $request_id);
			flash('notice', 'Thanks, we\'ve got your return request. We\'ll email you once we\'ve looked at it.');
			$this->redirect('/orders/'.$order['access_token']);
		}
		$this->returnForm($order, array(
			'quantity' => isset($_POST['quantity']) && is_array($_POST['quantity']) ? $_POST['quantity'] : array(),
			'reason' => $clean['reason'],
			'refund_to' => $clean['refund_to'],
			'exchange' => isset($_POST['exchange']) && is_array($_POST['exchange']) ? $_POST['exchange'] : array(),
		), $errors);
	}

	private function returnableOrder(){
		$order = $this->findOrder();
		$problem = PouchReturns::problem($this->db, $order, $this->settings);
		if($problem !== null){
			flash('error', $problem);
			$this->redirect('/orders/'.$order['access_token']);
		}
		return $order;
	}

	private function returnForm(array $order, array $fields, array $errors){
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['returnable'] = PouchReturns::returnable($this->db, $order['id']);
		$this->values['order'] = $order;
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		$this->values['return_ends'] = PouchReturns::windowEnds($order, $this->settings);
		$this->values['exchange_choices'] = PouchExchanges::choices($this->db, $order);
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		$this->title('Return items from order '.$order['number']);
		$this->seo(array('noindex' => true));
	}

	private function findOrder(){
		$token = (string)$this->id;
		if(preg_match('/^[a-f0-9]{64}$/', $token) !== 1){
			$this->notFound();
		}
		$this->db->where('access_token', $token);
		$order = $this->db->getOne('orders');
		if(!$order){
			$this->notFound();
		}
		return $order;
	}
}
?>
