<?php
//Admin sign-in with a per email + IP address limit on failed attempts.
final class PouchAuth{
	//Checks an email and password. Returns array($admin, null), or array(null,
	//$error). The admin isn't signed in yet: they may have to enter a code.
	public static function attempt($db, $email, $password, $ip, array $config){
		$email = strtolower(trim((string)$email));
		if(self::lockedOut($db, $email, $ip, $config)){
			return array(null, 'Too many failed attempts. Please wait '.$config['pouch_login_window_minutes'].' minutes and try again.');
		}

		$db->where('email', $email);
		$user = $db->getOne('admin_users');
		//Verify against a dummy hash when there's no such user, so response time doesn't reveal which emails exist
		$hash = $user ? $user['password_hash'] : '$2y$12$ImfJJD8GtSCubFk5O1f/iOtYfW9z.4ZXZyQWNcoUR35.RNWRAMnZy';
		if(!password_verify((string)$password, $hash) || !$user){
			$db->insert('login_attempts', array('email' => $email, 'ip_address' => (string)$ip, 'attempted_at' => date('Y-m-d H:i:s')));
			return array(null, 'That email and password don\'t match an admin account.');
		}

		if(password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT, $config['password_options'])){
			$db->where('id', $user['id']);
			$db->update('admin_users', array('password_hash' => password_hash((string)$password, PASSWORD_DEFAULT, $config['password_options'])));
		}
		$db->where('email', $email);
		$db->where('ip_address', (string)$ip);
		$db->delete('login_attempts');
		return array($user, null);
	}

	//How many more failures than pouch_login_max_attempts one email (from any
	//address) or one address (on any email) may have in the window. Higher than
	//the limit for one email from one address, so a few people sharing a network
	//can still sign in, but low enough to stop guessing spread over many
	//addresses or many emails.
	const WIDE_LIMIT_FACTOR = 4;

	public static function lockedOut($db, $email, $ip, array $config){
		$since = date('Y-m-d H:i:s', time() - 60 * (int)$config['pouch_login_window_minutes']);
		$max = (int)$config['pouch_login_max_attempts'];
		$count = function(array $where) use ($db, $since){
			foreach($where as $column => $value){
				$db->where($column, $value);
			}
			$db->where('attempted_at', $since, '>=');
			return (int)$db->getValue('login_attempts', 'COUNT(*)');
		};
		return $count(array('email' => $email, 'ip_address' => (string)$ip)) >= $max
			|| $count(array('email' => $email)) >= $max * self::WIDE_LIMIT_FACTOR
			|| $count(array('ip_address' => (string)$ip)) >= $max * self::WIDE_LIMIT_FACTOR;
	}

	//Signs this browser in as $admin, once they've entered a code if they use
	//them (PouchAdminCodes)
	public static function signIn(array $admin){
		regenerateSession();
		unset($_SESSION[PouchAdminCodes::PENDING_KEY]);
		$_SESSION['pouch_admin_id'] = (int)$admin['id'];
		$_SESSION['pouch_admin_session_version'] = (int)$admin['session_version'];
	}

	//True when the session belongs to the admin's current password
	public static function sessionIsCurrent(array $admin){
		return (int)($_SESSION['pouch_admin_session_version'] ?? 0) === (int)$admin['session_version'];
	}

	//Validates name and email for an admin. $existing_id excludes that admin
	//from the "email already used" check. Returns array($clean, $errors).
	public static function validateProfile($db, array $input, $existing_id = null){
		$errors = array();
		$clean = array(
			'name' => PouchText::input($input['name'] ?? ''),
			'email' => strtolower(PouchText::input($input['email'] ?? '')),
		);
		if($clean['name'] === '' || PouchText::length($clean['name']) > 120){
			$errors['name'] = 'Enter a name of up to 120 characters.';
		}
		if(filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false || strlen($clean['email']) > 190){
			$errors['email'] = 'Enter a valid email address.';
		}else{
			$db->where('email', $clean['email']);
			if($existing_id !== null){
				$db->where('id', (int)$existing_id, '!=');
			}
			if($db->has('admin_users')){
				$errors['email'] = 'Another admin already uses this email address.';
			}
		}
		return array($clean, $errors);
	}

	//Error message for a new password, or null when it's fine
	public static function passwordError($password){
		if(!is_string($password) || PouchText::length($password) < 12){
			return 'Use a password of at least 12 characters.';
		}
		if(strlen($password) > 72){
			return 'Use a password of 72 characters or fewer.';
		}
		return null;
	}

	//Changes an admin's password and signs out their other sessions. Returns the new session version.
	public static function changePassword($db, array $admin, $password, array $config){
		$version = (int)$admin['session_version'] + 1;
		$db->where('id', $admin['id']);
		$db->update('admin_users', array(
			'password_hash' => password_hash($password, PASSWORD_DEFAULT, $config['password_options']),
			'session_version' => $version,
			'updated_at' => date('Y-m-d H:i:s'),
		));
		return $version;
	}

	//Why first-run setup can't go ahead with $key, or null when it can. On a public
	//server, whoever opened /setup first would own the store, so it takes the
	//JOB_KEY from the server's .env, which only its owner knows.
	public static function setupKeyError($key, array $config){
		if($config['env'] === 'dev'){
			return null;
		}
		$expected = (string)($config['job_key'] ?? '');
		if(strlen($expected) < 16){
			return 'Set JOB_KEY in the server\'s .env file to a long random value first, then enter it here.';
		}
		return is_string($key) && hash_equals($expected, trim($key)) ? null : 'That isn\'t the JOB_KEY in the server\'s .env file.';
	}

	//Validates the first-run setup form. Returns array($clean, $errors).
	public static function validateNewAdmin(array $input){
		$errors = array();
		$clean = array(
			'name' => PouchText::input($input['name'] ?? ''),
			'email' => strtolower(PouchText::input($input['email'] ?? '')),
		);
		$password = is_string($input['password'] ?? null) ? $input['password'] : '';
		if($clean['name'] === '' || PouchText::length($clean['name']) > 120){
			$errors['name'] = 'Enter your name.';
		}
		if(filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false || strlen($clean['email']) > 190){
			$errors['email'] = 'Enter a valid email address.';
		}
		if(($password_error = self::passwordError($password)) !== null){
			$errors['password'] = $password_error;
		}
		$clean['password'] = $password;
		return array($clean, $errors);
	}

	//An admin page on this site to send someone back to, such as
	///admin/orders?status=paid: never another site (//host, a backslash or
	//control characters)
	public static function isAdminPath($path){
		return is_string($path)
			&& preg_match('#^/admin(?:[/?\#]|$)#', $path) === 1
			&& strpos($path, '//') === false
			&& strpos($path, '\\') === false
			&& preg_match('/[\x00-\x1F\x7F]/', $path) !== 1;
	}

	//The admin page being shown, relative to the app's address, to come back to
	//after a form elsewhere. A page shown after a form post (with errors) can't be
	//loaded again, so that gives the dashboard.
	public static function returnPath(){
		if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'){
			return '/admin';
		}
		$path = (string)($_SERVER['REQUEST_URI'] ?? '');
		$base = rtrim((string)parse_url(appUrl('/'), PHP_URL_PATH), '/');
		if($base !== '' && strpos($path, $base.'/') === 0){
			$path = substr($path, strlen($base));
		}
		return self::isAdminPath($path) ? $path : '/admin';
	}
}
?>
