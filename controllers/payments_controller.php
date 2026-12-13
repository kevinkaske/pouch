<?php
//Webhooks from payment providers: POST /payments/webhook/{provider}. They carry
//no CSRF token or session; each provider verifies its own signature instead.
class PaymentsController extends ApplicationController{
	public $post_only_actions = array('webhook');
	public $csrf_exempt_actions = array('webhook');

	function webhook(){
		header('Content-Type: application/json');
		$provider = PouchPayments::provider((string)$this->id, $this->config);
		if($provider === null || !$provider->isConfigured()){
			$this->halt(404, json_encode(array('error' => 'Unknown payment provider.')));
		}
		try{
			$event = $provider->readWebhook((string)file_get_contents('php://input'), $_SERVER);
		}catch(PouchPaymentException $e){
			error_log('Pouch: '.$e->getMessage());
			$this->halt(400, json_encode(array('error' => 'Invalid webhook.')));
		}
		if($event !== null){
			$paid_order_id = PouchPayments::handle($this->db, $provider, $event);
			if($paid_order_id !== null){
				$this->notify('orderPlaced', $paid_order_id);
				$this->notify('giftCardsDue', $paid_order_id);
			}
		}
		$this->halt(200, json_encode(array('received' => true)));
	}
}
?>
