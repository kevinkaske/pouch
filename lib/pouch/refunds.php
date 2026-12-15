<?php
//Refunds and returns. A refund gives back money (through the payment provider
//for online payments, or recorded as paid back by the merchant for manual
//ones), can mark items as returned, and can put them back in stock.
final class PouchRefunds{
	//Refunds that count: sent to the provider or done
	const COUNTED = array('pending', 'succeeded');
	//The method of a refund given as store credit, on a gift card
	const STORE_CREDIT = 'store_credit';

	//True when the order was paid and isn't fully refunded yet
	public static function canRefund(array $order){
		return $order['paid_at'] !== null && self::remaining($order) > 0;
	}

	//Money that can still be refunded
	public static function remaining(array $order){
		return max(0, (int)$order['total_cents'] - (int)$order['refunded_cents']);
	}

	//Money that can still go back to the original payment: never the part a gift
	//card paid, which can only come back as store credit
	public static function remainingToOriginal($db, array $order){
		$paid = PouchOrders::due($order);
		return max(0, min(self::remaining($order), $paid - self::countedTotal($db, $order['id'], false)));
	}

	//order_item_id => quantity not yet returned
	public static function returnable($db, $order_id){
		$returned = array();
		foreach($db->rawQuery('SELECT ri.order_item_id, SUM(ri.quantity) AS n FROM refund_items ri JOIN refunds r ON r.id = ri.refund_id
			WHERE r.order_id = ? AND r.status IN (\'pending\', \'succeeded\') GROUP BY ri.order_item_id', array((int)$order_id)) as $row){
			$returned[(int)$row['order_item_id']] = (int)$row['n'];
		}
		$db->where('order_id', (int)$order_id);
		$left = array();
		foreach($db->get('order_items', null, array('id', 'quantity')) as $item){
			$left[(int)$item['id']] = max(0, (int)$item['quantity'] - ($returned[(int)$item['id']] ?? 0));
		}
		return $left;
	}

	//What one unit of an item cost the customer after the order's discount, with
	//tax when it was added on top. A float, for suggesting a refund amount.
	public static function unitPaid(array $order, array $item){
		//Orders keep each line's share of the discount and tax
		if(isset($item['discount_cents'], $item['tax_cents']) && (int)$item['quantity'] > 0){
			$paid = (int)$item['line_total_cents'] - (int)$item['discount_cents'] + ($order['tax_included'] ? 0 : (int)$item['tax_cents']);
			return round($paid / (int)$item['quantity'], 4);
		}
		$unit = (float)$item['unit_price_cents'];
		if((int)$order['subtotal_cents'] > 0){
			$unit *= 1 - (int)$order['discount_cents'] / (int)$order['subtotal_cents'];
		}
		if(!$order['tax_included'] && $order['tax_rate_bps'] !== null){
			$unit *= 1 + (int)$order['tax_rate_bps'] / 10000;
		}
		return round($unit, 4);
	}

	//What the customer paid for $quantity more units of an item when $returned
	//were already refunded, in whole cents. Each unit's share is rounded so that
	//refunding the units one at a time adds up to exactly what the line cost.
	public static function paidFor(array $order, array $item, $returned, $quantity){
		$units = (int)$item['quantity'];
		if(!isset($item['discount_cents'], $item['tax_cents']) || $units <= 0){
			return (int)round(self::unitPaid($order, $item) * (int)$quantity);
		}
		$line = (int)$item['line_total_cents'] - (int)$item['discount_cents'] + ($order['tax_included'] ? 0 : (int)$item['tax_cents']);
		$upto = function($n) use ($line, $units){
			$n = max(0, min($units, (int)$n));
			return intdiv(2 * $line * $n + $units, 2 * $units);
		};
		return $upto((int)$returned + (int)$quantity) - $upto((int)$returned);
	}

	//Validates the refund form: amount ("12.50"), to ("original" or
	//"store_credit"), quantity[order_item_id], reason, restock and notify.
	//Returns array($clean, $errors).
	public static function validate($db, array $order, array $input){
		$errors = array();
		$clean = array(
			'amount_cents' => 0,
			'items' => array(),
			'reason' => PouchText::input($input['reason'] ?? ''),
			'restock' => !empty($input['restock']),
			'notify' => !empty($input['notify']),
			'to' => ($input['to'] ?? '') === self::STORE_CREDIT ? self::STORE_CREDIT : 'original',
		);
		$amount = PouchText::input($input['amount'] ?? '');
		$cents = $amount === '' ? 0 : PouchMoney::parse($amount);
		$remaining = self::remaining($order);
		if($cents === null){
			$errors['amount'] = 'Enter an amount, such as 12.50.';
		}elseif($cents > $remaining){
			$errors['amount'] = 'You can refund up to '.PouchMoney::format($remaining, $order['currency']).'.';
		}elseif($clean['to'] === 'original' && $cents > self::remainingToOriginal($db, $order)){
			$errors['amount'] = 'Up to '.PouchMoney::format(self::remainingToOriginal($db, $order), $order['currency']).' can go back to the original payment. A gift card paid the rest, so refund that as store credit.';
		}else{
			$clean['amount_cents'] = (int)$cents;
		}

		$returnable = self::returnable($db, $order['id']);
		$quantities = isset($input['quantity']) && is_array($input['quantity']) ? $input['quantity'] : array();
		foreach($returnable as $item_id => $left){
			$value = PouchText::input((string)($quantities[$item_id] ?? '0'));
			if($value === '' || $value === '0'){
				continue;
			}
			if(preg_match('/^\d{1,5}$/', $value) !== 1 || (int)$value > $left){
				$errors['quantity'] = 'Return no more of each item than was ordered and not yet returned.';
				continue;
			}
			$clean['items'][$item_id] = (int)$value;
		}
		if(!isset($errors['amount']) && !isset($errors['quantity']) && $clean['amount_cents'] === 0 && count($clean['items']) === 0){
			$errors['amount'] = 'Enter an amount to refund, or choose the items being returned.';
		}
		if(PouchText::length($clean['reason']) > 500){
			$errors['reason'] = 'Keep the reason to 500 characters or fewer.';
		}
		return array($clean, $errors);
	}

	//Makes a refund. As store credit, the amount goes on the order's gift card,
	//or a new one. With a provider (and an amount), the money goes back through
	//it; otherwise the refund is recorded as paid back by the merchant. Returns
	//array($refund_id or null, $error or null, the new gift card's code or null).
	public static function create($db, array $order, array $clean, ?array $admin, ?PouchRefundingProvider $provider){
		$credit = ($clean['to'] ?? 'original') === self::STORE_CREDIT && $clean['amount_cents'] > 0;
		$online = !$credit && $provider !== null && $clean['amount_cents'] > 0;
		$code = null;
		$db->startTransaction();
		try{
			//Lock the order, so two refunds at once can't give back too much
			$locked = $db->rawQuery('SELECT * FROM orders WHERE id = ? FOR UPDATE', array((int)$order['id']));
			$order = $locked[0] ?? null;
			if($order === null){
				$db->rollback();
				return array(null, 'This order no longer exists.');
			}
			$order['refunded_cents'] = self::countedTotal($db, $order['id']);
			$limit = $credit ? self::remaining($order) : self::remainingToOriginal($db, $order);
			if($clean['amount_cents'] > $limit){
				$db->rollback();
				return array(null, 'Only '.PouchMoney::format($limit, $order['currency']).' can still be refunded'.($credit ? '' : ' to the original payment').'. The order may have just been refunded by someone else.', null);
			}
			$returnable = self::returnable($db, $order['id']);
			foreach($clean['items'] as $item_id => $quantity){
				if($quantity > ($returnable[$item_id] ?? 0)){
					$db->rollback();
					return array(null, 'Some of these items have just been returned by someone else. Check the order and try again.', null);
				}
			}
			$card_id = null;
			if($credit){
				//Back on the card the order was paid with, when there is one, or a new card
				$card = $order['gift_card_id'] !== null ? PouchGiftCards::findById($db, $order['gift_card_id']) : null;
				if($card !== null && $card['currency'] === $order['currency'] && $card['disabled_at'] === null){
					$card_id = (int)$card['id'];
					PouchGiftCards::credit($db, $card_id, $clean['amount_cents'], 'refund', $order['id'], $admin, 'Refund on order '.$order['number'].'.');
				}else{
					list($card_id, $code) = PouchGiftCards::issue($db, $clean['amount_cents'], $order['currency'], $order['email'], 'Store credit for order '.$order['number'].'.', 'refund', $admin, $order['id']);
				}
			}
			$refund_id = (int)$db->insert('refunds', array(
				'order_id' => (int)$order['id'],
				'amount_cents' => $clean['amount_cents'],
				'gift_card_id' => $card_id,
				'method' => $credit ? self::STORE_CREDIT : ($online ? $provider->id() : 'manual'),
				'status' => $online ? 'pending' : 'succeeded',
				'reason' => $clean['reason'] !== '' ? $clean['reason'] : null,
				'restocked' => $clean['restock'] && count($clean['items']) > 0 ? 1 : 0,
				'admin_user_id' => $admin ? (int)$admin['id'] : null,
				//For the check_payments job, if this request stops before the refund is sent
				'return_request_id' => isset($clean['return_request_id']) ? (int)$clean['return_request_id'] : null,
				'notify_customer' => !empty($clean['notify']) ? 1 : 0,
				'created_at' => date('Y-m-d H:i:s'),
			));
			foreach($clean['items'] as $item_id => $quantity){
				$db->insert('refund_items', array('refund_id' => $refund_id, 'order_item_id' => (int)$item_id, 'quantity' => (int)$quantity));
			}
			if($online){
				//Set aside while it's sent, so nothing else can refund the same money
				$refunded = self::countedTotal($db, $order['id']);
				$db->where('id', $order['id']);
				$db->update('orders', array('refunded_cents' => $refunded, 'updated_at' => date('Y-m-d H:i:s')));
			}
			$messages = $online ? array() : self::finish($db, $refund_id, 'succeeded', null, $admin, $code);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		if(!$online){
			self::deliver($db, $messages);
			return array($refund_id, null, $code);
		}

		//The pending refund is saved first, so the provider's webhook for this
		//same refund knows it's already recorded
		try{
			$result = $provider->refund((string)$order['payment_reference'], $clean['amount_cents'], 'pouch-refund-'.$refund_id);
		}catch(PouchPaymentUnknownException $e){
			//It may have gone through: keep it set aside, and the check_payments
			//job sends it again with the same key, which refunds once either way
			PouchOrders::addEvent($db, $order['id'], 'refund', 'A refund of '.PouchMoney::format($clean['amount_cents'], $order['currency']).' was sent to '.$provider->name().', but no answer came back ('.$e->getMessage().'). Pouch will check again within the hour.', $admin);
			return array($refund_id, null, null);
		}catch(PouchPaymentException $e){
			if(self::fail($db, $refund_id)){
				PouchOrders::addEvent($db, $order['id'], 'refund', 'A refund of '.PouchMoney::format($clean['amount_cents'], $order['currency']).' with '.$provider->name().' didn\'t go through: '.$e->getMessage(), $admin);
			}
			return array(null, $provider->name().' couldn\'t make the refund: '.$e->getMessage(), null);
		}
		self::settle($db, $refund_id, $result, $admin);
		return array($refund_id, null, null);
	}

	//True when an online refund is still waiting for the provider's answer
	public static function awaitingProvider(array $refund){
		return $refund['status'] === 'pending' && $refund['provider_reference'] === null
			&& !in_array($refund['method'], array('manual', self::STORE_CREDIT), true);
	}

	//Locks a refund that's still waiting for the provider's answer, and its order
	//first (as every refund change does), so two refunds on one order settle one
	//after the other and each sees the other's result. Call it first thing in a
	//transaction the caller started, before anything else is read. Returns the
	//refund's row, or null.
	private static function lockWaiting($db, $refund_id, $order_id){
		$db->rawQuery('SELECT id FROM orders WHERE id = ? FOR UPDATE', array((int)$order_id));
		$rows = $db->rawQuery('SELECT * FROM refunds WHERE id = ? FOR UPDATE', array((int)$refund_id));
		return isset($rows[0]) && (int)$rows[0]['order_id'] === (int)$order_id && self::awaitingProvider($rows[0]) ? $rows[0] : null;
	}

	//The order a refund belongs to, read before a transaction locks it
	private static function orderOf($db, $refund_id){
		$db->where('id', (int)$refund_id);
		return (int)$db->getValue('refunds', 'order_id');
	}

	//Marks a refund the provider turned down as failed, freeing its amount and
	//items: only while it's still waiting, so a run that already recorded it
	//going through can't be undone. Returns true when this call marked it.
	private static function fail($db, $refund_id){
		$order_id = self::orderOf($db, $refund_id);
		$db->startTransaction();
		try{
			$refund = self::lockWaiting($db, $refund_id, $order_id);
			if($refund === null){
				$db->rollback();
				return false;
			}
			$db->where('id', (int)$refund_id);
			$db->update('refunds', array('status' => 'failed'));
			$refunded = self::countedTotal($db, $refund['order_id']);
			$db->where('id', $refund['order_id']);
			$db->update('orders', array('refunded_cents' => $refunded, 'updated_at' => date('Y-m-d H:i:s')));
			$db->commit();
			return true;
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	private static function deliver($db, array $messages){
		if(count($messages) > 0){
			PouchMail::deliver($db, $messages, PouchSettings::all($db), self::config());
		}
	}

	//Pouch's $config, for emails sent from deep inside a refund
	private static function config(){
		return is_array($GLOBALS['config'] ?? null) ? $GLOBALS['config'] : array();
	}

	//Records the provider's answer for a refund that was sent, once: the refund
	//row is locked and must still be waiting for it, so two runs that both sent
	//it (with the same idempotency key) can't both restock or count it. Its
	//return and the customer's email are handled in the same transaction.
	//Returns true when this call recorded it.
	private static function settle($db, $refund_id, array $result, ?array $admin){
		$order_id = self::orderOf($db, $refund_id);
		$db->startTransaction();
		try{
			if(self::lockWaiting($db, $refund_id, $order_id) === null){
				$db->rollback();
				return false;
			}
			$messages = self::finish($db, $refund_id, $result['status'], $result['reference'], $admin);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		self::deliver($db, $messages);
		return true;
	}

	//For a refund Pouch stopped sending again (see resendStale): the merchant
	//checked with the provider and says whether it went through. Returns true
	//when it was still waiting and is now settled one way or the other.
	public static function resolve($db, array $refund, $went_through, ?array $admin){
		if($went_through){
			if(!self::settle($db, $refund['id'], array('status' => 'succeeded', 'reference' => null), $admin)){
				return false;
			}
			return true;
		}
		if(!self::fail($db, $refund['id'])){
			return false;
		}
		$db->where('id', $refund['order_id']);
		$order = $db->getOne('orders');
		PouchOrders::addEvent($db, $order['id'], 'refund', 'A refund of '.PouchMoney::format((int)$refund['amount_cents'], $order['currency']).' was marked as not made. It can be refunded again.', $admin);
		return true;
	}

	//Online refunds are saved as pending before they're sent to the provider. One
	//still pending without the provider's reference after this long was never
	//sent (the request stopped partway), or its answer was lost.
	const RESEND_AFTER_MINUTES = 10;
	//Providers forget idempotency keys after a day (Stripe: 24 hours). Past this,
	//sending again could refund twice, so it's left for the merchant to check.
	const RESEND_WITHIN_HOURS = 23;

	//For the check_payments job: sends those refunds again with the same
	//idempotency key, so the provider refunds once whether or not the first try
	//reached it, then links the return and emails the customer as the request
	//would have. Refunds too old to send again keep their amount set aside (the
	//provider may have made them) and get a note on the order to check by hand.
	//Returns how many were sent.
	public static function resendStale($db, array $config, array $settings, $now = null){
		$now = $now ?? time();
		$rows = $db->rawQuery('SELECT * FROM refunds WHERE status = \'pending\' AND provider_reference IS NULL AND resend_stopped_at IS NULL
			AND method <> ? AND method <> \'manual\' AND created_at < ? ORDER BY id',
			array(self::STORE_CREDIT, date('Y-m-d H:i:s', $now - 60 * self::RESEND_AFTER_MINUTES)));
		$sent = 0;
		foreach($rows as $refund){
			$db->where('id', $refund['order_id']);
			$order = $db->getOne('orders');
			if(strtotime($refund['created_at']) < $now - 3600 * self::RESEND_WITHIN_HOURS){
				$db->where('id', $refund['id']);
				$db->where('resend_stopped_at', null, 'IS');
				$db->update('refunds', array('resend_stopped_at' => date('Y-m-d H:i:s', $now)));
				if($db->count === 1){
					PouchOrders::addEvent($db, $order['id'], 'refund', 'A refund of '.PouchMoney::format((int)$refund['amount_cents'], $order['currency']).' may not have reached '
						.$refund['method'].', and it\'s too late to send it again safely. Check the payment there, then use the buttons by the refund on this page to say whether it went through.');
				}
				continue;
			}
			$provider = PouchPayments::provider((string)$refund['method'], $config);
			if(!($provider instanceof PouchRefundingProvider) || !$provider->isConfigured()){
				continue;
			}
			try{
				$result = $provider->refund((string)$order['payment_reference'], (int)$refund['amount_cents'], 'pouch-refund-'.$refund['id']);
			}catch(PouchPaymentException $e){
				//Tried again on the next run; the others aren't held up. Even a clear
				//"no" isn't taken as the answer here: it may be about a step before
				//the refund (signing in, looking up the payment), and the first try may
				//have gone through. The amount stays set aside until a resend works or
				//the merchant checks it.
				error_log('Pouch: resending refund '.$refund['id'].' failed: '.$e->getMessage());
				continue;
			}
			if(self::settle($db, $refund['id'], $result, null)){
				$sent++;
			}
		}
		return $sent;
	}

	//A refund made in the provider's own dashboard, from its webhook. With the
	//refund's own id and amount ($refund_cents), it's matched by id: one Pouch
	//sent is marked done, and one Pouch doesn't know is added. Without them, only
	//the payment's refunded total is known, and whatever Pouch doesn't count yet
	//is added. $for_store says the provider knows the payment is the store's, so
	//when Pouch hasn't recorded it on an order yet, or one of Pouch's own refunds
	//on it is still being sent, PouchPaymentUnknownException asks for the webhook
	//again later. Returns the new refund's id, or null.
	public static function recordFromProvider($db, PouchPaymentProvider $provider, $payment_reference, $refunded_total_cents, $reference = null, $refund_cents = null, $for_store = false){
		$by_id = $refund_cents !== null && $reference !== null && $reference !== '';
		$db->startTransaction();
		try{
			$rows = $db->rawQuery('SELECT * FROM orders WHERE payment_method = ? AND payment_reference = ? FOR UPDATE', array($provider->id(), (string)$payment_reference));
			$order = $rows[0] ?? null;
			if($order === null){
				$db->rollback();
				if($for_store){
					throw new PouchPaymentUnknownException('The payment '.$payment_reference.' isn\'t recorded on its order yet.');
				}
				return null;
			}
			if($by_id){
				$known = $db->rawQuery('SELECT * FROM refunds WHERE order_id = ? AND method = ? AND provider_reference = ? FOR UPDATE', array((int)$order['id'], $provider->id(), (string)$reference));
				if(isset($known[0])){
					$db->where('id', (int)$known[0]['id']);
					$db->update('refunds', array('status' => $known[0]['status'] === 'pending' ? 'succeeded' : $known[0]['status'], 'provider_reference' => (string)$reference));
					$db->commit();
					return null;
				}
				$sending = (int)$db->rawQueryValue('SELECT COUNT(*) FROM refunds WHERE order_id = ? AND method = ? AND status = ? AND provider_reference IS NULL LIMIT 1', array((int)$order['id'], $provider->id(), 'pending'));
				if($sending > 0){
					$db->rollback();
					throw new PouchPaymentUnknownException('A refund on order '.$order['number'].' is still being sent to '.$provider->name().'.');
				}
			}
			//Store credit isn't the provider's to know about
			$counted = self::countedTotal($db, $order['id'], false);
			//Only what Pouch doesn't know about yet, and never more than the provider was paid
			$wanted = $by_id ? (int)$refund_cents : (int)$refunded_total_cents - $counted;
			$extra = min($wanted, PouchOrders::due($order) - $counted, self::remaining($order));
			if($by_id && $extra < $wanted && self::pendingAt($db, $order['id'], $provider) > 0){
				//It doesn't fit beside a refund the provider hasn't finished, which may yet
				//fail: wait for that one, rather than record this one short
				$db->rollback();
				throw new PouchPaymentUnknownException('A refund on order '.$order['number'].' is still pending with '.$provider->name().'.');
			}
			if($extra <= 0){
				$db->rollback();
				return null;
			}
			$refund_id = (int)$db->insert('refunds', array(
				'order_id' => (int)$order['id'],
				'amount_cents' => $extra,
				'method' => $provider->id(),
				'status' => 'pending',
				'reason' => 'Refunded in '.$provider->name().'.',
				'created_at' => date('Y-m-d H:i:s'),
			));
			self::finish($db, $refund_id, 'succeeded', $reference, null);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		return $refund_id;
	}

	//The provider says a refund it accepted didn't go through after all. One that
	//had succeeded is only undone with $after_success, for providers where that
	//happens (a card refund can fail days after Stripe says it succeeded): it stops counting, and the order says so. Returns true when this
	//call recorded it.
	public static function failedAtProvider($db, PouchPaymentProvider $provider, $payment_reference, $reference, $refund_cents = null, $after_success = false){
		$db->startTransaction();
		try{
			$rows = $db->rawQuery('SELECT * FROM orders WHERE payment_method = ? AND payment_reference = ? FOR UPDATE', array($provider->id(), (string)$payment_reference));
			$order = $rows[0] ?? null;
			$refunds = $order === null ? array() : $db->rawQuery('SELECT * FROM refunds WHERE order_id = ? AND method = ? AND provider_reference = ? FOR UPDATE', array((int)$order['id'], $provider->id(), (string)$reference));
			$refund = $refunds[0] ?? null;
			if($refund === null && $order !== null && $refund_cents !== null){
				//One made in the provider's dashboard, which may have come without its id
				$refund = $db->rawQuery('SELECT * FROM refunds WHERE order_id = ? AND method = ? AND provider_reference IS NULL AND status = ? AND amount_cents = ? ORDER BY id DESC LIMIT 1 FOR UPDATE',
					array((int)$order['id'], $provider->id(), 'succeeded', (int)$refund_cents))[0] ?? null;
			}
			if($refund === null && $order !== null && (int)$db->rawQueryValue('SELECT COUNT(*) FROM refunds WHERE order_id = ? AND method = ? AND status = ? AND provider_reference IS NULL LIMIT 1', array((int)$order['id'], $provider->id(), 'pending')) > 0){
				//Perhaps one of Pouch's own, whose answer isn't saved yet: hear it again later
				$db->rollback();
				throw new PouchPaymentUnknownException('A refund on order '.$order['number'].' is still being sent to '.$provider->name().'.');
			}
			if($refund === null || !in_array($refund['status'], $after_success ? array('pending', 'succeeded') : array('pending'), true)){
				$db->rollback();
				return false;
			}
			$db->where('id', (int)$refund['id']);
			$db->update('refunds', array('status' => 'failed', 'provider_reference' => (string)$reference));
			//The items still came back (and went back in stock): they stay returned, on a
			//refund of nothing, so refunding the money again doesn't return them twice
			if(count(self::items($db, $refund['id'])) > 0){
				$kept = (int)$db->insert('refunds', array(
					'order_id' => (int)$order['id'],
					'amount_cents' => 0,
					'method' => 'manual',
					'status' => 'succeeded',
					'reason' => 'Items returned for the refund '.$provider->name().' turned down.',
					'restocked' => (int)$refund['restocked'],
					'admin_user_id' => $refund['admin_user_id'],
					'created_at' => date('Y-m-d H:i:s'),
				));
				$db->where('refund_id', (int)$refund['id']);
				$db->update('refund_items', array('refund_id' => $kept));
				//The return the items came back on follows them
				$db->where('refund_id', (int)$refund['id']);
				$db->update('return_requests', array('refund_id' => $kept, 'updated_at' => date('Y-m-d H:i:s')));
			}
			//Gift cards this order bought may have been disabled for the refund: say so,
			//since only the merchant knows whether the customer should keep them
			$cards = (int)$db->rawQueryValue('SELECT COUNT(*) FROM gift_cards c JOIN gift_card_purchases p ON p.id = c.purchase_id
				WHERE p.order_id = ? AND c.disabled_at IS NOT NULL LIMIT 1', array((int)$order['id']));
			$refunded = self::countedTotal($db, $order['id']);
			$db->where('id', $order['id']);
			$db->update('orders', array('refunded_cents' => $refunded, 'updated_at' => date('Y-m-d H:i:s')));
			PouchOrders::addEvent($db, $order['id'], 'refund', $provider->name().' says the refund of '.PouchMoney::format((int)$refund['amount_cents'], $order['currency']).' ('.$reference.') didn\'t go through, so the money wasn\'t returned to the customer. Refund it again, or another way. Any returned items stay returned.'
				.($cards > 0 ? ' This order\'s gift cards include disabled ones: turn back on any that were disabled for this refund, under Gift cards.' : ''));
			$db->commit();
			return true;
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	//Marks a refund done: saves the order's refunded total, puts returned items
	//back in stock when asked, and records it on the timeline. Runs inside the
	//caller's transaction.
	//Records a refund's outcome. Unless it failed, also closes the return it was
	//for and saves the customer's email when they're to be told. Runs inside the
	//caller's transaction; returns the ids of emails to send after the commit.
	private static function finish($db, $refund_id, $status, $reference, ?array $admin, $gift_card_code = null){
		$db->where('id', (int)$refund_id);
		$db->update('refunds', array('status' => $status, 'provider_reference' => $reference));
		$db->where('id', (int)$refund_id);
		$refund = $db->getOne('refunds');
		$db->where('id', $refund['order_id']);
		$order = $db->getOne('orders');
		//Counted first: any query clears a where() that's waiting for its update
		$refunded = self::countedTotal($db, $order['id']);
		$db->where('id', $order['id']);
		$db->update('orders', array('refunded_cents' => $refunded, 'updated_at' => date('Y-m-d H:i:s')));

		$items = self::items($db, $refund_id);
		$untracked = false;
		if($refund['restocked']){
			$restocked = false;
			foreach($items as $item){
				$restocked = self::restock($db, $item, $order['id'], $admin) || $restocked;
			}
			//Nothing tracks stock (such as gift cards): don't say it went back
			if(!$restocked){
				$db->where('id', (int)$refund_id);
				$db->update('refunds', array('restocked' => 0));
				$refund['restocked'] = 0;
				$untracked = true;
			}
		}
		//Only refunds the provider has accepted count toward "refunded in full":
		//one still waiting for an answer may turn out never to have happened
		$gift_cards = $status === 'failed' ? '' : PouchGiftCardSales::cancelForRefund($db, $order, $items, self::confirmedTotal($db, $order['id']) >= (int)$order['total_cents']);

		$amount = PouchMoney::format($refund['amount_cents'], $order['currency']);
		if((int)$refund['amount_cents'] === 0){
			$message = 'Items returned without a refund.';
		}elseif($refund['method'] === 'manual'){
			$message = 'Refund of '.$amount.' recorded, paid back outside Pouch.';
		}elseif($refund['method'] === self::STORE_CREDIT){
			$card = PouchGiftCards::findById($db, $refund['gift_card_id']);
			$message = 'Refunded '.$amount.' as store credit on gift card '.($card ? PouchGiftCards::label($card) : '').'.';
		}else{
			$provider = PouchPayments::provider($refund['method'], self::config());
			$message = 'Refunded '.$amount.' with '.($provider ? $provider->name() : $refund['method']).($reference ? ' ('.$reference.')' : '').'.';
			if($status === 'pending'){
				$message .= ' The payment provider is still processing it.';
			}
		}
		if(count($items) > 0){
			$message .= ' Returned: '.implode(', ', array_map(function($item){
				return $item['quantity'].' × '.$item['name'].($item['variant_name'] ? ' ('.$item['variant_name'].')' : '');
			}, $items)).($refund['restocked'] ? ', put back in stock.' : ($untracked ? '.' : ', not put back in stock.'));
		}
		//Refunds from the provider's dashboard have no admin, and their reason is the message
		if($refund['reason'] !== null && $admin !== null){
			$message .= ' Reason: '.$refund['reason'];
		}
		if($gift_cards !== ''){
			$message .= ' '.$gift_cards;
		}
		PouchOrders::addEvent($db, $order['id'], 'refund', $message, $admin);
		PouchWebhooks::orderEvent($db, $order['id'], 'order.refunded');

		$messages = array();
		if($status !== 'failed'){
			if($refund['return_request_id'] !== null){
				PouchReturns::markRefunded($db, $refund['return_request_id'], $refund_id);
			}
			if($refund['notify_customer']){
				$messages[] = PouchNotifications::orderRefunded($db, $refund_id, $gift_card_code, PouchSettings::all($db), self::config(), true);
			}
		}
		return $messages;
	}

	//True when the item's stock went back up
	private static function restock($db, array $item, $order_id, ?array $admin){
		if($item['product_id'] === null){
			return false;
		}
		$quantity = (int)$item['quantity'];
		if($item['variant_id'] !== null){
			$db->rawQuery('UPDATE product_variants v JOIN products p ON p.id = v.product_id
				SET v.inventory = v.inventory + ? WHERE v.id = ? AND p.track_inventory = 1', array($quantity, (int)$item['variant_id']));
			if($db->count === 1){
				$db->where('id', $item['variant_id']);
				PouchInventory::record($db, $item['product_id'], $db->getOne('product_variants'), $quantity, 'returned', $order_id, $admin);
				PouchVariants::syncProduct($db, $item['product_id']);
				return true;
			}
			return false;
		}
		$db->rawQuery('UPDATE products SET inventory = inventory + ? WHERE id = ? AND track_inventory = 1
			AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = products.id)', array($quantity, (int)$item['product_id']));
		if($db->count === 1){
			PouchInventory::record($db, $item['product_id'], null, $quantity, 'returned', $order_id, $admin);
			return true;
		}
		return false;
	}

	//Everything refunded on an order that counts; without store credit, only
	//what went back to the original payment
	//The provider's refunds on an order that it accepted but hasn't finished
	private static function pendingAt($db, $order_id, PouchPaymentProvider $provider){
		return (int)$db->rawQueryValue('SELECT COUNT(*) FROM refunds WHERE order_id = ? AND method = ? AND status = ? AND provider_reference IS NOT NULL LIMIT 1', array((int)$order_id, $provider->id(), 'pending'));
	}

	private static function countedTotal($db, $order_id, $with_store_credit = true){
		return (int)$db->rawQueryValue('SELECT COALESCE(SUM(amount_cents), 0) FROM refunds WHERE order_id = ? AND status IN (\'pending\', \'succeeded\')'
			.($with_store_credit ? '' : ' AND method <> \''.self::STORE_CREDIT.'\'').' LIMIT 1', array((int)$order_id));
	}

	//Refunds made, or accepted by the provider and still processing; not ones
	//waiting to hear whether they reached it
	private static function confirmedTotal($db, $order_id){
		return (int)$db->rawQueryValue('SELECT COALESCE(SUM(amount_cents), 0) FROM refunds WHERE order_id = ?
			AND (status = \'succeeded\' OR (status = \'pending\' AND provider_reference IS NOT NULL)) LIMIT 1', array((int)$order_id));
	}

	//A refund's items, with the order item's name and product
	public static function items($db, $refund_id){
		return $db->rawQuery('SELECT ri.quantity, ri.order_item_id, i.name, i.variant_name, i.sku, i.product_id, i.variant_id
			FROM refund_items ri JOIN order_items i ON i.id = ri.order_item_id WHERE ri.refund_id = ? ORDER BY ri.id', array((int)$refund_id));
	}

	//An order's refunds that count, oldest first, each with its items and admin name
	public static function forOrder($db, $order_id){
		$db->join('admin_users a', 'a.id = r.admin_user_id', 'LEFT');
		$db->join('gift_cards g', 'g.id = r.gift_card_id', 'LEFT');
		$db->where('r.order_id', (int)$order_id);
		$db->where('r.status', self::COUNTED, 'IN');
		$db->orderBy('r.id', 'asc');
		$refunds = $db->get('refunds r', null, array('r.*', 'a.name AS admin_name', 'g.last4 AS gift_card_last4'));
		foreach($refunds as &$refund){
			$refund['items'] = self::items($db, $refund['id']);
		}
		return $refunds;
	}

	//"Refunded" or "Partly refunded", or null
	public static function label(array $order){
		if((int)$order['refunded_cents'] <= 0){
			return null;
		}
		return (int)$order['refunded_cents'] >= (int)$order['total_cents'] ? 'Refunded' : 'Partly refunded';
	}
}
?>
