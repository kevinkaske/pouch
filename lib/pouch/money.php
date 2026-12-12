<?php
//Money in Pouch is always an integer number of minor units (cents). Floats are
//never used for amounts. Pouch currently supports currencies with two decimal places.
final class PouchMoney{
	const CURRENCIES = array(
		'USD' => array('symbol' => '$', 'name' => 'US dollar'),
		'CAD' => array('symbol' => 'CA$', 'name' => 'Canadian dollar'),
		'AUD' => array('symbol' => 'A$', 'name' => 'Australian dollar'),
		'NZD' => array('symbol' => 'NZ$', 'name' => 'New Zealand dollar'),
		'EUR' => array('symbol' => '€', 'name' => 'Euro'),
		'GBP' => array('symbol' => '£', 'name' => 'British pound'),
	);

	public static function isSupportedCurrency($code){
		return is_string($code) && isset(self::CURRENCIES[$code]);
	}

	//1999, 'USD' => "$19.99"
	public static function format($cents, $currency = 'USD'){
		$cents = (int)$cents;
		$symbol = self::isSupportedCurrency($currency) ? self::CURRENCIES[$currency]['symbol'] : $currency.' ';
		$sign = $cents < 0 ? '-' : '';
		$cents = abs($cents);
		return $sign.$symbol.number_format(intdiv($cents, 100)).'.'.str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
	}

	//1999 => "19.99", for form fields
	public static function toDecimalString($cents){
		if($cents === null || $cents === ''){
			return '';
		}
		$cents = (int)$cents;
		return intdiv($cents, 100).'.'.str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
	}

	//"19.99", "19.9", "19", "1,299.00" => cents. Returns null for anything else,
	//including negative amounts and more than two decimal places.
	public static function parse($input){
		$input = str_replace(array(',', ' '), '', trim((string)$input));
		$input = ltrim($input, '$£€');
		if(preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $input, $m) !== 1){
			return null;
		}
		$fraction = isset($m[2]) ? str_pad($m[2], 2, '0') : '00';
		return (int)$m[1] * 100 + (int)$fraction;
	}
}
?>
