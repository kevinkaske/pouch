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
		'shipping_flat_cents' => '500',
		'free_shipping_over_cents' => '',
		'tax_rate_bps' => '0',
		'payment_provider' => 'manual',
		'payment_instructions' => 'Thanks for your order! We will contact you by email with payment details before we ship.',
		'low_stock_threshold' => '3',
		'low_stock_alerts' => '1',
		'store_accent' => '#3E607B',
		'show_powered_by' => '1',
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

		$shipping = PouchMoney::parse($input['shipping_flat'] ?? '');
		if($shipping === null){
			$errors['shipping_flat'] = 'Enter a flat shipping rate, such as 5.00 (or 0 for free shipping).';
		}
		$clean['shipping_flat_cents'] = (string)(int)$shipping;

		$free_over = PouchText::input($input['free_shipping_over'] ?? '');
		if($free_over === ''){
			$clean['free_shipping_over_cents'] = '';
		}else{
			$free_cents = PouchMoney::parse($free_over);
			if($free_cents === null){
				$errors['free_shipping_over'] = 'Enter an amount, such as 75.00, or leave it blank.';
			}
			$clean['free_shipping_over_cents'] = (string)(int)$free_cents;
		}

		$tax = PouchText::input($input['tax_rate'] ?? '');
		if(preg_match('/^(\d{1,2})(?:\.(\d{1,2}))?$/', $tax, $m) !== 1){
			$errors['tax_rate'] = 'Enter a tax rate between 0 and 99.99, such as 8.25.';
			$clean['tax_rate_bps'] = '0';
		}else{
			$clean['tax_rate_bps'] = (string)((int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0'));
		}

		$clean['payment_provider'] = PouchText::input($input['payment_provider'] ?? 'manual');
		if($clean['payment_provider'] !== 'manual' && !isset($providers[$clean['payment_provider']])){
			$errors['payment_provider'] = 'That payment option isn\'t set up. Choose manual payment, or add its keys first.';
			$clean['payment_provider'] = 'manual';
		}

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

		$clean['store_accent'] = strtoupper(PouchText::input($input['store_accent'] ?? ''));
		if(preg_match('/^#[0-9A-F]{6}$/', $clean['store_accent']) !== 1){
			$errors['store_accent'] = 'Enter a color as a hex code, such as #3E607B.';
		}elseif(PouchColor::contrastRatio($clean['store_accent'], '#FFFFFF') < 4.5){
			$errors['store_accent'] = 'This color is too light for white button text. Choose a darker color (contrast of at least 4.5:1 with white).';
		}

		$clean['show_powered_by'] = !empty($input['show_powered_by']) ? '1' : '0';

		return array($clean, $errors);
	}

	//"8.25" for a form field
	public static function taxRateToString($bps){
		$bps = (int)$bps;
		return intdiv($bps, 100).'.'.str_pad((string)($bps % 100), 2, '0', STR_PAD_LEFT);
	}
}

final class PouchColor{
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
