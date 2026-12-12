<?php
//Helpers for Pouch's views. Pooch's own helpers (h(), appUrl(), csrfField() and
//so on) are available too.

function money($cents, $currency = null){
	global $application_data;
	if($currency === null){
		$currency = $application_data['settings']['currency'] ?? 'USD';
	}
	return PouchMoney::format($cents, $currency);
}

//The Pouch bag icon, drawn in currentColor
function pouchIcon($class = 'pouch-icon', $label = null){
	$a11y = $label === null ? 'aria-hidden="true" focusable="false"' : 'role="img" aria-label="'.h($label).'"';
	return '<svg class="'.h($class).'" viewBox="-2 -2 56 73" '.$a11y.' fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round">'
		.'<path d="M5 23 H47 L52 59 Q52 67 44 67 H8 Q0 67 0 59 Z"/>'
		.'<path d="M15 23 V14 A11 11 0 0 1 37 14 V23"/>'
		.'<path d="M20 39 Q26 46 32 39"/>'
		.'<circle cx="16" cy="34" r="1.5" fill="currentColor" stroke="none"/>'
		.'<circle cx="36" cy="34" r="1.5" fill="currentColor" stroke="none"/>'
		.'</svg>';
}

//The horizontal logo: bag icon in Harbor Blue and the "pouch." wordmark in charcoal
function pouchLogo(){
	return '<span class="pouch-logo">'.pouchIcon('pouch-logo-icon').'<span class="pouch-wordmark">pouch<span class="pouch-wordmark-dot">.</span></span></span>';
}

//Pooch (after 1.6.0) has these three form helpers with the same output; these
//stand in until it's installed, then can be deleted
if(!function_exists('fieldError')){
	//Error message for a form field, if there is one
	function fieldError(array $errors, $name){
		if(!isset($errors[$name])){
			return '';
		}
		return '<p class="field-error" id="'.h($name).'-error">'.h($errors[$name]).'</p>';
	}
}

if(!function_exists('fieldErrorAttrs')){
	//aria attributes that tie a field to its error message
	function fieldErrorAttrs(array $errors, $name){
		return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="'.h($name).'-error"' : '';
	}
}

if(!function_exists('errorSummary')){
	//Summary at the top of a form with errors
	function errorSummary(array $errors){
		if(count($errors) === 0){
			return '';
		}
		$html = '<div class="error-summary" role="alert" tabindex="-1"><p><strong>Please fix '.(count($errors) === 1 ? 'this problem' : 'these '.count($errors).' problems').':</strong></p><ul>';
		foreach($errors as $name => $message){
			$html .= '<li><a href="#field-'.h($name).'">'.h($message).'</a></li>';
		}
		return $html.'</ul></div>';
	}
}

function orderStatusBadge($status){
	return '<span class="badge badge-'.h($status).'">'.h(PouchOrders::label($status)).'</span>';
}

//"Refunded" or "Partly refunded" after the status, or nothing
function refundBadge(array $order){
	$label = PouchRefunds::label($order);
	return $label === null ? '' : ' <span class="badge badge-refunded">'.h($label).'</span>';
}

function productStatusBadge($status){
	return '<span class="badge badge-product-'.h($status).'">'.h(PouchCatalog::PRODUCT_STATUSES[$status] ?? $status).'</span>';
}

//aria-current for navigation links
function currentAttr($is_current){
	return $is_current ? ' aria-current="page"' : '';
}

//A variant's own image (its image_path, when loaded) wins over the product's.
//$size ('small' or 'large') picks a resized copy when there is one.
function productImageUrl($product, $variant = null, $size = null){
	if(!empty($variant['image_path'])){
		return imageUrl($variant['image_path'], $size);
	}
	return empty($product['image_path']) ? null : imageUrl($product['image_path'], $size);
}

//An uploaded image's URL: its resized copy at $size ('small' or 'large') when
//there is one, otherwise the original
function imageUrl($relative_path, $size = null){
	if($size !== null && isset(PouchImages::SIZES[$size])){
		$sized = PouchImages::sizedPath($relative_path, PouchImages::SIZES[$size]);
		if(is_file(ROOT.'/public/'.$sized)){
			return appUrl('/'.$sized);
		}
	}
	return appUrl('/'.$relative_path);
}

//A srcset listing an image's resized copies (and the original when it's no
//wider than the largest copy would be), or '' when it has none
function imageSrcset($relative_path){
	$entries = array();
	foreach(PouchImages::SIZES as $width){
		$sized = PouchImages::sizedPath($relative_path, $width);
		if(is_file(ROOT.'/public/'.$sized)){
			$entries[] = appUrl('/'.$sized).' '.$width.'w';
		}
	}
	if(count($entries) === 0){
		return '';
	}
	if(count($entries) < count(PouchImages::SIZES)){
		$info = @getimagesize(ROOT.'/public/'.$relative_path);
		if($info !== false){
			$entries[] = appUrl('/'.$relative_path).' '.(int)$info[0].'w';
		}
	}
	return implode(', ', $entries);
}

//srcset and sizes attributes for an <img>, or '' when there are no copies
function imageSizesAttrs($relative_path, $sizes){
	$srcset = imageSrcset($relative_path);
	return $srcset === '' ? '' : ' srcset="'.h($srcset).'" sizes="'.h($sizes).'"';
}

//Plain text with line breaks kept, escaped
function paragraphs($text){
	$text = trim((string)$text);
	if($text === ''){
		return '';
	}
	$html = '';
	foreach(preg_split("/\R{2,}/", $text) as $para){
		$html .= '<p>'.nl2br(h($para)).'</p>';
	}
	return $html;
}

function formatDate($datetime, $with_time = true){
	$time = strtotime((string)$datetime);
	return $time ? date($with_time ? 'M j, Y g:i a' : 'M j, Y', $time) : '';
}
?>
<?php
//A plain shopping bag for storefronts (no Pouch face), drawn in currentColor
function bagIcon($class = 'bag-icon'){
	return '<svg class="'.h($class).'" viewBox="-2 -2 56 73" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round">'
		.'<path d="M5 23 H47 L52 59 Q52 67 44 67 H8 Q0 67 0 59 Z"/>'
		.'<path d="M15 23 V14 A11 11 0 0 1 37 14 V23"/>'
		.'</svg>';
}

//The storefront's active theme (PouchThemes::active), worked out once per request
function storeTheme(){
	global $application_data, $config;
	static $theme = null;
	if($theme === null){
		$theme = PouchThemes::active($application_data['settings'], $config['pouch_themes_dir']);
	}
	return $theme;
}

//Storefront views go through these instead of renderView() and includePartial(),
//so a developer theme's views/ folder can replace any of them.
function storeView(){
	global $controller, $action, $config, $application_data, $view_data, $query_string;
	include PouchThemes::viewFile($controller.'/'.$action, storeTheme(), ROOT);
}

function storePartial($partial_path){
	global $controller, $action, $config, $application_data, $view_data, $query_string;
	include PouchThemes::viewFile($partial_path, storeTheme(), ROOT);
}
?>
