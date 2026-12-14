<?php
//Store settings are kept in the settings table as name/value pairs. Defaults
//apply until a merchant saves their own.
final class PouchSettings{
	const DEFAULTS = array(
		'store_name' => 'My Pouch Store',
		'store_tagline' => '',
		'store_description' => '',
		'contact_email' => '',
		'currency' => 'USD',
		//For entering and showing weights (PouchWeight::UNITS); stored in grams
		'weight_unit' => 'lb',
		'tax_shipping' => '0',
		'prices_include_tax' => '0',
		//Online payment providers that are on, comma separated (PouchPayments::enabled);
		//none means manual payment
		'payment_providers' => '',
		'payment_instructions' => 'Thanks for your order! We will contact you by email with payment details before we ship.',
		'low_stock_threshold' => '3',
		'low_stock_alerts' => '1',
		//Email shoppers who gave an email at checkout but didn't finish, once, after this many hours
		'cart_reminders' => '0',
		'cart_reminder_hours' => '4',
		//Times each file can be downloaded per order (0: no limit), and days after
		//payment that download links work (0: no limit)
		'download_limit' => '5',
		'download_days' => '30',
		//Days after an order ships (or is paid) that customers can ask for a return; 0 turns it off
		'return_window_days' => '30',
		'return_instructions' => 'Reply to your approval email and we\'ll tell you where to send the items. Please pack them carefully and include your order number.',
		//Product reviews, and the follow-up email asking for them (send_review_requests job)
		'reviews_enabled' => '1',
		'review_requests' => '0',
		'review_request_days' => '7',
		//Logo and tab icon (Settings page, PouchStoreImages)
		'store_logo' => '',
		'store_icon' => '',
		//Shown instead of the logo where the store is dark
		'store_logo_dark' => '',
		//The accent of the theme in use, kept here for emails
		'store_accent' => '#3E607B',
		//Each theme's colors, as chosen on the Theme page: JSON, theme id => name => #RRGGBB
		'theme_colors' => '',
		'theme_colors_dark' => '',
		//light, dark or auto (the visitor's device), and a switch for shoppers
		'store_color_mode' => 'light',
		'store_color_switch' => '0',
		'show_powered_by' => '1',
		//Theme (admin Theme page, PouchThemes)
		'store_theme' => 'classic',
		'hero_heading' => '',
		'hero_text' => '',
		'hero_button' => '',
		'hero_image' => '',
		'footer_text' => '',
	);

	private static $cache = null;

	public static function all($db){
		if(self::$cache !== null){
			return self::$cache;
		}
		$values = self::DEFAULTS;
		foreach($db->get('settings') as $row){
			if(array_key_exists($row['name'], $values)){
				$values[$row['name']] = (string)$row['value'];
			}
		}
		self::$cache = $values;
		return $values;
	}

	public static function save($db, array $values){
		foreach($values as $name => $value){
			if(!array_key_exists($name, self::DEFAULTS)){
				continue;
			}
			$db->rawQuery(
				'INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
				array($name, (string)$value)
			);
		}
		self::$cache = null;
	}

	public static function forget(){
		self::$cache = null;
	}

	//Validates the admin settings form. Returns array($clean_values, $errors).
	//$providers: the online payment providers that are set up, as id => name
	public static function validate(array $input, array $providers = array()){
		$errors = array();
		$clean = array();

		$clean['store_name'] = PouchText::input($input['store_name'] ?? '');
		if($clean['store_name'] === '' || PouchText::length($clean['store_name']) > 80){
			$errors['store_name'] = 'Enter a store name of up to 80 characters.';
		}

		$clean['store_tagline'] = PouchText::input($input['store_tagline'] ?? '');
		if(PouchText::length($clean['store_tagline']) > 140){
			$errors['store_tagline'] = 'Keep the tagline to 140 characters or fewer.';
		}

		$clean['store_description'] = PouchText::input($input['store_description'] ?? '');
		if(PouchText::length($clean['store_description']) > 300){
			$errors['store_description'] = 'Keep the description to 300 characters or fewer. Search engines show about 160.';
		}

		$clean['contact_email'] = PouchText::input($input['contact_email'] ?? '');
		if($clean['contact_email'] !== '' && filter_var($clean['contact_email'], FILTER_VALIDATE_EMAIL) === false){
			$errors['contact_email'] = 'Enter a valid email address, or leave it blank.';
		}

		$clean['currency'] = PouchText::input($input['currency'] ?? '');
		if(!PouchMoney::isSupportedCurrency($clean['currency'])){
			$errors['currency'] = 'Choose a supported currency.';
		}

		$clean['weight_unit'] = PouchText::input($input['weight_unit'] ?? 'lb');
		if(!isset(PouchWeight::UNITS[$clean['weight_unit']])){
			$errors['weight_unit'] = 'Choose a weight unit.';
			$clean['weight_unit'] = 'lb';
		}

		$chosen = isset($input['payment_providers']) && is_array($input['payment_providers']) ? array_values(array_filter($input['payment_providers'], 'is_string')) : array();
		$on = array();
		foreach(array_unique($chosen) as $id){
			if(isset($providers[$id])){
				$on[] = $id;
			}else{
				$errors['payment_providers'] = 'That payment option isn\'t set up. Add its keys on the server first.';
			}
		}
		$clean['payment_providers'] = implode(',', $on);

		$clean['payment_instructions'] = PouchText::input($input['payment_instructions'] ?? '');
		if($clean['payment_instructions'] === '' || PouchText::length($clean['payment_instructions']) > 1000){
			$errors['payment_instructions'] = 'Tell customers how they will pay, in up to 1,000 characters.';
		}

		$clean['low_stock_threshold'] = PouchText::input($input['low_stock_threshold'] ?? '3');
		if(preg_match('/^\d{1,4}$/', $clean['low_stock_threshold']) !== 1){
			$errors['low_stock_threshold'] = 'Enter a whole number from 0 to 9999.';
			$clean['low_stock_threshold'] = '3';
		}else{
			$clean['low_stock_threshold'] = (string)(int)$clean['low_stock_threshold'];
		}
		$clean['low_stock_alerts'] = !empty($input['low_stock_alerts']) ? '1' : '0';

		$clean['cart_reminders'] = !empty($input['cart_reminders']) ? '1' : '0';
		$clean['cart_reminder_hours'] = PouchText::input($input['cart_reminder_hours'] ?? '4');
		if(preg_match('/^\d{1,2}$/', $clean['cart_reminder_hours']) !== 1 || (int)$clean['cart_reminder_hours'] < 1 || (int)$clean['cart_reminder_hours'] > 48){
			$errors['cart_reminder_hours'] = 'Enter a number of hours from 1 to 48.';
			$clean['cart_reminder_hours'] = '4';
		}else{
			$clean['cart_reminder_hours'] = (string)(int)$clean['cart_reminder_hours'];
		}

		foreach(array('download_limit' => array('5', 100, 'Enter a number of downloads from 0 to 100.'), 'download_days' => array('30', 3650, 'Enter a number of days from 0 to 3650.')) as $name => list($default, $max, $message)){
			$clean[$name] = PouchText::input($input[$name] ?? $default);
			if(preg_match('/^\d{1,4}$/', $clean[$name]) !== 1 || (int)$clean[$name] > $max){
				$errors[$name] = $message;
				$clean[$name] = $default;
			}else{
				$clean[$name] = (string)(int)$clean[$name];
			}
		}

		$clean['return_window_days'] = PouchText::input($input['return_window_days'] ?? '30');
		if(preg_match('/^\d{1,3}$/', $clean['return_window_days']) !== 1 || (int)$clean['return_window_days'] > 365){
			$errors['return_window_days'] = 'Enter a number of days from 0 to 365.';
			$clean['return_window_days'] = '30';
		}else{
			$clean['return_window_days'] = (string)(int)$clean['return_window_days'];
		}
		$clean['reviews_enabled'] = !empty($input['reviews_enabled']) ? '1' : '0';
		$clean['review_requests'] = !empty($input['review_requests']) ? '1' : '0';
		$clean['review_request_days'] = PouchText::input($input['review_request_days'] ?? '7');
		if(preg_match('/^\d{1,2}$/', $clean['review_request_days']) !== 1 || (int)$clean['review_request_days'] < 1 || (int)$clean['review_request_days'] > 60){
			$errors['review_request_days'] = 'Enter a number of days from 1 to 60.';
			$clean['review_request_days'] = '7';
		}else{
			$clean['review_request_days'] = (string)(int)$clean['review_request_days'];
		}

		//Left empty, the default instructions are used
		$clean['return_instructions'] = PouchText::input($input['return_instructions'] ?? '');
		if($clean['return_instructions'] === ''){
			$clean['return_instructions'] = self::DEFAULTS['return_instructions'];
		}elseif(PouchText::length($clean['return_instructions']) > 1000){
			$errors['return_instructions'] = 'Keep the return instructions to 1,000 characters or fewer.';
		}

		return array($clean, $errors);
	}

	//"8.25" for a form field
	public static function taxRateToString($bps){
		$bps = (int)$bps;
		return intdiv($bps, 100).'.'.str_pad((string)($bps % 100), 2, '0', STR_PAD_LEFT);
	}
}

final class PouchColor{
	//"#3e607b" or "3E607B" as "#3E607B", or null when it isn't a 6-digit hex color
	public static function normalize($value){
		$value = strtoupper(trim((string)$value));
		if($value !== '' && $value[0] !== '#'){
			$value = '#'.$value;
		}
		return preg_match('/^#[0-9A-F]{6}$/', $value) === 1 ? $value : null;
	}

	//$a blended toward $b: $amount 0 is $a, 1 is $b
	public static function mix($a, $b, $amount){
		$out = '#';
		foreach(array(1, 3, 5) as $offset){
			$x = hexdec(substr($a, $offset, 2));
			$y = hexdec(substr($b, $offset, 2));
			$out .= sprintf('%02X', (int)round($x + ($y - $x) * $amount));
		}
		return $out;
	}

	//$color blended toward $toward just enough to have $ratio contrast with
	//$against, starting from $start. $toward itself when nothing less will do.
	public static function readableMix($color, $toward, $against, $ratio, $start = 0.0){
		for($amount = $start; $amount < 1; $amount += 0.05){
			$mixed = self::mix($color, $toward, $amount);
			if(self::contrastRatio($mixed, $against) >= $ratio){
				return $mixed;
			}
		}
		return $toward;
	}

	//White or near-black: whichever reads better on $background
	public static function textOn($background){
		return self::contrastRatio($background, '#FFFFFF') >= self::contrastRatio($background, '#111111') ? '#FFFFFF' : '#111111';
	}

	//WCAG 2 contrast ratio between two #RRGGBB colors
	public static function contrastRatio($a, $b){
		$la = self::luminance($a);
		$lb = self::luminance($b);
		return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
	}

	private static function luminance($hex){
		$hex = ltrim($hex, '#');
		$channels = array();
		foreach(array(0, 2, 4) as $offset){
			$c = hexdec(substr($hex, $offset, 2)) / 255;
			$channels[] = $c <= 0.04045 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
		}
		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}
}
?>
