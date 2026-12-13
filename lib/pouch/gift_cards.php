<?php
//Gift cards, which are also store credit. A card has a secret code (only its
//hash is stored) and a balance that shoppers spend at checkout; the rest of the
//order is paid as usual. Every balance change is kept in gift_card_transactions.
final class PouchGiftCards{
	const SESSION_KEY = 'pouch_gift_card_code';
	//No 0/O or 1/I, which are easy to mix up when typed
	const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	const CODE_LENGTH = 16;
	//$10,000 in minor units: more than anyone should put on one card by mistake
	const MAX_CENTS = 1000000;

	//"ABCD-EFGH-JKLM-NPQR": 16 characters from 32, so 80 random bits
	public static function generateCode(){
		$code = '';
		for($i = 0; $i < self::CODE_LENGTH; $i++){
			$code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
		}
		return implode('-', str_split($code, 4));
	}

	//A code as typed, upper case without spaces or dashes
	public static function normalize($code){
		return preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$code));
	}

	public static function hash($code){
		return hash('sha256', self::normalize($code));
	}

	//"…NPQR", for showing a card without its code
	public static function label(array $card){
		return '…'.$card['last4'];
	}

	public static function find($db, $code){
		$normalized = self::normalize($code);
		if(strlen($normalized) !== self::CODE_LENGTH){
			return null;
		}
		$db->where('code_hash', self::hash($normalized));
		return $db->getOne('gift_cards') ?: null;
	}

	public static function findById($db, $id){
		$db->where('id', (int)$id);
		return $db->getOne('gift_cards') ?: null;
	}

	//The card for a code, if it can be spent. Returns array($card, null) or
	//array(null, $reason for the shopper).
	public static function check($db, $code, $currency){
		$card = self::find($db, $code);
		if($card === null){
			return array(null, 'We don\'t recognize that gift card code. Check it and try again.');
		}
		$problem = self::problem($card, $currency);
		return $problem === null ? array($card, null) : array(null, $problem);
	}

	//Why a card can't be spent now, or null
	public static function problem(array $card, $currency){
		if($card['disabled_at'] !== null){
			return 'Gift card '.self::label($card).' can\'t be used. Contact us if you think that\'s a mistake.';
		}
		if($card['currency'] !== $currency){
			return 'Gift card '.self::label($card).' is in '.$card['currency'].', but the store now uses '.$currency.'.';
		}
		if((int)$card['balance_cents'] <= 0){
			return 'Gift card '.self::label($card).' has no balance left.';
		}
		return null;
	}

	//How much of $total_cents a card pays
	public static function applied(?array $card, $total_cents){
		return $card === null ? 0 : max(0, min((int)$card['balance_cents'], (int)$total_cents));
	}

	//Validates the issue form: amount, email (optional, to send it to) and note.
	//Returns array($clean, $errors).
	public static function validate(array $input, $currency){
		$errors = array();
		$clean = array(
			'amount_cents' => PouchMoney::parse($input['amount'] ?? ''),
			'email' => PouchText::input($input['email'] ?? ''),
			'note' => PouchText::input($input['note'] ?? ''),
		);
		if($clean['amount_cents'] === null || $clean['amount_cents'] <= 0 || $clean['amount_cents'] > self::MAX_CENTS){
			$errors['amount'] = 'Enter an amount above 0 and up to '.PouchMoney::format(self::MAX_CENTS, $currency).', such as 25.00.';
		}
		if($clean['email'] !== '' && filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false){
			$errors['email'] = 'Enter a valid email address, or leave it blank.';
		}
		if(PouchText::length($clean['note']) > 255){
			$errors['note'] = 'Keep the note to 255 characters or fewer.';
		}
		return array($clean, $errors);
	}

	//Creates a card. Returns array($card_id, $code): the code is only ever known
	//here, so show or send it now.
	public static function issue($db, $amount_cents, $currency, $email, $note, $source, ?array $admin, $order_id = null){
		$now = date('Y-m-d H:i:s');
		$code = self::generateCode();
		$id = (int)$db->insert('gift_cards', array(
			'code_hash' => self::hash($code),
			'last4' => substr(self::normalize($code), -4),
			'initial_cents' => (int)$amount_cents,
			'balance_cents' => (int)$amount_cents,
			'currency' => $currency,
			'email' => $email !== null && $email !== '' ? $email : null,
			'note' => $note !== null && $note !== '' ? $note : null,
			'source' => $source,
			'order_id' => $order_id,
			'admin_user_id' => $admin ? (int)$admin['id'] : null,
			'created_at' => $now,
			'updated_at' => $now,
		));
		if($id === 0){
			throw new RuntimeException('Could not save the gift card: '.$db->getLastError());
		}
		self::record($db, $id, (int)$amount_cents, 'issued', $order_id, $admin, $note);
		return array($id, $code);
	}

	//Takes $amount_cents off a card for an order, only if the balance is still
	//there. Run inside the order's transaction. False when it isn't.
	public static function redeem($db, $card_id, $amount_cents, $order_id){
		$db->rawQuery('UPDATE gift_cards SET balance_cents = balance_cents - ?, updated_at = ? WHERE id = ? AND balance_cents >= ? AND disabled_at IS NULL',
			array((int)$amount_cents, date('Y-m-d H:i:s'), (int)$card_id, (int)$amount_cents));
		if((int)$db->count !== 1){
			return false;
		}
		self::record($db, $card_id, -(int)$amount_cents, 'redeemed', $order_id, null, null);
		return true;
	}

	//Adds to a card's balance: kind is restored (an unpaid order was cancelled),
	//refund (store credit) or adjusted (by an admin, either way)
	public static function credit($db, $card_id, $amount_cents, $kind, $order_id = null, ?array $admin = null, $note = null){
		$db->rawQuery('UPDATE gift_cards SET balance_cents = GREATEST(0, CAST(balance_cents AS SIGNED) + ?), updated_at = ? WHERE id = ?',
			array((int)$amount_cents, date('Y-m-d H:i:s'), (int)$card_id));
		self::record($db, $card_id, (int)$amount_cents, $kind, $order_id, $admin, $note);
	}

	//Gives an unpaid order's gift card amount back, when the order is cancelled
	public static function restoreFor($db, array $order){
		if($order['gift_card_id'] === null || (int)$order['gift_card_cents'] <= 0){
			return;
		}
		self::credit($db, $order['gift_card_id'], (int)$order['gift_card_cents'], 'restored', $order['id'], null, 'Order '.$order['number'].' was cancelled before it was paid.');
	}

	//Validates an admin's balance change: adjust ("+10.00" or "-5"), note
	//(required). Returns array($cents, $note, $errors).
	public static function validateAdjustment(array $card, array $input){
		$errors = array();
		$text = str_replace(' ', '', PouchText::input($input['adjust'] ?? ''));
		$sign = substr($text, 0, 1) === '-' ? -1 : 1;
		$cents = PouchMoney::parse(ltrim($text, '+-'));
		$note = PouchText::input($input['note'] ?? '');
		if($cents === null || $cents === 0){
			$errors['adjust'] = 'Enter an amount to add, such as 10.00, or to take off, such as -10.00.';
		}elseif($sign < 0 && $cents > (int)$card['balance_cents']){
			$errors['adjust'] = 'The card only has '.PouchMoney::format($card['balance_cents'], $card['currency']).' to take off.';
		}elseif($sign > 0 && (int)$card['balance_cents'] + $cents > self::MAX_CENTS){
			$errors['adjust'] = 'A card can hold up to '.PouchMoney::format(self::MAX_CENTS, $card['currency']).'.';
		}
		if($note === '' || PouchText::length($note) > 255){
			$errors['note'] = 'Say why, in up to 255 characters. It\'s kept with the card\'s history.';
		}
		return array($sign * (int)$cents, $note, $errors);
	}

	public static function setDisabled($db, array $card, $disabled){
		$db->where('id', $card['id']);
		$db->update('gift_cards', array('disabled_at' => $disabled ? date('Y-m-d H:i:s') : null, 'updated_at' => date('Y-m-d H:i:s')));
	}

	//A page of cards, newest first, optionally matching an email or the last
	//four characters of a code. Returns array($cards, $total_pages).
	public static function forAdmin($db, $q = '', $page = 1){
		if($q !== ''){
			$db->where('(email LIKE ? OR last4 = ?)', array('%'.addcslashes($q, '%_\\').'%', substr(self::normalize($q), -4)));
		}
		$db->orderBy('id', 'desc');
		$db->pageLimit = 50;
		$rows = $db->paginate('gift_cards', max(1, (int)$page));
		return array($rows, (int)$db->totalPages);
	}

	//"Active", "Used up" or "Disabled"
	public static function status(array $card){
		if($card['disabled_at'] !== null){
			return 'Disabled';
		}
		return (int)$card['balance_cents'] > 0 ? 'Active' : 'Used up';
	}

	//A card's history, newest first, with each admin's name and order number
	public static function history($db, $card_id){
		return $db->rawQuery('SELECT t.*, a.name AS admin_name, o.number AS order_number FROM gift_card_transactions t
			LEFT JOIN admin_users a ON a.id = t.admin_user_id LEFT JOIN orders o ON o.id = t.order_id
			WHERE t.gift_card_id = ? ORDER BY t.id DESC', array((int)$card_id));
	}

	const KINDS = array('issued' => 'Issued', 'redeemed' => 'Spent', 'restored' => 'Given back', 'refund' => 'Store credit', 'adjusted' => 'Adjusted');

	private static function record($db, $card_id, $amount_cents, $kind, $order_id, ?array $admin, $note){
		$db->insert('gift_card_transactions', array(
			'gift_card_id' => (int)$card_id,
			'amount_cents' => (int)$amount_cents,
			'kind' => $kind,
			'order_id' => $order_id,
			'admin_user_id' => $admin ? (int)$admin['id'] : null,
			'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 255) : null,
			'created_at' => date('Y-m-d H:i:s'),
		));
	}
}
?>
