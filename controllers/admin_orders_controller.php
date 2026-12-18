<?php
class AdminOrdersController extends AdminController{
	public $post_only_actions = array('status', 'tracking', 'note', 'create_refund', 'resolve_refund', 'access');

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
			}elseif($status === 'paid'){
				if(PouchDownloads::hasDigitalItems($this->db, $order['id'])){
					$this->notify('downloadsReady', $order['id']);
				}
				$this->notify('giftCardsDue', $order['id']);
			}
			$this->db->where('id', $order['id']);
			$now = $this->db->getValue('orders', 'status');
			flash('notice', 'Order '.$order['number'].' is now '.strtolower(PouchOrders::label($status)).'.'.($status === 'cancelled' ? ' Stock was returned to inventory.' : '')
				.($now === 'fulfilled' && $status === 'paid' ? ' Nothing on it ships, so it was fulfilled too.' : ''));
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
	//GET /admin/orders/refund/{number}: the refund and return form
	function refund(){
		$order = $this->refundableOrder();
		//An order paid only by gift card can only be refunded as store credit
		$to = PouchRefunds::remainingToOriginal($this->db, $order) > 0 ? 'original' : PouchRefunds::STORE_CREDIT;
		$fields = array('amount' => '', 'quantity' => array(), 'reason' => '', 'restock' => true, 'notify' => true, 'to' => $to, 'return' => null);
		//Refunding an approved return: its items, what they cost, and how the customer wanted it back
		$request = $this->approvedReturn($order, $this->query_string['return'] ?? null);
		if($request !== null){
			$fields['return'] = (int)$request['id'];
			$fields['quantity'] = PouchReturns::quantities($request);
			$fields['amount'] = PouchMoney::toDecimalString(PouchReturns::suggestedAmount($this->db, $order, $request));
			$fields['reason'] = 'Returned: '.$request['reason'];
			if($request['refund_to'] === PouchRefunds::STORE_CREDIT){
				$fields['to'] = PouchRefunds::STORE_CREDIT;
			}
			//An exchange: only a cheaper replacement's difference goes back
			if($request['refund_to'] === PouchReturns::EXCHANGE){
				$fields['amount'] = (int)$request['exchange_refund_cents'] > 0 ? PouchMoney::toDecimalString((int)$request['exchange_refund_cents']) : '';
				$fields['reason'] = 'Exchanged: '.$request['reason'];
			}
		}
		$this->refundForm($order, $fields, array());
	}

	//POST /admin/orders/refund/create/{number}
	function create_refund(){
		$order = $this->refundableOrder();
		list($clean, $errors) = PouchRefunds::validate($this->db, $order, $_POST);
		if(count($errors) === 0){
			$provider = $order['payment_method'] !== 'manual' ? PouchPayments::forOrder($order, $this->config) : null;
			if($clean['to'] === 'original' && $order['payment_method'] !== 'manual' && $clean['amount_cents'] > 0 && !($provider instanceof PouchRefundingProvider)){
				$errors['amount'] = 'Pouch can\'t refund this payment, because its payment provider isn\'t set up or can\'t make refunds. Refund it with the provider, then record any returned items here with no amount.';
			}else{
				$request = $this->approvedReturn($order, $_POST['return'] ?? null);
				$clean['return_request_id'] = $request !== null ? (int)$request['id'] : null;
				list($refund_id, $error, $code) = PouchRefunds::create($this->db, $order, $clean, $this->admin, $provider instanceof PouchRefundingProvider ? $provider : null);
				if($error === null){
					//The return is closed and the customer emailed with the refund itself
					$amount = PouchMoney::format($clean['amount_cents'], $order['currency']);
					$this->db->where('id', $refund_id);
					$refund = $this->db->getOne('refunds');
					if(PouchRefunds::awaitingProvider($refund)){
						flash('notice', 'The refund of '.$amount.' was sent, but no answer came back yet. Pouch will check again within the hour; the order\'s timeline will show when it goes through.');
					}elseif($code !== null){
						//The only time the new card's code can be shown
						flash('notice', 'Refunded '.$amount.' on order '.$order['number'].' as store credit on a new gift card, code '.$code.'.'.($clean['notify'] ? ' The customer was emailed the code.' : ' Give the customer this code: it isn\'t shown again.'));
					}else{
						flash('notice', $clean['amount_cents'] > 0
							? 'Refunded '.$amount.' on order '.$order['number'].($clean['to'] === PouchRefunds::STORE_CREDIT ? ' as store credit on the customer\'s gift card.' : '.')
							: 'The return on order '.$order['number'].' was recorded.');
					}
					$this->redirect('/admin/orders/'.$order['number']);
				}
				$errors['amount'] = $error;
			}
		}
		$this->refundForm($order, array(
			'amount' => PouchText::input($_POST['amount'] ?? ''),
			'quantity' => isset($_POST['quantity']) && is_array($_POST['quantity']) ? $_POST['quantity'] : array(),
			'reason' => PouchText::input($_POST['reason'] ?? ''),
			'restock' => !empty($_POST['restock']),
			'notify' => !empty($_POST['notify']),
			'to' => ($_POST['to'] ?? '') === PouchRefunds::STORE_CREDIT ? PouchRefunds::STORE_CREDIT : 'original',
			'return' => ($request = $this->approvedReturn($order, $_POST['return'] ?? null)) !== null ? (int)$request['id'] : null,
		), $errors);
	}

	//An approved return request on this order, from a form or link, or null
	private function approvedReturn(array $order, $id){
		if(!is_string($id) || !ctype_digit($id)){
			return null;
		}
		$request = PouchReturns::find($this->db, (int)$id);
		return $request !== null && (int)$request['order_id'] === (int)$order['id'] && $request['status'] === 'approved' ? $request : null;
	}

	private function refundableOrder(){
		$order = $this->findOrder();
		if(!PouchRefunds::canRefund($order)){
			flash('error', $order['paid_at'] === null ? 'Order '.$order['number'].' hasn\'t been paid, so there\'s nothing to refund.' : 'Order '.$order['number'].' has been refunded in full.');
			$this->redirect('/admin/orders/'.$order['number']);
		}
		return $order;
	}

	private function refundForm(array $order, array $fields, array $errors){
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['returnable'] = PouchRefunds::returnable($this->db, $order['id']);
		$this->values['order'] = $order;
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		$provider = $order['payment_method'] !== 'manual' ? PouchPayments::forOrder($order, $this->config) : null;
		$this->values['provider'] = $provider instanceof PouchRefundingProvider ? $provider : null;
		$this->values['to_original'] = PouchRefunds::remainingToOriginal($this->db, $order);
		$this->title('Refund order '.$order['number']);
	}

	private function showOrder(array $order, array $errors, array $tracking, $note = ''){
		$this->db->where('order_id', $order['id']);
		$this->values['items'] = $this->db->get('order_items');
		$this->values['refunds'] = PouchRefunds::forOrder($this->db, $order['id']);
		$this->values['returns'] = PouchReturns::forOrder($this->db, $order['id']);
		$this->values['gift_card'] = $order['gift_card_id'] !== null ? PouchGiftCards::findById($this->db, $order['gift_card_id']) : null;
		$this->values['events'] = PouchOrders::events($this->db, $order['id']);
		$this->values['downloads'] = PouchDownloads::forOrder($this->db, $order, $this->settings);
		$this->values['software'] = PouchReleases::forOrder($this->db, $order, $this->settings, $this->config);
		$this->values['software_downloads'] = PouchReleases::downloadsFor($this->db, $order['id']);
		$this->values['gift_cards'] = PouchGiftCardSales::forOrder($this->db, $order['id']);
		$this->values['exchange_of'] = PouchExchanges::originalNumber($this->db, $order);
		$this->values['downloads_problem'] = PouchDownloads::orderProblem($order, $this->settings);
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

	//POST /admin/orders/access/{order item id} with allow=1 or 0: turns the
	//downloads of software someone bought back on, or off
	function access(){
		$item = $this->findOr404('order_items');
		$this->db->where('id', $item['order_id']);
		$order = $this->db->getOne('orders');
		$allow = ($_POST['allow'] ?? '') === '1';
		if(PouchReleases::setRevoked($this->db, $item, !$allow, $this->admin)){
			flash('notice', 'Downloads of '.$item['name'].' were turned '.($allow ? 'back on.' : 'off for this order.'));
		}
		$this->redirect('/admin/orders/'.$order['number'].'#software-heading');
	}

	//POST /admin/orders/resolve-refund/{refund id} with went_through=1 or 0: for
	//a refund Pouch stopped sending again, after checking it with the provider
	function resolve_refund(){
		$refund = $this->findOr404('refunds');
		$this->db->where('id', $refund['order_id']);
		$order = $this->db->getOne('orders');
		$went_through = ($_POST['went_through'] ?? '') === '1';
		if($refund['resend_stopped_at'] === null || !PouchRefunds::resolve($this->db, $refund, $went_through, $this->admin)){
			flash('error', 'That refund isn\'t waiting to be checked any more.');
		}else{
			flash('notice', $went_through ? 'The refund was recorded as made.' : 'The refund was recorded as not made. You can refund the order again.');
		}
		$this->redirect('/admin/orders/'.$order['number'].'#refunds-heading');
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
