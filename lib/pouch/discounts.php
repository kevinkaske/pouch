<?php
//Discount codes: a percentage or fixed amount off the subtotal, or free
//shipping, with optional limits. The code a shopper enters is kept in their
//session and checked again when the order is placed.
final class PouchDiscounts{
	const KINDS = array('percent' => 'Percentage off', 'fixed' => 'Amount off', 'free_shipping' => 'Free shipping');
	const SESSION_KEY = 'pouch_discount_code';

	public static function normalize($code){
		return strtoupper(PouchText::input(is_string($code) ? $code : ''));
	}

	public static function find($db, $code){
		$code = self::normalize($code);
		if($code === ''){
			return null;
		}
		$db->where('code', $code);
		return $db->getOne('discounts') ?: null;
	}

	//Checks a code against a subtotal (and, at checkout, the shopper's email).
	//Returns array($discount, null) when it applies, or array(null, $reason).
	public static function check($db, $code, $subtotal_cents, $currency, $email = null, $now = null){
		$discount = self::find($db, $code);
		$now = $now ?? date('Y-m-d H:i:s');
		if(!$discount || !$discount['active']){
			return array(null, 'That discount code isn\'t valid.');
		}
		if($discount['starts_at'] !== null && $now < $discount['starts_at']){
			return array(null, 'That discount code isn\'t active yet.');
		}
		if($discount['ends_at'] !== null && $now > $discount['ends_at']){
			return array(null, 'That discount code has expired.');
		}
		if($discount['usage_limit'] !== null && (int)$discount['used_count'] >= (int)$discount['usage_limit']){
			return array(null, 'That discount code has been used up.');
		}
		if($discount['min_subtotal_cents'] !== null && (int)$subtotal_cents < (int)$discount['min_subtotal_cents']){
			return array(null, 'Spend '.PouchMoney::format($discount['min_subtotal_cents'], $currency).' or more to use '.$discount['code'].'.');
		}
		if($email !== null && $discount['once_per_customer'] && self::usedBy($db, $discount['code'], $email)){
			return array(null, 'You\'ve already used '.$discount['code'].'. It can be used once per customer.');
		}
		return array($discount, null);
	}

	private static function usedBy($db, $code, $email){
		$db->where('discount_code', $code);
		$db->where('email', strtolower(trim($email)));
		$db->where('status', 'cancelled', '!=');
		return $db->has('orders');
	}

	//Counts a use when an order is placed, unless the limit was reached by
	//someone else in the meantime. Call inside the order's transaction.
	public static function redeem($db, array $discount){
		$db->rawQuery('UPDATE discounts SET used_count = used_count + 1, updated_at = ? WHERE id = ? AND active = 1 AND (usage_limit IS NULL OR used_count < usage_limit)',
			array(date('Y-m-d H:i:s'), (int)$discount['id']));
		return $db->count === 1;
	}

	//A cancelled order gives its use back
	public static function release($db, $code){
		$db->rawQuery('UPDATE discounts SET used_count = used_count - 1 WHERE code = ? AND used_count > 0', array($code));
	}

	//Active, Scheduled, Expired, Used up or Off
	public static function status(array $discount, $now = null){
		$now = $now ?? date('Y-m-d H:i:s');
		if(!$discount['active']){
			return 'Off';
		}
		if($discount['ends_at'] !== null && $now > $discount['ends_at']){
			return 'Expired';
		}
		if($discount['usage_limit'] !== null && (int)$discount['used_count'] >= (int)$discount['usage_limit']){
			return 'Used up';
		}
		if($discount['starts_at'] !== null && $now < $discount['starts_at']){
			return 'Scheduled';
		}
		return 'Active';
	}

	//"15% off", "$5.00 off", "Free shipping"
	public static function describe(array $discount, $currency){
		if($discount['kind'] === 'percent'){
			return rtrim(rtrim(PouchSettings::taxRateToString($discount['value']), '0'), '.').'% off';
		}
		if($discount['kind'] === 'fixed'){
			return PouchMoney::format($discount['value'], $currency).' off';
		}
		return 'Free shipping';
	}

	//Validates the admin form. Returns array($clean, $errors).
	public static function validate($db, array $input, $existing_id = null){
		$clean = array();
		$errors = array();

		$clean['code'] = self::normalize($input['code'] ?? '');
		if(preg_match('/^[A-Z0-9_-]{3,40}$/', $clean['code']) !== 1){
			$errors['code'] = 'Use 3 to 40 letters, numbers, dashes or underscores, such as SPRING15.';
		}else{
			$db->where('code', $clean['code']);
			if($existing_id !== null){
				$db->where('id', (int)$existing_id, '!=');
			}
			if($db->has('discounts')){
				$errors['code'] = 'Another discount already uses this code.';
			}
		}

		$clean['kind'] = PouchText::input($input['kind'] ?? '');
		$clean['value'] = 0;
		if(!isset(self::KINDS[$clean['kind']])){
			$errors['kind'] = 'Choose what the discount gives.';
		}elseif($clean['kind'] === 'percent'){
			$percent = PouchText::input($input['percent'] ?? '');
			if(preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $percent, $m) !== 1 || ((int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0')) < 1 || ((int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0')) > 10000){
				$errors['percent'] = 'Enter a percentage between 0.01 and 100, such as 15.';
			}else{
				$clean['value'] = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
			}
		}elseif($clean['kind'] === 'fixed'){
			$amount = PouchMoney::parse($input['amount'] ?? '');
			if($amount === null || $amount <= 0){
				$errors['amount'] = 'Enter an amount, such as 5.00.';
			}else{
				$clean['value'] = $amount;
			}
		}

		$min = PouchText::input($input['min_subtotal'] ?? '');
		$clean['min_subtotal_cents'] = null;
		if($min !== ''){
			$min_cents = PouchMoney::parse($min);
			if($min_cents === null){
				$errors['min_subtotal'] = 'Enter an amount, such as 50.00, or leave it blank.';
			}else{
				$clean['min_subtotal_cents'] = $min_cents;
			}
		}

		//Dates are whole days in the store's time zone
		foreach(array('starts' => ' 00:00:00', 'ends' => ' 23:59:59') as $field => $time){
			$value = PouchText::input($input[$field.'_on'] ?? '');
			$clean[$field.'_at'] = null;
			if($value === ''){
				continue;
			}
			$date = DateTime::createFromFormat('!Y-m-d', $value);
			if(!$date || $date->format('Y-m-d') !== $value){
				$errors[$field.'_on'] = 'Enter a date, such as '.date('Y-m-d').', or leave it blank.';
			}else{
				$clean[$field.'_at'] = $value.$time;
			}
		}
		if(!isset($errors['ends_on']) && $clean['ends_at'] !== null && $clean['starts_at'] !== null && $clean['ends_at'] < $clean['starts_at']){
			$errors['ends_on'] = 'The end date must be on or after the start date.';
		}

		$limit = PouchText::input($input['usage_limit'] ?? '');
		$clean['usage_limit'] = null;
		if($limit !== ''){
			if(preg_match('/^[1-9]\d{0,6}$/', $limit) !== 1){
				$errors['usage_limit'] = 'Enter a whole number of 1 or more, or leave it blank for no limit.';
			}else{
				$clean['usage_limit'] = (int)$limit;
			}
		}

		$clean['once_per_customer'] = !empty($input['once_per_customer']) ? 1 : 0;
		$clean['active'] = !empty($input['active']) ? 1 : 0;
		return array($clean, $errors);
	}
}
?>
