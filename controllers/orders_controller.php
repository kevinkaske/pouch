<?php
//The shopper's order confirmation page. The URL holds a long random token, so
//only someone with the link can see the order.
class OrdersController extends ApplicationController{
	public $post_only_actions = array('pay', 'create_return');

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
		$this->values['has_downloads'] = PouchDownloads::hasDigitalItems($this->db, $order['id']);
		$this->values['gift_cards'] = PouchGiftCardSales::forOrder($this->db, $order['id']);
		$this->values['downloads_problem'] = PouchDownloads::orderProblem($order, $this->settings);
		$this->values['downloads'] = $this->values['has_downloads'] && $this->values['downloads_problem'] === null ? PouchDownloads::forOrder($this->db, $order, $this->settings) : array();
		$this->values['returns'] = PouchReturns::forOrder($this->db, $order['id']);
		$this->values['can_return'] = PouchReturns::problem($this->db, $order, $this->settings) === null;
		$this->values['return_ends'] = PouchReturns::windowEnds($order, $this->settings);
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
