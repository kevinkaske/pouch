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

//An order's address as HTML lines, leaving out what an order of downloads didn't ask for
function orderAddress(array $o){
	$lines = array(h($o['customer_name']));
	foreach(array('address_line1', 'address_line2') as $field){
		if(($o[$field] ?? '') !== ''){
			$lines[] = h($o[$field]);
		}
	}
	$place = trim(h($o['city']).($o['region'] ? ($o['city'] !== '' ? ', ' : '').h($o['region']) : '').' '.h($o['postal_code']));
	if($place !== ''){
		$lines[] = $place;
	}
	$lines[] = h(PouchCountries::LIST[$o['country']] ?? $o['country']);
	return implode('<br>', $lines);
}

function returnStatusBadge($status){
	$class = array('requested' => 'badge-pending', 'approved' => 'badge-paid', 'refunded' => 'badge-fulfilled', 'exchanged' => 'badge-fulfilled')[$status] ?? 'badge-cancelled';
	return '<span class="badge '.$class.'">'.h(PouchReturns::STATUSES[$status] ?? $status).'</span>';
}

function reviewStatusBadge($status){
	$class = array('pending' => 'badge-pending', 'approved' => 'badge-fulfilled')[$status] ?? 'badge-cancelled';
	return '<span class="badge '.$class.'">'.h(PouchReviews::STATUSES[$status] ?? $status).'</span>';
}

function orderStatusBadge($status){
	return '<span class="badge badge-'.h($status).'">'.h(PouchOrders::label($status)).'</span>';
}

//"Refunded" or "Partly refunded" after the status, or nothing
function refundBadge(array $order){
	$label = PouchRefunds::label($order);
	return $label === null ? '' : ' <span class="badge badge-refunded">'.h($label).'</span>';
}

//"Disputed" or "Dispute lost" for admins, or nothing
function disputeBadge(array $order){
	$label = array('open' => 'Disputed', 'lost' => 'Dispute lost')[$order['dispute_status'] ?? ''] ?? null;
	return $label === null ? '' : ' <span class="badge badge-failed">'.$label.'</span>';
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
//there is one, otherwise the original (pooch_images). Paths pooch_images didn't
//make (such as a theme's own images) are linked as they are.
function imageUrl($relative_path, $size = null){
	try{
		return poochImageUrl($relative_path, $size);
	}catch(InvalidArgumentException $e){
		return appUrl('/'.$relative_path);
	}
}

//srcset and sizes attributes for an <img>, or '' when there are no copies
function imageSizesAttrs($relative_path, $sizes){
	try{
		return poochImageAttributes($relative_path, $sizes);
	}catch(InvalidArgumentException $e){
		return '';
	}
}

//Plain text with line breaks kept, escaped
//Stars for a rating from 1 to 5 (rounded to the nearest half for averages),
//with the number for screen readers
//An admin form field for one of the store's images (PouchStoreImages): the current
//image, a file field and a box to remove it. $kind 'icon' previews it as a tab icon.
function storeImageField($current, $setting, $field, $label, $hint, array $errors, $kind = 'image'){
	$name = strtolower($label);
	$html = '<div class="field"><label for="field-'.$field.'">'.h($label).'</label><span class="hint">'.h($hint).'</span>';
	if($current !== ''){
		$html .= '<img class="theme-image-preview'.($kind === 'icon' ? ' theme-icon-preview' : '').'" src="'.h(appUrl('/'.$current)).'" alt="Current '.h($name).'">';
	}
	$html .= '<input id="field-'.$field.'" type="file" name="'.$field.'" accept="image/jpeg,image/png,image/webp,image/gif"'.fieldErrorAttrs($errors, $field).'>'.fieldError($errors, $field);
	if($current !== ''){
		$html .= '<div class="check"><input id="field-remove_'.$setting.'" type="checkbox" name="remove_'.$setting.'" value="1"><label for="field-remove_'.$setting.'">Remove the '.h($name).'</label></div>';
	}
	return $html.'</div>';
}

function ratingStars($rating){
	$rating = max(0, min(5, (float)$rating));
	$full = (int)floor($rating + 0.25);
	$label = rtrim(rtrim(number_format($rating, 1), '0'), '.').' out of 5 stars';
	return '<span class="rating" role="img" aria-label="'.h($label).'"><span class="rating-on">'.str_repeat('★', $full).'</span><span class="rating-off">'.str_repeat('★', 5 - $full).'</span></span>';
}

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
