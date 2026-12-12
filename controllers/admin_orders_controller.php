<?php
class AdminOrdersController extends AdminController{
	public $post_only_actions = array('status');

	//GET /admin/orders, with optional ?status= and ?q= (number, email or name)
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? '');
		$q = PouchText::input($this->query_string['q'] ?? '');
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		if(isset(PouchOrders::STATUSES[$status])){
			$this->db->where('status', $status);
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
		$this->title('Orders');
	}

	//GET /admin/orders/{number}
	function show(){
		$order = $this->findOrder();
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['order'] = $order;
		$this->title('Order '.$order['number']);
	}

	//POST /admin/orders/status/{number} with status
	function status(){
		$order = $this->findOrder();
		$status = PouchText::input($_POST['status'] ?? '');
		if(PouchOrders::changeStatus($this->db, $order, $status)){
			flash('notice', 'Order '.$order['number'].' is now '.strtolower(PouchOrders::label($status)).'.'.($status === 'cancelled' ? ' Stock was returned to inventory.' : ''));
		}else{
			flash('error', 'Order '.$order['number'].' can\'t move from '.strtolower(PouchOrders::label($order['status'])).' to '.strtolower(PouchOrders::label($status)).'.');
		}
		$this->redirect('/admin/orders/'.$order['number']);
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
