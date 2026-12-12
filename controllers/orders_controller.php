<?php
//The shopper's order confirmation page. The URL holds a long random token, so
//only someone with the link can see the order.
class OrdersController extends ApplicationController{
	//GET /orders/{access_token}
	function show(){
		$token = (string)$this->id;
		if(preg_match('/^[a-f0-9]{64}$/', $token) !== 1){
			$this->notFound();
		}
		$this->db->where('access_token', $token);
		$order = $this->db->getOne('orders');
		if(!$order){
			$this->notFound();
		}
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['order'] = $order;
		$this->values['just_placed'] = ($_SESSION['pouch_last_order'] ?? null) === $token;
		unset($_SESSION['pouch_last_order']);
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		$this->title('Order '.$order['number']);
		$this->seo(array('noindex' => true));
	}
}
?>
