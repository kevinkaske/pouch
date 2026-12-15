<?php
//Payment providers talk to Pouch here. Webhooks (POST /payments/webhook/{provider})
//carry no CSRF token or session; each provider verifies its own signature
//instead. Shoppers come back to /payments/complete/{provider} from providers
//where Pouch takes the payment once they've approved it (PayPal).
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
		}catch(PouchPaymentUnknownException $e){
			//Trusted, but it couldn't be read now (the provider didn't answer a lookup): send it again
			error_log('Pouch: '.$e->getMessage());
			$this->halt(503, json_encode(array('error' => 'Try again later.')));
		}catch(PouchPaymentException $e){
			error_log('Pouch: '.$e->getMessage());
			$this->halt(400, json_encode(array('error' => 'Invalid webhook.')));
		}
		if($event !== null){
			try{
				$paid_order_id = PouchPayments::handle($this->db, $provider, $event);
			}catch(PouchPaymentException $e){
				//Taking an approved payment failed: the provider sends the webhook again later
				error_log('Pouch: '.$e->getMessage());
				$this->halt(503, json_encode(array('error' => 'Try again later.')));
			}
			$this->paid($paid_order_id);
		}
		$this->halt(200, json_encode(array('received' => true)));
	}

	//GET /payments/complete/{provider}?order={access token}&token={the provider's
	//order id, or left out for the order's latest attempt}: the shopper approved the
	//payment on the provider's page
	function complete(){
		$provider = PouchPayments::provider((string)$this->id, $this->config);
		$token = (string)($this->query_string['order'] ?? '');
		if(!($provider instanceof PouchCapturingProvider) || !$provider->isConfigured() || preg_match('/^[a-f0-9]{64}$/', $token) !== 1){
			$this->notFound();
		}
		$this->db->where('access_token', $token);
		$order = $this->db->getOne('orders');
		if(!$order){
			$this->notFound();
		}
		try{
			list($outcome, $paid_order_id) = PouchPayments::complete($this->db, $provider, $order, (string)($this->query_string['token'] ?? ''));
		}catch(PouchPaymentException $e){
			error_log('Pouch: '.$e->getMessage());
			$outcome = 'pending';
			$paid_order_id = null;
		}
		$this->paid($paid_order_id);
		if($outcome === 'failed'){
			flash('error', $provider->name().' couldn\'t take the payment. Please try again, or choose another way to pay in '.$provider->name().'.');
			$this->redirect('/orders/'.$order['access_token']);
		}
		$this->redirect('/orders/'.$order['access_token'].($outcome === 'pending' ? '?payment=done' : ''));
	}

	private function paid($order_id){
		if($order_id !== null){
			$this->notify('orderPlaced', $order_id);
			$this->notify('giftCardsDue', $order_id);
		}
	}
}
?>
