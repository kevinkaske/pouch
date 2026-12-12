<?php
//Weights are stored as whole grams. The store's weight unit (a setting) is
//how merchants enter them and how they're shown.
final class PouchWeight{
	const UNITS = array(
		'lb' => array('name' => 'Pounds (lb)', 'grams' => 453.59237, 'decimals' => 2),
		'oz' => array('name' => 'Ounces (oz)', 'grams' => 28.349523125, 'decimals' => 1),
		'kg' => array('name' => 'Kilograms (kg)', 'grams' => 1000, 'decimals' => 3),
		'g' => array('name' => 'Grams (g)', 'grams' => 1, 'decimals' => 0),
	);
	//1,000 kg: more than any parcel
	const MAX_GRAMS = 1000000;

	public static function unit($unit){
		return isset(self::UNITS[$unit]) ? $unit : 'lb';
	}

	//Grams from what a merchant typed in $unit: null for blank, false when it
	//isn't a weight
	public static function parse($text, $unit){
		$text = str_replace(',', '', trim((string)$text));
		if($text === ''){
			return null;
		}
		$unit = self::unit($unit);
		$text = preg_replace('/\s*'.preg_quote($unit, '/').'$/i', '', $text);
		if(preg_match('/^\d{1,7}(\.\d{1,3})?$/', $text) !== 1){
			return false;
		}
		$grams = (int)round((float)$text * self::UNITS[$unit]['grams']);
		return $grams > self::MAX_GRAMS ? false : $grams;
	}

	//"1.25" for a form field, or '' for no weight
	public static function toInput($grams, $unit){
		if($grams === null || $grams === ''){
			return '';
		}
		$unit = self::unit($unit);
		$value = number_format((int)$grams / self::UNITS[$unit]['grams'], self::UNITS[$unit]['decimals'], '.', '');
		return strpos($value, '.') !== false ? rtrim(rtrim($value, '0'), '.') : $value;
	}

	//"1.25 lb"
	public static function format($grams, $unit){
		$unit = self::unit($unit);
		$value = self::toInput((int)$grams, $unit);
		$whole = explode('.', $value);
		return number_format((int)$whole[0]).(isset($whole[1]) ? '.'.$whole[1] : '').' '.$unit;
	}

	//Error text for a weight field
	public static function error($what, $unit){
		return 'Enter '.$what.' in '.strtolower(preg_replace('/ \(.*$/', '', self::UNITS[self::unit($unit)]['name'])).', such as '.array('lb' => '1.5', 'oz' => '12', 'kg' => '0.75', 'g' => '750')[self::unit($unit)].', or leave it blank.';
	}
}
?>
