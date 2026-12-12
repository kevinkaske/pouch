<?php
//Admin sign-in with a per email + IP address limit on failed attempts.
final class PouchAuth{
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
		$db->where('id', $user['id']);
		$db->update('admin_users', array('last_login_at' => date('Y-m-d H:i:s')));

		return array($user, null);
	}

	private static function lockedOut($db, $email, $ip, array $config){
		$since = date('Y-m-d H:i:s', time() - 60 * (int)$config['pouch_login_window_minutes']);
		$db->where('email', $email);
		$db->where('ip_address', (string)$ip);
		$db->where('attempted_at', $since, '>=');
		return (int)$db->getValue('login_attempts', 'COUNT(*)') >= (int)$config['pouch_login_max_attempts'];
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
		if(PouchText::length($password) < 12){
			$errors['password'] = 'Use a password of at least 12 characters.';
		}elseif(strlen($password) > 72){
			$errors['password'] = 'Use a password of 72 characters or fewer.';
		}
		$clean['password'] = $password;
		return array($clean, $errors);
	}
}
?>
