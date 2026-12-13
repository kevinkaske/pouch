<?php
//Return requests: a customer asks to send items back from their order page,
//within the store's return window. The store approves (with instructions) or
//declines, and refunds an approved return with the usual refund form.
final class PouchReturns{
	const STATUSES = array(
		'requested' => 'Requested',
		'approved' => 'Approved',
		'declined' => 'Declined',
		'refunded' => 'Refunded',
	);
	//Waiting on the store: to decide, or to refund
	const OPEN = array('requested', 'approved');

	//The last day a return can be asked for, as Y-m-d H:i:s, or null when this
	//order can't be returned online (not paid, or the store's window is 0)
	public static function windowEnds(array $order, array $settings){
		$days = (int)($settings['return_window_days'] ?? 0);
		$from = $order['fulfilled_at'] ?? null ?: ($order['paid_at'] ?? null);
		if($days <= 0 || $from === null || !in_array($order['status'], array('paid', 'fulfilled'), true)){
			return null;
		}
		return date('Y-m-d H:i:s', strtotime($from.' +'.$days.' days'));
	}

	//Why the customer can't ask for a return now, or null when they can
	public static function problem($db, array $order, array $settings, $now = null){
		$ends = self::windowEnds($order, $settings);
		if($ends === null){
			return 'This order can\'t be returned online.';
		}
		if(($now ?? date('Y-m-d H:i:s')) > $ends){
			return 'The return window for this order closed on '.formatDate($ends, false).'.';
		}
		if(self::open($db, $order['id']) !== null){
			return 'There\'s already a return request for this order.';
		}
		$returnable = self::returnable($db, $order['id']);
		if(count($returnable) === 0 && PouchDownloads::hasDigitalItems($db, $order['id'])){
			return 'Downloads can\'t be returned. Contact us if there\'s a problem with your files.';
		}
		if(PouchRefunds::remaining($order) <= 0 || array_sum($returnable) === 0){
			return 'Everything on this order has been returned or refunded.';
		}
		return null;
	}

	//What a customer can send back: PouchRefunds::returnable() without
	//downloads, which the store can still refund itself
	public static function returnable($db, $order_id){
		$returnable = PouchRefunds::returnable($db, $order_id);
		$db->where('order_id', (int)$order_id);
		$db->where('is_digital', 1);
		foreach($db->getValue('order_items', 'id', null) ?: array() as $digital_id){
			unset($returnable[(int)$digital_id]);
		}
		return $returnable;
	}

	//The order's request that's still waiting on the store, or null
	public static function open($db, $order_id){
		$db->where('order_id', (int)$order_id);
		$db->where('status', self::OPEN, 'IN');
		$db->orderBy('id', 'desc');
		return $db->getOne('return_requests') ?: null;
	}

	//An order's requests, newest first, each with its items
	public static function forOrder($db, $order_id){
		$db->join('admin_users a', 'a.id = r.admin_user_id', 'LEFT');
		$db->where('r.order_id', (int)$order_id);
		$db->orderBy('r.id', 'desc');
		$requests = $db->get('return_requests r', null, array('r.*', 'a.name AS admin_name'));
		foreach($requests as &$request){
			$request['items'] = self::items($db, $request['id']);
		}
		return $requests;
	}

	public static function items($db, $request_id){
		return $db->rawQuery('SELECT ri.quantity, ri.order_item_id, i.name, i.variant_name FROM return_request_items ri
			JOIN order_items i ON i.id = ri.order_item_id WHERE ri.return_request_id = ? ORDER BY ri.id', array((int)$request_id));
	}

	//order_item_id => quantity, for prefilling the refund form
	public static function quantities(array $request){
		$quantities = array();
		foreach($request['items'] as $item){
			$quantities[(int)$item['order_item_id']] = (int)$item['quantity'];
		}
		return $quantities;
	}

	//Validates the customer's form: quantity[order_item_id], reason and
	//refund_to. Returns array($clean, $errors).
	public static function validate($db, array $order, array $input){
		$errors = array();
		$clean = array(
			'items' => array(),
			'reason' => PouchText::input($input['reason'] ?? ''),
			'refund_to' => ($input['refund_to'] ?? '') === PouchRefunds::STORE_CREDIT ? PouchRefunds::STORE_CREDIT : 'original',
		);
		$quantities = isset($input['quantity']) && is_array($input['quantity']) ? $input['quantity'] : array();
		foreach(self::returnable($db, $order['id']) as $item_id => $left){
			$value = PouchText::input((string)($quantities[$item_id] ?? '0'));
			if($value === '' || $value === '0'){
				continue;
			}
			if(preg_match('/^\d{1,5}$/', $value) !== 1 || (int)$value > $left){
				$errors['quantity'] = 'Choose no more of each item than you ordered.';
				continue;
			}
			$clean['items'][$item_id] = (int)$value;
		}
		if(!isset($errors['quantity']) && count($clean['items']) === 0){
			$errors['quantity'] = 'Choose the items you\'d like to return.';
		}
		if($clean['reason'] === '' || PouchText::length($clean['reason']) > 500){
			$errors['reason'] = 'Tell us why you\'re returning them, in up to 500 characters.';
		}
		return array($clean, $errors);
	}

	public static function create($db, array $order, array $clean){
		$now = date('Y-m-d H:i:s');
		$db->startTransaction();
		try{
			$id = (int)$db->insert('return_requests', array(
				'order_id' => (int)$order['id'],
				'status' => 'requested',
				'refund_to' => $clean['refund_to'],
				'reason' => $clean['reason'],
				'created_at' => $now,
				'updated_at' => $now,
			));
			foreach($clean['items'] as $item_id => $quantity){
				$db->insert('return_request_items', array('return_request_id' => $id, 'order_item_id' => (int)$item_id, 'quantity' => (int)$quantity));
			}
			PouchOrders::addEvent($db, $order['id'], 'return', 'The customer asked to return '.self::describeItems(self::items($db, $id)).', for '.self::refundToLabel($clean['refund_to']).'. Reason: '.$clean['reason']);
			PouchWebhooks::returnEvent($db, $id, 'return.requested');
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		return $id;
	}

	//Approves or declines a request that's waiting. $response is the store's
	//message to the customer. False when it was already decided.
	public static function decide($db, array $request, $status, $response, ?array $admin){
		if(!in_array($status, array('approved', 'declined'), true)){
			return false;
		}
		$now = date('Y-m-d H:i:s');
		$db->where('id', (int)$request['id']);
		$db->where('status', 'requested');
		$db->update('return_requests', array(
			'status' => $status,
			'response' => $response !== '' ? $response : null,
			'admin_user_id' => $admin ? (int)$admin['id'] : null,
			'decided_at' => $now,
			'updated_at' => $now,
		));
		if($db->count !== 1){
			return false;
		}
		PouchOrders::addEvent($db, $request['order_id'], 'return', ($status === 'approved' ? 'Return request approved.' : 'Return request declined.').($response !== '' ? ' Message to the customer: '.$response : ''), $admin);
		PouchWebhooks::returnEvent($db, $request['id'], 'return.updated');
		return true;
	}

	//Links an approved request to the refund made for it
	public static function markRefunded($db, $request_id, $refund_id){
		$db->where('id', (int)$request_id);
		$db->where('status', 'approved');
		$db->update('return_requests', array('status' => 'refunded', 'refund_id' => (int)$refund_id, 'updated_at' => date('Y-m-d H:i:s')));
		if($db->count !== 1){
			return false;
		}
		PouchWebhooks::returnEvent($db, $request_id, 'return.updated');
		return true;
	}

	public static function find($db, $id){
		$db->where('id', (int)$id);
		$request = $db->getOne('return_requests');
		if(!$request){
			return null;
		}
		$request['items'] = self::items($db, $request['id']);
		return $request;
	}

	public static function countOpen($db){
		$db->where('status', 'requested');
		return (int)$db->getValue('return_requests', 'COUNT(*)');
	}

	//A page of requests, newest first, with their order. $status is a status,
	//or 'open' for those waiting on the store. Returns array($rows, $total_pages).
	public static function forAdmin($db, $status, $page = 1){
		if($status === 'open'){
			$db->where('r.status', self::OPEN, 'IN');
		}elseif(isset(self::STATUSES[$status])){
			$db->where('r.status', $status);
		}
		$db->join('orders o', 'o.id = r.order_id');
		$db->orderBy('r.id', 'desc');
		$db->pageLimit = 50;
		$rows = $db->paginate('return_requests r', max(1, (int)$page), array('r.*', 'o.number', 'o.customer_name', 'o.email', 'o.currency'));
		$total_pages = (int)$db->totalPages;
		foreach($rows as &$row){
			$row['items'] = self::items($db, $row['id']);
		}
		return array($rows, $total_pages);
	}

	public static function refundToLabel($refund_to){
		return $refund_to === PouchRefunds::STORE_CREDIT ? 'store credit' : 'a refund';
	}

	//"2 × Mug, 1 × Cup (Large)"
	public static function describeItems(array $items){
		return implode(', ', array_map(function($item){
			return $item['quantity'].' × '.$item['name'].($item['variant_name'] ? ' ('.$item['variant_name'].')' : '');
		}, $items));
	}

	//What the customer paid for the request's items: the refund form's suggestion
	public static function suggestedAmount($db, array $order, array $request){
		$total = 0.0;
		foreach($request['items'] as $item){
			$db->where('id', (int)$item['order_item_id']);
			$order_item = $db->getOne('order_items');
			if($order_item){
				$total += PouchRefunds::unitPaid($order, $order_item) * (int)$item['quantity'];
			}
		}
		return min((int)round($total), PouchRefunds::remaining($order));
	}
}
?>
