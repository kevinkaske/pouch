<?php
final class PouchText{
	//"Canvas Tote — Large!" => "canvas-tote-large"
	public static function slug($text){
		$text = (string)$text;
		if(function_exists('transliterator_transliterate')){
			$converted = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
			if(is_string($converted)){
				$text = $converted;
			}
		}elseif(function_exists('iconv')){
			$converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
			if(is_string($converted)){
				$text = $converted;
			}
		}
		$text = strtolower($text);
		$text = preg_replace('/[^a-z0-9]+/', '-', $text);
		//Cut to length, then trim again so a cut at a dash doesn't leave one at the end
		return trim(substr(trim($text, '-'), 0, 120), '-');
	}

	public static function isSlug($value){
		return is_string($value) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value) === 1;
	}

	//Trimmed string from user input; arrays and other non-strings become ''
	public static function input($value){
		return is_string($value) ? trim($value) : '';
	}

	//Plain-text summary of up to $max characters, cut at a word, for meta descriptions
	public static function excerpt($text, $max = 160){
		$text = trim(preg_replace('/\s+/u', ' ', (string)$text));
		if(self::length($text) <= $max){
			return $text;
		}
		$cut = function_exists('mb_substr') ? mb_substr($text, 0, $max - 1, 'UTF-8') : substr($text, 0, $max - 1);
		$space = strrpos($cut, ' ');
		if($space !== false && $space > $max / 2){
			$cut = substr($cut, 0, $space);
		}
		return rtrim($cut, " ,.;:-").'…';
	}

	public static function length($value){
		return function_exists('mb_strlen') ? mb_strlen((string)$value, 'UTF-8') : strlen((string)$value);
	}
}
?>
