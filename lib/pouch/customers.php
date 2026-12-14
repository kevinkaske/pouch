<?php
//Optional shopper accounts. There are no passwords: a shopper asks for a
//sign-in link by email, and the link signs them in once. The account is made on
//first sign-in, and orders placed with the same email belong to it.
final class PouchCustomers{
	const SESSION_KEY = 'pouch_customer_id';
	const LINK_MINUTES = 30;
	const LINKS_PER_HOUR = 3;
	//Links one visitor's address can ask for in an hour, across every email
	const LINKS_PER_ADDRESS_PER_HOUR = 10;
	//The address fields an account keeps, the same as the checkout form's
	const ADDRESS_FIELDS = array('customer_name', 'phone', 'address_line1', 'address_line2', 'city', 'region', 'postal_code', 'country');

	public static function normalizeEmail($email){
		return mb_strtolower(trim((string)$email));
	}

	//Validates the sign-in form's email. Returns array($email, $error).
	public static function validateEmail($input){
		$email = self::normalizeEmail(PouchText::input($input));
		if($email === '' || PouchText::length($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false){
			return array($email, 'Enter a valid email address.');
		}
		return array($email, null);
	}

	//A new sign-in link token for this email, or null after too many requests in
	//the last hour. Only the token's hash is stored.
	public static function createLink($db, $email, $ip = null){
		$email = self::normalizeEmail($email);
		$since = date('Y-m-d H:i:s', time() - 3600);
		$db->where('email', $email);
		$db->where('created_at', $since, '>=');
		if((int)$db->getValue('customer_sign_in_links', 'COUNT(*)') >= self::LINKS_PER_HOUR){
			return null;
		}
		if($ip !== null && $ip !== ''){
			$db->where('ip_address', (string)$ip);
			$db->where('created_at', $since, '>=');
			if((int)$db->getValue('customer_sign_in_links', 'COUNT(*)') >= self::LINKS_PER_ADDRESS_PER_HOUR){
				return null;
			}
		}
		$token = bin2hex(random_bytes(32));
		$db->insert('customer_sign_in_links', array(
			'email' => $email,
			'ip_address' => $ip !== null && $ip !== '' ? mb_substr((string)$ip, 0, 45) : null,
			'token_hash' => hash('sha256', $token),
			'expires_at' => date('Y-m-d H:i:s', time() + 60 * self::LINK_MINUTES),
			'created_at' => date('Y-m-d H:i:s'),
		));
		return $token;
	}

	//Whether a token is one that would sign someone in, without using it up
	public static function linkIsValid($db, $token){
		return self::findLink($db, $token) !== null;
	}

	//Uses up a sign-in link. Returns the customer it signs in (made if new, with
	//past orders under that email linked), or null if the link is invalid,
	//expired or already used. Every link for that email stops working.
	public static function useLink($db, $token){
		$link = self::findLink($db, $token);
		if($link === null){
			return null;
		}
		$db->where('email', $link['email']);
		$db->delete('customer_sign_in_links');
		//Two tabs could use the same link at once; only the one that deleted it signs in
		if($db->count < 1){
			return null;
		}
		$customer = self::findOrCreate($db, $link['email']);
		$db->where('id', $customer['id']);
		$db->update('customers', array('last_sign_in_at' => date('Y-m-d H:i:s')));
		self::linkOrders($db, $customer);
		return $customer;
	}

	private static function findLink($db, $token){
		if(!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1){
			return null;
		}
		$db->where('token_hash', hash('sha256', $token));
		$db->where('expires_at', date('Y-m-d H:i:s'), '>');
		return $db->getOne('customer_sign_in_links') ?: null;
	}

	public static function findOrCreate($db, $email){
		$email = self::normalizeEmail($email);
		$db->where('email', $email);
		$customer = $db->getOne('customers');
		if($customer){
			return $customer;
		}
		$now = date('Y-m-d H:i:s');
		$db->rawQuery('INSERT IGNORE INTO customers (email, created_at, updated_at) VALUES (?, ?, ?)', array($email, $now, $now));
		$db->where('email', $email);
		return $db->getOne('customers');
	}

	public static function find($db, $id){
		if(!$id){
			return null;
		}
		$db->where('id', (int)$id);
		return $db->getOne('customers') ?: null;
	}

	//The customer with this email, or null
	public static function findByEmail($db, $email){
		$db->where('email', self::normalizeEmail($email));
		return $db->getOne('customers') ?: null;
	}

	//Orders placed with the customer's email that aren't linked to an account yet
	public static function linkOrders($db, array $customer){
		$db->rawQuery('UPDATE orders SET customer_id = ? WHERE customer_id IS NULL AND LOWER(email) = ?', array($customer['id'], self::normalizeEmail($customer['email'])));
	}

	//The customer's orders, newest first
	public static function orders($db, array $customer){
		$db->where('customer_id', $customer['id']);
		$db->orderBy('created_at', 'desc');
		$db->orderBy('id', 'desc');
		return $db->get('orders');
	}

	//The saved address, with every field present ('' when not set)
	public static function address(array $customer){
		$address = array();
		foreach(self::ADDRESS_FIELDS as $field){
			$address[$field] = (string)($customer[$field] ?? '');
		}
		return $address;
	}

	public static function hasAddress(array $customer){
		return (string)($customer['address_line1'] ?? '') !== '';
	}

	//Saves an address that PouchOrders::validateCustomer() has checked
	public static function saveAddress($db, array $customer, array $clean){
		$values = array('updated_at' => date('Y-m-d H:i:s'));
		foreach(self::ADDRESS_FIELDS as $field){
			$value = (string)($clean[$field] ?? '');
			$values[$field] = $value === '' ? null : $value;
		}
		$db->where('id', $customer['id']);
		$db->update('customers', $values);
	}

	//Removes the account. Orders stay (the store needs them) but are no longer
	//linked to it.
	public static function delete($db, array $customer){
		PouchCartReminders::deleteFor($db, $customer['email']);
		$db->where('email', self::normalizeEmail($customer['email']));
		$db->delete('customer_sign_in_links');
		$db->where('id', $customer['id']);
		$db->delete('customers');
	}

	//Accounts for the admin list, with order counts and paid totals
	public static function forAdmin($db, $q = '', $page = 1){
		if($q !== ''){
			$like = '%'.addcslashes($q, '%_\\').'%';
			$db->where('(c.email LIKE ? OR c.customer_name LIKE ?)', array($like, $like));
		}
		$db->join('orders o', 'o.customer_id = c.id', 'LEFT');
		$db->groupBy('c.id');
		$db->orderBy('c.created_at', 'desc');
		$db->pageLimit = 50;
		$rows = $db->paginate('customers c', max(1, (int)$page), array(
			'c.*', 'COUNT(o.id) AS order_count',
			"COALESCE(SUM(CASE WHEN o.status IN ('paid', 'fulfilled') THEN o.total_cents ELSE 0 END), 0) AS spent_cents",
			'MAX(o.created_at) AS last_order_at',
		));
		return array($rows, (int)$db->totalPages);
	}
}
?>
