<?php
//Abandoned checkouts and the one reminder email each gets. A checkout is saved
//once the shopper gives an email at checkout (only while the store has
//reminders turned on); placing an order closes it. The send_cart_reminders job
//emails checkouts left alone for the store's delay, with a link back to the
//cart and one to stop reminders.
final class PouchCartReminders{
	//The abandoned checkout this browser is on
	const SESSION_KEY = 'pouch_checkout_id';
	const STATUSES = array(
		'open' => 'Not reminded yet',
		'reminded' => 'Reminded',
		'recovered' => 'Recovered',
		'closed' => 'Ordered',
	);
	//Older checkouts aren't reminded: the shopper has moved on
	const MAX_AGE_HOURS = 72;
	//And they're deleted after this many days
	const KEEP_DAYS = 30;

	public static function enabled(array $settings){
		return ($settings['cart_reminders'] ?? '0') === '1';
	}

	//Saves or updates this browser's checkout. Returns its id, or null when
	//there's nothing to save (reminders off, no valid email, or an empty cart).
	public static function remember($db, array $settings, $email, ?int $customer_id, array $items, $subtotal_cents, $existing_id = null){
		$email = PouchCustomers::normalizeEmail((string)$email);
		if(!self::enabled($settings) || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190 || count($items) === 0){
			return null;
		}
		$now = date('Y-m-d H:i:s');
		$values = array(
			'email' => $email,
			'customer_id' => $customer_id,
			'items' => json_encode($items),
			'subtotal_cents' => (int)$subtotal_cents,
			'currency' => $settings['currency'],
			'updated_at' => $now,
		);
		if($existing_id !== null){
			$db->where('id', (int)$existing_id);
			$db->where('status', array('open', 'reminded'), 'IN');
			$db->update('abandoned_checkouts', $values);
			if($db->count === 1 || self::find($db, $existing_id, array('open', 'reminded')) !== null){
				return (int)$existing_id;
			}
		}
		return (int)$db->insert('abandoned_checkouts', $values + array(
			'token' => bin2hex(random_bytes(32)),
			'status' => 'open',
			'created_at' => $now,
		));
	}

	//An order was placed: this browser's checkout and the email's other open ones
	//are done. Returns true when it came after a reminder (a recovered cart).
	public static function orderPlaced($db, ?int $session_id, array $order){
		$rows = $db->rawQuery('SELECT * FROM abandoned_checkouts WHERE status IN (\'open\', \'reminded\') AND (id = ? OR email = ?)',
			array((int)$session_id, PouchCustomers::normalizeEmail($order['email'])));
		$recovered = false;
		foreach($rows as $row){
			$was_reminded = $row['status'] === 'reminded';
			$recovered = $recovered || $was_reminded;
			$db->where('id', $row['id']);
			$db->update('abandoned_checkouts', array('status' => $was_reminded ? 'recovered' : 'closed', 'order_id' => (int)$order['id'], 'updated_at' => date('Y-m-d H:i:s')));
		}
		if($recovered){
			PouchOrders::addEvent($db, $order['id'], 'placed', 'The customer came back after a cart reminder email.');
		}
		return $recovered;
	}

	public static function find($db, $id, array $statuses = array()){
		$db->where('id', (int)$id);
		if(count($statuses) > 0){
			$db->where('status', $statuses, 'IN');
		}
		return $db->getOne('abandoned_checkouts') ?: null;
	}

	public static function findByToken($db, $token){
		if(!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1){
			return null;
		}
		$db->where('token', $token);
		return $db->getOne('abandoned_checkouts') ?: null;
	}

	//The saved cart, as key => quantity, with keys that no longer parse dropped
	public static function items(array $checkout){
		$items = array();
		foreach(json_decode($checkout['items'], true) ?: array() as $key => $quantity){
			if(PouchCart::parseKey($key) !== null && (int)$quantity > 0){
				$items[(string)$key] = min(PouchCart::MAX_QUANTITY, (int)$quantity);
			}
		}
		return $items;
	}

	//Puts a saved checkout's items in a cart, keeping what's already there
	public static function restoreInto(PouchCart $cart, array $checkout){
		foreach(self::items($checkout) as $key => $quantity){
			list($product_id, $variant_id) = PouchCart::parseKey($key);
			if(!isset($cart->items()[$key])){
				$cart->add($product_id, $quantity, $variant_id);
			}
		}
	}

	public static function optOut($db, $email){
		$db->rawQuery('INSERT IGNORE INTO cart_reminder_opt_outs (email, created_at) VALUES (?, ?)', array(PouchCustomers::normalizeEmail($email), date('Y-m-d H:i:s')));
		$db->where('email', PouchCustomers::normalizeEmail($email));
		$db->where('status', 'open');
		$db->update('abandoned_checkouts', array('status' => 'closed', 'updated_at' => date('Y-m-d H:i:s')));
	}

	public static function optedOut($db, $email){
		$db->where('email', PouchCustomers::normalizeEmail($email));
		return $db->has('cart_reminder_opt_outs');
	}

	//Checkouts to remind now: open, left alone for the store's delay but not
	//longer than MAX_AGE_HOURS, from shoppers who haven't opted out
	public static function due($db, array $settings, $now = null){
		$now = strtotime($now ?? date('Y-m-d H:i:s'));
		$hours = max(1, (int)($settings['cart_reminder_hours'] ?? 4));
		return $db->rawQuery('SELECT a.* FROM abandoned_checkouts a
			WHERE a.status = \'open\' AND a.updated_at <= ? AND a.updated_at >= ?
			AND NOT EXISTS (SELECT 1 FROM cart_reminder_opt_outs x WHERE x.email = a.email)
			ORDER BY a.id', array(date('Y-m-d H:i:s', $now - $hours * 3600), date('Y-m-d H:i:s', $now - self::MAX_AGE_HOURS * 3600)));
	}

	//Sends the reminders that are due. Returns array($sent, $skipped).
	public static function sendDue($db, array $settings, array $config, $now = null){
		if(!self::enabled($settings)){
			return array(0, 0);
		}
		$sent = 0;
		$skipped = 0;
		foreach(self::due($db, $settings, $now) as $checkout){
			//Claimed first, so two runs at once never send it twice, and the email is
			//saved with the claim, so a run that stops partway can't lose it
			$db->startTransaction();
			try{
				$db->where('id', $checkout['id']);
				$db->where('status', 'open');
				$db->update('abandoned_checkouts', array('status' => 'reminded', 'reminded_at' => date('Y-m-d H:i:s')));
				if($db->count !== 1){
					$db->rollback();
					continue;
				}
				$items = self::items($checkout);
				list($lines) = (new PouchCart($items))->lines($db);
				$message = null;
				if(count($lines) === 0 || self::orderedSince($db, $checkout)){
					//Nothing left that can be bought, or they ordered another way
					$db->where('id', $checkout['id']);
					$db->update('abandoned_checkouts', array('status' => 'closed', 'reminded_at' => null));
					$skipped++;
				}else{
					$message = PouchNotifications::cartReminder($db, $checkout, $lines, $settings, $config, true);
					$sent++;
				}
				$db->commit();
			}catch(Throwable $e){
				$db->rollback();
				throw $e;
			}
			if($message !== null){
				PouchMail::deliver($db, array($message), $settings, $config);
			}
		}
		return array($sent, $skipped);
	}

	private static function orderedSince($db, array $checkout){
		return (bool)$db->rawQueryValue('SELECT 1 FROM orders WHERE email = ? AND created_at >= ? LIMIT 1', array($checkout['email'], $checkout['created_at']));
	}

	//Deletes checkouts not touched for KEEP_DAYS. Returns how many.
	public static function prune($db, $now = null){
		$before = date('Y-m-d H:i:s', strtotime($now ?? date('Y-m-d H:i:s')) - self::KEEP_DAYS * 86400);
		$db->where('updated_at', $before, '<');
		$db->delete('abandoned_checkouts');
		return (int)$db->count;
	}

	//A shopper's saved checkouts go with their account
	public static function deleteFor($db, $email){
		$db->where('email', PouchCustomers::normalizeEmail($email));
		$db->delete('abandoned_checkouts');
	}

	//A page of checkouts, newest first. Returns array($rows, $total_pages).
	public static function forAdmin($db, $status, $page = 1){
		if(isset(self::STATUSES[$status])){
			$db->where('a.status', $status);
		}
		$db->join('orders o', 'o.id = a.order_id', 'LEFT');
		$db->orderBy('a.updated_at', 'desc');
		$db->pageLimit = 50;
		$rows = $db->paginate('abandoned_checkouts a', max(1, (int)$page), array('a.*', 'o.number AS order_number', 'o.total_cents AS order_total_cents'));
		return array($rows, (int)$db->totalPages);
	}

	//Reminders sent, carts recovered (orders placed after one) and what those
	//orders paid, over the last $days
	public static function stats($db, $days = 30, $now = null){
		$since = date('Y-m-d H:i:s', strtotime($now ?? date('Y-m-d H:i:s')) - $days * 86400);
		$row = $db->rawQueryOne('SELECT COUNT(*) AS reminded, SUM(a.status = \'recovered\') AS recovered,
			COALESCE(SUM(CASE WHEN a.status = \'recovered\' AND o.status IN (\'paid\', \'fulfilled\') THEN o.total_cents ELSE 0 END), 0) AS recovered_cents
			FROM abandoned_checkouts a LEFT JOIN orders o ON o.id = a.order_id WHERE a.reminded_at >= ?', array($since));
		return array('reminded' => (int)$row['reminded'], 'recovered' => (int)$row['recovered'], 'recovered_cents' => (int)$row['recovered_cents']);
	}

	//"2 × Mug, 1 × Cup"
	public static function describe($db, array $checkout){
		$items = self::items($checkout);
		list($lines) = (new PouchCart($items))->lines($db);
		return implode(', ', array_map(function($line){
			return $line['quantity'].' × '.$line['product']['name'].($line['variant_name'] ? ' ('.$line['variant_name'].')' : '');
		}, $lines));
	}
}
?>
