<?php
//Gift cards sold in the store. A gift card product's price (or each variant's,
//with an option such as Amount) is the card's value. The shopper adds the
//recipient's email, an optional name, message and send date; each different
//recipient is its own cart line. Gift cards get no discount and no tax, aren't
//shipped, and can't be paid for with a gift card.
//
//Placing the order saves a purchase for each line. Codes are only made when a
//card is sent (they're stored hashed), so once the order is paid, cards due
//today are issued and emailed at once, and later ones by the send_gift_cards job.
final class PouchGiftCardSales{
	//Each gift card line's details in the session: cart key => details
	const SESSION_KEY = 'pouch_cart_gifts';
	//The product form's last entries, after an error
	const FORM_KEY = 'pouch_gift_form';
	const MAX_MESSAGE = 500;
	const MAX_SEND_DAYS = 365;
	const STATUSES = array('pending' => 'Scheduled', 'sent' => 'Sent', 'cancelled' => 'Cancelled');
	const NO_GIFT_CARD_PAYMENT = 'Gift cards can\'t be bought with a gift card.';

	//Validates the recipient fields of a gift card product's form. Returns
	//array($clean, $errors); send_on is null for "as soon as it's paid".
	public static function validate(array $input, $today = null){
		$today = $today ?? date('Y-m-d');
		$errors = array();
		$clean = array();
		foreach(array('recipient_email', 'recipient_name', 'sender_name', 'message', 'send_on') as $field){
			$clean[$field] = PouchText::input(is_string($input[$field] ?? null) ? $input[$field] : '');
		}
		$clean['recipient_email'] = strtolower($clean['recipient_email']);
		if(filter_var($clean['recipient_email'], FILTER_VALIDATE_EMAIL) === false || strlen($clean['recipient_email']) > 190){
			$errors['recipient_email'] = 'Enter the email address to send the gift card to.';
		}
		foreach(array('recipient_name' => 'the recipient\'s name', 'sender_name' => 'your name') as $field => $label){
			if(PouchText::length($clean[$field]) > 120){
				$errors[$field] = 'Keep '.$label.' to 120 characters or fewer.';
			}
		}
		if(PouchText::length($clean['message']) > self::MAX_MESSAGE){
			$errors['message'] = 'Keep the message to '.self::MAX_MESSAGE.' characters or fewer.';
		}
		if($clean['send_on'] !== ''){
			$date = DateTime::createFromFormat('!Y-m-d', $clean['send_on']);
			$last = date('Y-m-d', strtotime($today.' +'.self::MAX_SEND_DAYS.' days'));
			if(!$date || $date->format('Y-m-d') !== $clean['send_on']){
				$errors['send_on'] = 'Enter a date, such as '.$today.', or leave it blank to send it right away.';
			}elseif($clean['send_on'] < $today || $clean['send_on'] > $last){
				$errors['send_on'] = 'Choose a date from today to '.formatDate($last.' 12:00:00', false).'.';
			}
		}
		foreach($clean as $field => $value){
			if($value === '' && $field !== 'recipient_email'){
				$clean[$field] = null;
			}
		}
		if($clean['send_on'] !== null && $clean['send_on'] <= $today){
			$clean['send_on'] = null;
		}
		return array($clean, $errors);
	}

	//The cart key's suffix for these details, so each recipient is its own line
	public static function tag(array $details){
		return substr(hash('sha256', json_encode(array_values($details))), 0, 8);
	}

	//"For Sam (sam@example.com), on Dec 25, 2026"
	public static function describe(array $details){
		$to = $details['recipient_name'] !== null ? $details['recipient_name'].' ('.$details['recipient_email'].')' : $details['recipient_email'];
		return 'For '.$to.($details['send_on'] !== null ? ', on '.formatDate($details['send_on'].' 12:00:00', false) : '');
	}

	//Saves a purchase for each gift card line of a new order. $item_ids are the
	//order_items ids, in the order of $lines. Runs inside the order's transaction.
	public static function recordForOrder($db, $order_id, array $lines, array $item_ids){
		$now = date('Y-m-d H:i:s');
		foreach(array_values($lines) as $i => $line){
			if(empty($line['gift'])){
				continue;
			}
			$db->insert('gift_card_purchases', $line['gift'] + array(
				'order_id' => (int)$order_id,
				'order_item_id' => (int)$item_ids[$i],
				'quantity' => (int)$line['quantity'],
				'amount_cents' => (int)$line['unit_price_cents'],
				'status' => 'pending',
				'created_at' => $now,
				'updated_at' => $now,
			));
		}
	}

	//Issues and emails the cards that are due: their order is paid, and their
	//send date has come. With $order_id, only that order's. Returns how many
	//purchases were sent.
	public static function deliver($db, array $settings, array $config, $order_id = null, $today = null){
		$today = $today ?? date('Y-m-d');
		$sql = 'SELECT p.id FROM gift_card_purchases p JOIN orders o ON o.id = p.order_id
			WHERE p.status = \'pending\' AND o.paid_at IS NOT NULL AND o.status IN (\'paid\', \'fulfilled\')
			AND (p.send_on IS NULL OR p.send_on <= ?)';
		$params = array($today);
		if($order_id !== null){
			$sql .= ' AND p.order_id = ?';
			$params[] = (int)$order_id;
		}
		$sent = 0;
		foreach($db->rawQuery($sql.' ORDER BY p.id', $params) as $row){
			$sent += self::send($db, (int)$row['id'], $settings, $config) ? 1 : 0;
		}
		return $sent;
	}

	//Issues one purchase's cards and emails them. Claimed first, so it's never
	//sent twice. The codes exist only in these emails, so the emails are saved in
	//the same transaction as the cards: if sending stops partway, the send_email
	//job sends the rest.
	private static function send($db, $purchase_id, array $settings, array $config){
		$messages = array();
		$db->startTransaction();
		try{
			$now = date('Y-m-d H:i:s');
			$db->where('id', $purchase_id);
			$db->where('status', 'pending');
			$db->update('gift_card_purchases', array('status' => 'sent', 'sent_at' => $now, 'updated_at' => $now));
			if($db->count !== 1){
				$db->rollback();
				return false;
			}
			$db->where('id', $purchase_id);
			$purchase = $db->getOne('gift_card_purchases');
			$db->where('id', $purchase['order_id']);
			$order = $db->getOne('orders');
			$count = (int)$purchase['quantity'];
			for($n = 0; $n < $count; $n++){
				list($card_id, $code) = PouchGiftCards::issue($db, $purchase['amount_cents'], $order['currency'], $purchase['recipient_email'], 'Bought on order '.$order['number'].'.', 'purchase', null, $order['id']);
				$db->where('id', $card_id);
				$db->update('gift_cards', array('purchase_id' => (int)$purchase_id));
				$message_id = PouchMail::queue($db, $purchase['recipient_email'], self::subject($purchase, $order, $settings), 'gift_card', array(
					'card' => PouchGiftCards::findById($db, $card_id),
					'code' => $code,
					'purchase' => $purchase,
					'shop_url' => appUrl('/products'),
				), $settings, $config);
				PouchGiftCards::setEmail($db, $card_id, $message_id);
				$messages[] = $message_id;
			}
			$messages[] = PouchMail::queue($db, $order['email'], 'Your gift card to '.($purchase['recipient_name'] ?? $purchase['recipient_email']).' was sent', 'gift_card_sent', array(
				'order' => $order,
				'purchase' => $purchase,
				'order_url' => appUrl('/orders/'.$order['access_token']),
			), $settings, $config);
			PouchOrders::addEvent($db, $order['id'], 'gift_card', ($count === 1 ? 'Gift card ' : $count.' gift cards ').'sent to '.$purchase['recipient_email'].'.');
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		PouchMail::deliver($db, $messages, $settings, $config);
		return true;
	}

	private static function subject(array $purchase, array $order, array $settings){
		$from = $purchase['sender_name'] ?? $order['customer_name'];
		return $from !== '' && $from !== null ? $from.' sent you a '.$settings['store_name'].' gift card' : 'Your '.$settings['store_name'].' gift card';
	}

	//After a refund: cancels the gift cards on the returned items, or all of
	//the order's when it's refunded in full. Scheduled cards are cancelled
	//first, then sent ones are disabled (unspent ones first). $items are
	//PouchRefunds::items() rows. Returns a sentence for the timeline, or ''.
	public static function cancelForRefund($db, array $order, array $items, $full){
		$wanted = array();
		$db->where('order_id', (int)$order['id']);
		$db->where('is_gift_card', 1);
		foreach($db->get('order_items', null, array('id', 'quantity')) as $item){
			$wanted[(int)$item['id']] = $full ? (int)$item['quantity'] : 0;
		}
		foreach($items as $item){
			if(isset($wanted[(int)$item['order_item_id']]) && !$full){
				$wanted[(int)$item['order_item_id']] += (int)$item['quantity'];
			}
		}
		$cancelled = 0;
		$disabled = array();
		$now = date('Y-m-d H:i:s');
		foreach($wanted as $item_id => $count){
			if($count <= 0){
				continue;
			}
			$db->where('order_item_id', $item_id);
			$db->orderBy('id', 'desc');
			foreach($db->get('gift_card_purchases') as $purchase){
				if($count <= 0 || $purchase['status'] !== 'pending'){
					continue;
				}
				$take = min($count, (int)$purchase['quantity']);
				$db->where('id', $purchase['id']);
				$db->update('gift_card_purchases', $take === (int)$purchase['quantity']
					? array('status' => 'cancelled', 'updated_at' => $now)
					: array('quantity' => (int)$purchase['quantity'] - $take, 'updated_at' => $now));
				$cancelled += $take;
				$count -= $take;
			}
			if($count <= 0){
				continue;
			}
			$cards = $db->rawQuery('SELECT c.* FROM gift_cards c JOIN gift_card_purchases p ON p.id = c.purchase_id
				WHERE p.order_item_id = ? AND c.disabled_at IS NULL ORDER BY (c.balance_cents = c.initial_cents) DESC, c.balance_cents DESC, c.id DESC LIMIT '.(int)$count, array($item_id));
			foreach($cards as $card){
				PouchGiftCards::setDisabled($db, $card, true);
				$disabled[] = PouchGiftCards::label($card).((int)$card['balance_cents'] < (int)$card['initial_cents'] ? ' ('.PouchMoney::format($card['balance_cents'], $card['currency']).' left of '.PouchMoney::format($card['initial_cents'], $card['currency']).')' : '');
			}
		}
		$parts = array();
		if($cancelled > 0){
			$parts[] = $cancelled.' scheduled gift '.($cancelled === 1 ? 'card was' : 'cards were').' cancelled';
		}
		if(count($disabled) > 0){
			$parts[] = 'gift '.(count($disabled) === 1 ? 'card ' : 'cards ').implode(', ', $disabled).(count($disabled) === 1 ? ' was' : ' were').' disabled';
		}
		return count($parts) > 0 ? ucfirst(implode('; ', $parts)).'.' : '';
	}

	//An order's purchases, oldest first, each with its cards
	public static function forOrder($db, $order_id){
		$db->where('order_id', (int)$order_id);
		$db->orderBy('id', 'asc');
		$purchases = $db->get('gift_card_purchases');
		foreach($purchases as &$purchase){
			$db->where('purchase_id', (int)$purchase['id']);
			$db->orderBy('id', 'asc');
			$purchase['cards'] = $db->get('gift_cards');
		}
		return $purchases;
	}

	//Gift card lines' details as stored in the session, for PouchCart
	public static function &sessionDetails(){
		if(!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])){
			$_SESSION[self::SESSION_KEY] = array();
		}
		return $_SESSION[self::SESSION_KEY];
	}
}
?>
