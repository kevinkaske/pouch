<?php
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

//A second step for admin sign-in: a 6-digit code from an authenticator app
//(RFC 6238: SHA-1, 30 seconds), or a single-use recovery code. Each admin turns
//it on for themselves; an owner can turn it off for someone who lost their app.
final class PouchAdminCodes{
	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	const RECOVERY_CODES = 10;
	//How long after the password a code can be entered
	const MINUTES = 10;
	//The admin whose password was right, waiting for a code
	const PENDING_KEY = 'pouch_admin_code_pending';

	public static function isOn(array $admin){
		return !empty($admin['totp_secret']);
	}

	public static function newSecret(){
		return self::encode(random_bytes(20));
	}

	//The code for a 30-second step
	public static function code($secret, $step){
		$hash = hash_hmac('sha1', pack('J', (int)$step), self::decode($secret), true);
		$offset = ord($hash[19]) & 0x0f;
		$number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
		return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
	}

	//The step a code is for, or null when it's wrong. One step either side is
	//accepted, for clocks that are a little off and people who type slowly.
	public static function step($secret, $code, $now = null){
		$code = preg_replace('/\s+/', '', (string)$code);
		if(preg_match('/^\d{6}$/', $code) !== 1){
			return null;
		}
		$current = intdiv($now ?? time(), 30);
		$found = null;
		foreach(array(-1, 0, 1) as $off){
			if(hash_equals(self::code($secret, $current + $off), $code)){
				$found = $current + $off;
			}
		}
		return $found;
	}

	//What the QR code holds, for the authenticator app
	public static function uri($secret, $email, $store_name){
		//A colon separates the two, so neither can have one
		$issuer = trim(str_replace(':', ' ', (string)$store_name)) ?: 'Pouch';
		return 'otpauth://totp/'.rawurlencode($issuer.':'.$email).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
	}

	//A QR code as a data: address for an <img>. Drawn here, as the secret mustn't
	//go to another site to be drawn.
	public static function qrCode($text){
		return (new QRCode(new QROptions(array(
			'outputType' => QROutputInterface::MARKUP_SVG,
			'outputBase64' => true,
			'eccLevel' => EccLevel::M,
			'addQuietzone' => true,
			'drawLightModules' => false,
			'connectPaths' => true,
			'svgUseFillAttributes' => true,
		))))->render($text);
	}

	//Turns codes on once $code shows the app is set up. Returns the recovery
	//codes, to show once, or null when the code is wrong.
	public static function turnOn($db, array $admin, $secret, $code, $now = null){
		$step = self::step($secret, $code, $now);
		if($step === null){
			return null;
		}
		$db->startTransaction();
		try{
			$db->where('id', (int)$admin['id']);
			//Other browsers signed in without a code have to sign in again
			$db->update('admin_users', array('totp_secret' => $secret, 'totp_last_step' => $step, 'session_version' => (int)$admin['session_version'] + 1, 'updated_at' => date('Y-m-d H:i:s')));
			$codes = self::replaceRecoveryCodes($db, $admin['id']);
			$db->commit();
			return $codes;
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	public static function turnOff($db, array $admin){
		$db->startTransaction();
		try{
			$db->where('id', (int)$admin['id']);
			$db->update('admin_users', array('totp_secret' => null, 'totp_last_step' => null, 'updated_at' => date('Y-m-d H:i:s')));
			$db->where('admin_user_id', (int)$admin['id']);
			$db->delete('admin_recovery_codes');
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	//New recovery codes such as "k3m9x-7qz2p"; the old ones stop working
	public static function replaceRecoveryCodes($db, $admin_id){
		$db->where('admin_user_id', (int)$admin_id);
		$db->delete('admin_recovery_codes');
		$codes = array();
		for($i = 0; $i < self::RECOVERY_CODES; $i++){
			$code = strtolower(substr(self::encode(random_bytes(7)), 0, 10));
			$db->insert('admin_recovery_codes', array('admin_user_id' => (int)$admin_id, 'code_hash' => self::hash($code), 'created_at' => date('Y-m-d H:i:s')));
			$codes[] = substr($code, 0, 5).'-'.substr($code, 5);
		}
		return $codes;
	}

	public static function recoveryCodesLeft($db, $admin_id){
		$db->where('admin_user_id', (int)$admin_id);
		$db->where('used_at', null, 'IS');
		return (int)$db->getValue('admin_recovery_codes', 'COUNT(*)');
	}

	//Long and random, so a plain hash is enough
	private static function hash($code){
		return hash('sha256', strtolower(preg_replace('/[\s\-]+/', '', (string)$code)));
	}

	//Remembers in the session that $admin's password was right
	public static function ask(array $admin){
		regenerateSession();
		$_SESSION[self::PENDING_KEY] = array('id' => (int)$admin['id'], 'version' => (int)$admin['session_version'], 'at' => time());
	}

	//The admin who still has to enter a code, or null
	public static function pending($db, $now = null){
		$pending = $_SESSION[self::PENDING_KEY] ?? null;
		if(!is_array($pending)){
			return null;
		}
		$db->where('id', (int)$pending['id']);
		$admin = $db->getOne('admin_users');
		if(!$admin || ($now ?? time()) - (int)$pending['at'] > self::MINUTES * 60 || (int)$admin['session_version'] !== (int)$pending['version'] || !self::isOn($admin)){
			unset($_SESSION[self::PENDING_KEY]);
			return null;
		}
		return $admin;
	}

	//Checks a code from the app, or a recovery code, for an admin whose password
	//was right. Wrong codes are limited like wrong passwords, but counted apart:
	//knowing the password mustn't clear them. Returns an error, or null when it's
	//right (and can't be used again).
	public static function check($db, array $admin, $code, $ip, array $config, $now = null){
		$attempts = 'code:'.(int)$admin['id'];
		if(PouchAuth::lockedOut($db, $attempts, $ip, $config)){
			return 'Too many wrong codes. Please wait '.$config['pouch_login_window_minutes'].' minutes and try again.';
		}
		$code = is_string($code) ? trim($code) : '';
		$step = self::step($admin['totp_secret'], $code, $now);
		if($step !== null){
			$db->rawQuery('UPDATE admin_users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)', array($step, (int)$admin['id'], $step));
		}else{
			$db->where('admin_user_id', (int)$admin['id']);
			$db->where('code_hash', self::hash($code));
			$db->where('used_at', null, 'IS');
			$db->update('admin_recovery_codes', array('used_at' => date('Y-m-d H:i:s')));
		}
		if($db->count !== 1){
			$db->insert('login_attempts', array('email' => $attempts, 'ip_address' => (string)$ip, 'attempted_at' => date('Y-m-d H:i:s')));
			return $step !== null ? 'That code was already used. Wait for the next one.' : 'That code isn\'t right. Check your app for the current one.';
		}
		$db->where('email', $attempts);
		$db->delete('login_attempts');
		return null;
	}

	//RFC 4648 base32, without padding
	private static function encode($bytes){
		$bits = '';
		foreach(str_split($bytes) as $byte){
			$bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
		}
		$text = '';
		foreach(str_split($bits, 5) as $chunk){
			$text .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
		}
		return $text;
	}

	private static function decode($text){
		$bits = '';
		foreach(str_split($text) as $letter){
			$bits .= str_pad(decbin((int)strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
		}
		$bytes = '';
		foreach(str_split($bits, 8) as $chunk){
			$bytes .= strlen($chunk) === 8 ? chr(bindec($chunk)) : '';
		}
		return $bytes;
	}
}
?>
