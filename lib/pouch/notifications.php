<?php
//The emails Pouch sends, and who gets them
final class PouchNotifications{
	//After checkout: a confirmation to the shopper and an alert to the store.
	//Sent once per order: the order is marked in the same transaction that saves
	//the emails, so a request that stops partway leaves it for the check_payments
	//job (sendMissedConfirmations) rather than losing it.
	public static function orderPlaced($db, $order_id, array $settings, array $config){
		self::confirm($db, $order_id, $settings, $config, true);
	}

	//The shopper's confirmation alone, for orders made through the API
	public static function orderConfirmation($db, $order_id, array $settings, array $config){
		self::confirm($db, $order_id, $settings, $config, false);
	}

	private static function confirm($db, $order_id, array $settings, array $config, $alert_store){
		$messages = array();
		$db->startTransaction();
		try{
			$db->where('id', (int)$order_id);
			$db->where('confirmation_sent_at', null, 'IS');
			$db->update('orders', array('confirmation_sent_at' => date('Y-m-d H:i:s')));
			if($db->count !== 1){
				$db->rollback();
				return;
			}
			list($order, $items) = self::load($db, $order_id);
			$vars = array('order' => $order, 'items' => $items, 'order_url' => appUrl('/orders/'.$order['access_token']),
				'downloads' => PouchDownloads::orderProblem($order, $settings) === null ? PouchDownloads::forOrder($db, $order, $settings) : array(),
				'software' => PouchReleases::forOrder($db, $order, $settings, $config));
			$messages[] = PouchMail::queue($db, $order['email'], 'Your '.$settings['store_name'].' order '.$order['number'], 'order_confirmation', $vars, $settings, $config);
			if($alert_store){
				unset($vars['downloads'], $vars['software']);
				$vars['admin_url'] = appUrl('/admin/orders/'.$order['number']);
				foreach(self::storeRecipients($db, $settings) as $to){
					$messages[] = PouchMail::queue($db, $to, 'New order '.$order['number'].' ('.PouchMoney::format($order['total_cents'], $order['currency']).')', 'new_order', $vars, $settings, $config);
				}
			}
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		PouchMail::deliver($db, $messages, $settings, $config);
	}

	//For the check_payments job: confirmations for orders paid online in the
	//last two days that a stopped request never sent. Returns how many were sent.
	public static function sendMissedConfirmations($db, array $settings, array $config, $now = null){
		$now = $now ?? time();
		$rows = $db->rawQuery('SELECT id FROM orders WHERE confirmation_sent_at IS NULL AND paid_at IS NOT NULL AND payment_method <> \'manual\'
			AND paid_at BETWEEN ? AND ? ORDER BY id LIMIT 200', array(date('Y-m-d H:i:s', $now - 2 * 86400), date('Y-m-d H:i:s', $now - 600)));
		foreach($rows as $row){
			self::orderPlaced($db, (int)$row['id'], $settings, $config);
		}
		return count($rows);
	}

	//Once an order is paid: issues and emails its gift cards that are due today
	public static function giftCardsDue($db, $order_id, array $settings, array $config){
		PouchGiftCardSales::deliver($db, $settings, $config, $order_id);
	}

	//When an order with downloads is marked paid by the store (online payments
	//and gift cards send them with the order confirmation instead)
	public static function downloadsReady($db, $order_id, array $settings, array $config){
		list($order, $items) = self::load($db, $order_id);
		$downloads = PouchDownloads::orderProblem($order, $settings) === null ? PouchDownloads::forOrder($db, $order, $settings) : array();
		$software = PouchReleases::forOrder($db, $order, $settings, $config);
		if(count($downloads) === 0 && count($software) === 0){
			return;
		}
		PouchMail::send($db, $order['email'], 'Your downloads from '.$settings['store_name'].' order '.$order['number'], 'downloads_ready',
			array('order' => $order, 'downloads' => $downloads, 'software' => $software, 'order_url' => appUrl('/orders/'.$order['access_token'])), $settings, $config);
	}

	//When an order is marked fulfilled
	public static function orderShipped($db, $order_id, array $settings, array $config){
		list($order, $items) = self::load($db, $order_id);
		PouchMail::send($db, $order['email'], 'Your '.$settings['store_name'].' order '.$order['number'].' has shipped', 'order_shipped',
			array('order' => $order, 'items' => $items, 'order_url' => appUrl('/orders/'.$order['access_token'])), $settings, $config);
	}

	//A gift card issued in the admin or through the API, with its code
	public static function giftCardIssued($db, $card_id, $code, array $settings, array $config){
		$card = PouchGiftCards::findById($db, $card_id);
		if(!$card || $card['email'] === null){
			return;
		}
		$id = PouchMail::queue($db, $card['email'], 'Your '.$settings['store_name'].' gift card', 'gift_card', array(
			'card' => $card,
			'code' => $code,
			'shop_url' => appUrl('/products'),
		), $settings, $config);
		PouchGiftCards::setEmail($db, $card_id, $id);
		PouchMail::deliver($db, array($id), $settings, $config);
	}

	//A gift card's new code, in place of one that stopped working. Only saved
	//(PouchMail::queue), with the new code. Returns the message's id.
	public static function giftCardReplaced($db, $card_id, $code, array $settings, array $config){
		$card = PouchGiftCards::findById($db, $card_id);
		//A gift bought in the store: say again who it's from, as the first email may not have arrived
		$db->where('id', (int)$card['purchase_id']);
		$purchase = $db->getOne('gift_card_purchases') ?: null;
		$id = PouchMail::queue($db, $card['email'], 'A new code for your '.$settings['store_name'].' gift card', 'gift_card_replaced', array(
			'card' => $card,
			'purchase' => $purchase,
			'code' => $code,
			'shop_url' => appUrl('/products'),
		), $settings, $config);
		PouchGiftCards::setEmail($db, $card_id, $id);
		return $id;
	}

	//One reminder about a checkout the shopper didn't finish. $lines are the
	//cart's current lines (PouchCart::lines). With $queue, the email is only
	//saved (PouchMail::queue). Returns the message's id.
	public static function cartReminder($db, array $checkout, array $lines, array $settings, array $config, $queue = false){
		return PouchMail::{$queue ? 'queue' : 'send'}($db, $checkout['email'], 'You left something in your '.$settings['store_name'].' cart', 'cart_reminder', array(
			'lines' => $lines,
			'cart_url' => appUrl('/cart/restore/'.$checkout['token']),
			'stop_url' => appUrl('/cart/reminders/stop/'.$checkout['token']),
		), $settings, $config);
	}

	//A customer asked for a return: tell the store
	//Tells the store a review is waiting for approval
	public static function reviewSubmitted($db, $review_id, array $settings, array $config){
		$review = PouchReviews::find($db, $review_id);
		if($review === null){
			return;
		}
		foreach(self::storeRecipients($db, $settings) as $to){
			PouchMail::send($db, $to, 'New '.$review['rating'].'-star review of '.$review['product_name'], 'review_submitted', array(
				'review' => $review,
				'admin_url' => appUrl('/admin/reviews'),
			), $settings, $config);
		}
	}

	public static function returnRequested($db, $request_id, array $settings, array $config){
		$request = PouchReturns::find($db, $request_id);
		if($request === null){
			return;
		}
		list($order) = self::load($db, $request['order_id']);
		foreach(self::storeRecipients($db, $settings) as $to){
			PouchMail::send($db, $to, 'Return requested for order '.$order['number'], 'return_requested', array(
				'order' => $order,
				'request' => $request,
				'admin_url' => appUrl('/admin/orders/'.$order['number']),
			), $settings, $config);
		}
	}

	//The store approved or declined a return: tell the customer
	public static function returnDecided($db, $request_id, array $settings, array $config){
		$request = PouchReturns::find($db, $request_id);
		if($request === null || !in_array($request['status'], array('approved', 'declined'), true)){
			return;
		}
		list($order) = self::load($db, $request['order_id']);
		$exchange = $request['refund_to'] === PouchReturns::EXCHANGE;
		$subject = $request['status'] === 'approved'
			? 'Your '.($exchange ? 'exchange' : 'return').' for '.$settings['store_name'].' order '.$order['number'].' is approved'
			: 'About your '.($exchange ? 'exchange' : 'return').' for '.$settings['store_name'].' order '.$order['number'];
		$replacement = PouchExchanges::replacement($db, $request);
		PouchMail::send($db, $order['email'], $subject, 'return_decided', array(
			'order' => $order,
			'request' => $request,
			'replacement' => $replacement,
			'replacement_url' => $replacement ? appUrl('/orders/'.$replacement['access_token']) : null,
			'order_url' => appUrl('/orders/'.$order['access_token']),
		), $settings, $config);
	}

	//After a refund or return made in the admin
	//$gift_card_code is the code of a new gift card the refund went on, if any
	//With $queue, the email is only saved (PouchMail::queue). Returns the message's id, or null.
	public static function orderRefunded($db, $refund_id, $gift_card_code, array $settings, array $config, $queue = false){
		$db->where('id', (int)$refund_id);
		$refund = $db->getOne('refunds');
		if(!$refund){
			return null;
		}
		list($order) = self::load($db, $refund['order_id']);
		$subject = (int)$refund['amount_cents'] > 0
			? 'Your refund for '.$settings['store_name'].' order '.$order['number']
			: 'Your return for '.$settings['store_name'].' order '.$order['number'];
		$id = PouchMail::{$queue ? 'queue' : 'send'}($db, $order['email'], $subject, 'order_refunded', array(
			'order' => $order,
			'refund' => $refund,
			'returned' => PouchRefunds::items($db, $refund_id),
			'gift_card_code' => $gift_card_code,
			'gift_card' => $refund['gift_card_id'] !== null ? PouchGiftCards::findById($db, $refund['gift_card_id']) : null,
			'order_url' => appUrl('/orders/'.$order['access_token']),
		), $settings, $config);
		if($gift_card_code !== null && $refund['gift_card_id'] !== null){
			PouchGiftCards::setEmail($db, $refund['gift_card_id'], $id);
		}
		return $id;
	}

	//After an order took stock down to the low-stock level. $items come from
	//PouchOrders::place()['low_stock'].
	public static function lowStock($db, array $items, array $settings, array $config){
		if(count($items) === 0 || ($settings['low_stock_alerts'] ?? '1') !== '1'){
			return;
		}
		$first = $items[0]['name'].($items[0]['variant_name'] ? ' ('.$items[0]['variant_name'].')' : '');
		$subject = count($items) === 1 ? 'Low stock: '.$first : 'Low stock: '.$first.' and '.(count($items) - 1).' more';
		foreach(self::storeRecipients($db, $settings) as $to){
			PouchMail::send($db, $to, $subject, 'low_stock', array('items' => $items, 'threshold' => (int)$settings['low_stock_threshold']), $settings, $config);
		}
	}

	public static function passwordReset($db, array $admin, $reset_url, array $settings, array $config){
		PouchMail::send($db, $admin['email'], 'Reset your '.$settings['store_name'].' admin password', 'password_reset',
			array('admin' => $admin, 'reset_url' => $reset_url, 'minutes' => PouchPasswordResets::LIFETIME_MINUTES), $settings, $config);
	}

	//Tells the old address that an admin account's sign-in email changed
	public static function adminEmailChanged($db, array $admin, $new_email, array $settings, array $config){
		PouchMail::send($db, $admin['email'], 'Your '.$settings['store_name'].' admin email was changed', 'admin_email_changed',
			array('admin' => $admin, 'new_email' => $new_email), $settings, $config);
	}

	public static function signInLink($db, $email, $sign_in_url, array $settings, array $config){
		PouchMail::send($db, $email, 'Your sign-in link for '.$settings['store_name'], 'sign_in',
			array('sign_in_url' => $sign_in_url, 'minutes' => PouchCustomers::LINK_MINUTES), $settings, $config);
	}

	//The store's contact email, or every admin when there isn't one
	public static function storeRecipients($db, array $settings){
		if(($settings['contact_email'] ?? '') !== ''){
			return array($settings['contact_email']);
		}
		return array_column($db->get('admin_users', null, array('email')), 'email');
	}

	private static function load($db, $order_id){
		$db->where('id', (int)$order_id);
		$order = $db->getOne('orders');
		$db->where('order_id', (int)$order_id);
		return array($order, $db->get('order_items'));
	}
}

//One-time links for admins who forgot their password. Only a hash of the token
//is stored, so a database leak doesn't reveal working links.
final class PouchPasswordResets{
	const LIFETIME_MINUTES = 60;
	const MAX_PER_HOUR = 3;

	//Creates a reset for the admin with this email. Returns array($admin, $token):
	//$admin is null when there's no such admin, and $token is null when there were
	//too many requests in the last hour.
	public static function create($db, $email){
		$db->where('email', strtolower(trim((string)$email)));
		$admin = $db->getOne('admin_users');
		if(!$admin){
			return array(null, null);
		}
		$db->where('admin_user_id', $admin['id']);
		$db->where('created_at', date('Y-m-d H:i:s', time() - 3600), '>=');
		if((int)$db->getValue('password_resets', 'COUNT(*)') >= self::MAX_PER_HOUR){
			return array($admin, null);
		}
		$token = bin2hex(random_bytes(32));
		$db->insert('password_resets', array(
			'admin_user_id' => $admin['id'],
			'token_hash' => hash('sha256', $token),
			'expires_at' => date('Y-m-d H:i:s', time() + 60 * self::LIFETIME_MINUTES),
			'created_at' => date('Y-m-d H:i:s'),
		));
		return array($admin, $token);
	}

	//The admin a valid, unexpired token belongs to, or null
	public static function find($db, $token){
		if(!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1){
			return null;
		}
		$db->where('token_hash', hash('sha256', $token));
		$db->where('expires_at', date('Y-m-d H:i:s'), '>');
		$reset = $db->getOne('password_resets');
		if(!$reset){
			return null;
		}
		$db->where('id', $reset['admin_user_id']);
		return $db->getOne('admin_users') ?: null;
	}

	//Sets the new password and uses up every reset link for that admin
	public static function complete($db, array $admin, $password, array $config){
		PouchAuth::changePassword($db, $admin, $password, $config);
		$db->where('admin_user_id', $admin['id']);
		$db->delete('password_resets');
	}
}
?>
