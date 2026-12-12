<?php
class AdminOrdersController extends AdminController{
	public $post_only_actions = array('status', 'tracking', 'note');

	//GET /admin/orders, with optional ?status= and ?q= (number, email or name)
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? '');
		$q = PouchText::input($this->query_string['q'] ?? '');
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		if(isset(PouchOrders::STATUSES[$status])){
			$this->db->where('status', $status);
		}
		$customer = null;
		if(ctype_digit((string)($this->query_string['customer'] ?? ''))){
			$customer = PouchCustomers::find($this->db, (int)$this->query_string['customer']);
		}
		if($customer !== null){
			$this->db->where('customer_id', $customer['id']);
		}
		if($q !== ''){
			$like = '%'.addcslashes($q, '%_\\').'%';
			$this->db->where('(number = ? OR email LIKE ? OR customer_name LIKE ?)', array(ltrim($q, '#'), $like, $like));
		}
		$this->db->orderBy('created_at', 'desc');
		$this->db->pageLimit = 50;
		$this->values['orders'] = $this->db->paginate('orders', $page);
		$this->values['total_pages'] = (int)$this->db->totalPages;
		$this->values['page'] = $page;
		$this->values['status'] = $status;
		$this->values['q'] = $q;
		$this->values['customer'] = $customer;
		$this->title('Orders');
	}

	//GET /admin/orders/export, with optional ?status=: orders as CSV
	function export(){
		$status = PouchText::input($this->query_string['status'] ?? '');
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="pouch-orders'.(isset(PouchOrders::STATUSES[$status]) ? '-'.$status : '').'-'.date('Y-m-d').'.csv"');
		$this->halt(200, PouchCsv::build(PouchOrderCsv::HEADER, PouchOrderCsv::rows($this->db, $status)));
	}

	//GET /admin/orders/{number}
	function show(){
		$order = $this->findOrder();
		$this->showOrder($order, array(), array());
	}

	//POST /admin/orders/status/{number} with status
	function status(){
		$order = $this->findOrder();
		$status = PouchText::input($_POST['status'] ?? '');
		$tracking = array();
		if($status === 'fulfilled'){
			list($tracking, $errors) = PouchOrders::validateTracking($_POST);
			if(count($errors) > 0){
				//Show the order again with the fulfillment form's errors (views/admin_orders/status.php)
				$this->showOrder($order, $errors, $tracking);
				return;
			}
		}
		if(PouchOrders::changeStatus($this->db, $order, $status, $this->admin, $tracking)){
			if($status === 'fulfilled'){
				$this->notify('orderShipped', $order['id']);
			}
			flash('notice', 'Order '.$order['number'].' is now '.strtolower(PouchOrders::label($status)).'.'.($status === 'cancelled' ? ' Stock was returned to inventory.' : ''));
		}else{
			flash('error', 'Order '.$order['number'].' can\'t move from '.strtolower(PouchOrders::label($order['status'])).' to '.strtolower(PouchOrders::label($status)).'.');
		}
		$this->redirect('/admin/orders/'.$order['number']);
	}

	//POST /admin/orders/tracking/{number}: change tracking on a fulfilled order
	function tracking(){
		$order = $this->findOrder();
		if($order['status'] !== 'fulfilled'){
			flash('error', 'Tracking can only be changed on fulfilled orders.');
			$this->redirect('/admin/orders/'.$order['number']);
		}
		list($tracking, $errors) = PouchOrders::validateTracking($_POST);
		if(count($errors) > 0){
			$this->showOrder($order, $errors, $tracking);
			return;
		}
		PouchOrders::updateTracking($this->db, $order, $tracking, $this->admin);
		flash('notice', 'Tracking details were saved.');
		$this->redirect('/admin/orders/'.$order['number']);
	}

	//POST /admin/orders/note/{number}: add an internal note to the timeline
	function note(){
		$order = $this->findOrder();
		$error = PouchOrders::addNote($this->db, $order, $_POST['note'] ?? '', $this->admin);
		if($error !== null){
			$this->showOrder($order, array('note' => $error), array(), $_POST['note'] ?? '');
			return;
		}
		flash('notice', 'Your note was added.');
		$this->redirect('/admin/orders/'.$order['number'].'#timeline');
	}

	//Everything the order page needs. Error-free actions redirect instead.
	private function showOrder(array $order, array $errors, array $tracking, $note = ''){
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['events'] = PouchOrders::events($this->db, $order['id']);
		$this->values['order'] = $order;
		$this->values['errors'] = $errors;
		$this->values['tracking'] = count($tracking) > 0 ? $tracking : array(
			'tracking_carrier' => (string)$order['tracking_carrier'],
			'tracking_number' => (string)$order['tracking_number'],
			'tracking_url' => (string)$order['tracking_url'],
		);
		$this->values['note'] = is_string($note) ? $note : '';
		$this->title('Order '.$order['number']);
	}

	private function findOrder(){
		$this->db->where('number', (string)$this->id);
		$order = $this->db->getOne('orders');
		if(!$order){
			$this->notFound();
		}
		return $order;
	}
}
?>
