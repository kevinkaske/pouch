<?php
//Return requests from customers. Approving or declining emails the customer;
//an approved return is refunded from the order's refund form.
class AdminReturnsController extends AdminController{
	public $post_only_actions = array('decide');

	//GET /admin/returns, with optional ?status= (open by default)
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? 'open');
		if($status !== 'open' && $status !== 'all' && !isset(PouchReturns::STATUSES[$status])){
			$status = 'open';
		}
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		list($this->values['requests'], $this->values['total_pages']) = PouchReturns::forAdmin($this->db, $status, $page);
		$this->values['status'] = $status;
		$this->values['page'] = $page;
		$this->title('Returns');
	}

	//POST /admin/returns/decide/{id} with decision (approved or declined) and response
	function decide(){
		$request = $this->findOr404('return_requests');
		$this->db->where('id', $request['order_id']);
		$number = $this->db->getValue('orders', 'number');
		$decision = PouchText::input($_POST['decision'] ?? '');
		$response = PouchText::input($_POST['response'] ?? '');
		$request = PouchReturns::find($this->db, $request['id']);
		if(PouchText::length($response) > 500){
			flash('error', 'Keep the message to the customer to 500 characters or fewer.');
		}elseif($decision === 'approved' && $request['refund_to'] === PouchReturns::EXCHANGE){
			$error = PouchExchanges::approve($this->db, $request, $response, $this->admin, $this->settings);
			if($error !== null){
				flash('error', $error.' Decline it, or ask the customer to choose something else.');
			}else{
				$this->notify('returnDecided', $request['id']);
				$replacement = PouchExchanges::replacement($this->db, PouchReturns::find($this->db, $request['id']));
				flash('notice', 'The exchange was approved, and replacement order '.$replacement['number'].' is ready to ship. The customer was emailed your return instructions. Record the return once the items arrive.');
			}
		}elseif(!PouchReturns::decide($this->db, $request, $decision, $response, $this->admin)){
			flash('error', 'This return request was already answered.');
		}else{
			$this->notify('returnDecided', $request['id']);
			flash('notice', $decision === 'approved'
				? 'The return was approved, and the customer was emailed your return instructions. Refund it once the items arrive.'
				: 'The return was declined, and the customer was emailed.');
		}
		$this->redirect('/admin/orders/'.$number);
	}
}
?>
