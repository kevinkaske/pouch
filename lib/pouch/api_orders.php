<?php
//Orders made through the API (POST /api/v1/orders), for a point of sale or a
//marketplace. They go through PouchOrders::place() like checkout's, so stock
//is taken, discount and gift card codes are checked and webhooks are sent.
//They're marked paid unless the caller says payment is still pending.
final class PouchApiOrders{
	const TYPES = array(
		'email' => 'string', 'name' => 'string', 'phone' => 'string?', 'country' => 'string?', 'region' => 'string?',
		'shipping_address' => 'object?', 'items' => 'list', 'shipping' => 'object?', 'discount_code' => 'string?',
		'gift_card_code' => 'string?', 'notes' => 'string?', 'payment' => 'object?', 'fulfill' => 'bool',
		'notify_customer' => 'bool', 'external_id' => 'string?',
	);
	//shipping_address fields => PouchOrders::validateCustomer() fields
	const ADDRESS = array('line1' => 'address_line1', 'line2' => 'address_line2', 'city' => 'city', 'region' => 'region', 'postal_code' => 'postal_code', 'country' => 'country');

	//The order already made for an external id, or null
	public static function findExternal($db, $external_id){
		if(!is_string($external_id) || $external_id === ''){
			return null;
		}
		$db->where('external_id', $external_id);
		return $db->getOne('orders') ?: null;
	}

	//Reads and checks an API order body. Returns array($input, $errors), with
	//errors keyed by API field ("items.0.quantity", "shipping_address.city").
	public static function input($db, array $body, array $settings){
		$errors = PouchApi::checkTypes($body, self::TYPES);
		foreach(array('email', 'name', 'items') as $required){
			if(!array_key_exists($required, $body)){
				$errors[$required] = 'Required.';
			}
		}
		$input = array('cart' => array(), 'prices' => array(), 'shipping' => null, 'rate_id' => null, 'discount_code' => null, 'gift_card_hash' => null,
			'paid' => true, 'reference' => null, 'fulfill' => !empty($body['fulfill']) && !isset($errors['fulfill']), 'notify' => ($body['notify_customer'] ?? false) === true,
			'external_id' => null, 'customer' => array());

		//Items: each a product (or variant) by id or SKU, and a quantity
		$digital_only = true;
		$items = is_array($body['items'] ?? null) && array_is_list($body['items']) ? $body['items'] : array();
		if(!isset($errors['items']) && (count($items) === 0 || count($items) > PouchCart::MAX_LINES)){
			$errors['items'] = 'Send from 1 to '.PouchCart::MAX_LINES.' items.';
		}
		$wanted = array();
		foreach(isset($errors['items']) ? array() : $items as $n => $item){
			list($line, $error, $field) = self::item($db, $item);
			if($error !== null){
				$errors['items.'.$n.($field !== null ? '.'.$field : '')] = $error;
				continue;
			}
			$key = PouchCart::key($line['product']['id'], $line['variant'] ? $line['variant']['id'] : null);
			$input['cart'][$key] = ($input['cart'][$key] ?? 0) + $line['quantity'];
			if($input['cart'][$key] > PouchCart::MAX_QUANTITY){
				$errors['items.'.$n.'.quantity'] = 'Up to '.PouchCart::MAX_QUANTITY.' of each item.';
			}
			if($line['unit_price_cents'] !== null){
				$input['prices'][$key] = $line['unit_price_cents'];
			}
			$stock = $line['variant'] ? (int)$line['variant']['inventory'] : (int)$line['product']['inventory'];
			if($line['product']['track_inventory'] && $input['cart'][$key] > $stock){
				$name = $line['product']['name'].($line['variant'] ? ' ('.PouchVariants::label($line['variant']).')' : '');
				$errors['items.'.$n.'.quantity'] = $stock <= 0 ? $name.' is sold out.' : 'Only '.$stock.' of '.$name.' in stock.';
			}
			$digital_only = $digital_only && !empty($line['product']['is_digital']);
		}

		//Shipping: a rate (or the zone's first), or a line of the caller's own
		$shipping = is_array($body['shipping'] ?? null) ? $body['shipping'] : null;
		if($shipping !== null && !isset($errors['shipping'])){
			if(array_keys($shipping) === array('rate_id') && is_int($shipping['rate_id'])){
				$input['rate_id'] = (string)$shipping['rate_id'];
			}elseif(count(array_diff(array_keys($shipping), array('name', 'amount_cents'))) === 0 && is_string($shipping['name'] ?? null) && is_int($shipping['amount_cents'] ?? null)
				&& PouchText::input($shipping['name']) !== '' && PouchText::length($shipping['name']) <= 80 && $shipping['amount_cents'] >= 0 && $shipping['amount_cents'] <= 99999999){
				$input['shipping'] = array('name' => PouchText::input($shipping['name']), 'price_cents' => $shipping['amount_cents']);
			}else{
				$errors['shipping'] = 'Must be {"rate_id": 1} for one of the store\'s shipping rates, or {"name": "Local pickup", "amount_cents": 0} for a line of your own.';
			}
		}

		//The customer, as checkout's form would send it. An address is needed for
		//items that ship, unless the caller gives its own shipping line.
		$address = is_array($body['shipping_address'] ?? null) ? $body['shipping_address'] : array();
		foreach(array_keys($address) as $field){
			if(!isset(self::ADDRESS[$field]) || !(is_string($address[$field]) || $address[$field] === null)){
				$errors['shipping_address.'.$field] = isset(self::ADDRESS[$field]) ? 'Must be a string.' : 'This field isn\'t known. Addresses take: '.implode(', ', array_keys(self::ADDRESS)).'.';
			}
		}
		$form = array();
		foreach(array('email' => 'email', 'name' => 'customer_name', 'phone' => 'phone', 'notes' => 'notes', 'country' => 'country', 'region' => 'region') as $field => $name){
			$form[$name] = is_string($body[$field] ?? null) ? $body[$field] : '';
		}
		foreach(self::ADDRESS as $field => $name){
			if(is_string($address[$field] ?? null) && ($address[$field] !== '' || !in_array($field, array('country', 'region'), true))){
				$form[$name] = $address[$field];
			}
		}
		$needs_address = !$digital_only && $input['shipping'] === null;
		list($customer, $customer_errors) = PouchOrders::validateCustomer($form, $needs_address);
		$in_address = count($address) > 0;
		foreach($customer_errors as $name => $message){
			$field = array_search($name, self::ADDRESS, true);
			$api = $name === 'customer_name' ? 'name' : ($field !== false && ($in_address || !in_array($field, array('country', 'region'), true)) ? 'shipping_address.'.$field : $name);
			$errors[$api] = $errors[$api] ?? $message;
		}
		$input['customer'] = $customer;

		if(is_string($body['discount_code'] ?? null) && trim($body['discount_code']) !== ''){
			$input['discount_code'] = trim($body['discount_code']);
		}
		if(is_string($body['gift_card_code'] ?? null) && trim($body['gift_card_code']) !== ''){
			list($card, $reason) = PouchGiftCards::check($db, $body['gift_card_code'], $settings['currency']);
			if($card === null){
				$errors['gift_card_code'] = $reason;
			}else{
				$input['gift_card_hash'] = $card['code_hash'];
			}
		}

		$payment = is_array($body['payment'] ?? null) ? $body['payment'] : array();
		foreach($payment as $field => $value){
			if($field === 'status' && in_array($value, array('paid', 'pending'), true)){
				$input['paid'] = $value === 'paid';
			}elseif($field === 'reference' && (($value === null) || (is_string($value) && PouchText::length($value) <= 255))){
				$input['reference'] = is_string($value) && trim($value) !== '' ? trim($value) : null;
			}else{
				$errors['payment'] = 'Must be {"status": "paid" or "pending", "reference": "your payment id"}, both optional.';
			}
		}
		if($input['fulfill'] && !$input['paid']){
			$errors['fulfill'] = 'Only a paid order can be fulfilled.';
		}

		if(is_string($body['external_id'] ?? null)){
			$input['external_id'] = trim($body['external_id']);
			if($input['external_id'] === '' || strlen($input['external_id']) > 100){
				$errors['external_id'] = 'Must be from 1 to 100 characters.';
			}
		}
		return array($input, $errors);
	}

	//One item of the body: array(array(product, variant or null, quantity,
	//unit_price_cents or null), $error, $field), the error null when it's fine
	private static function item($db, $item){
		$fields = array('product_id', 'variant_id', 'sku', 'quantity', 'unit_price_cents');
		if(!is_array($item) || array_is_list($item) && $item !== array()){
			return array(null, 'Must be an object, such as {"sku": "TOTE-1", "quantity": 1}.', null);
		}
		foreach(array_keys($item) as $field){
			if(!in_array($field, $fields, true)){
				return array(null, 'This field isn\'t known. Items take: '.implode(', ', $fields).'.', $field);
			}
		}
		foreach(array('product_id', 'variant_id', 'quantity', 'unit_price_cents') as $field){
			if(isset($item[$field]) && (!is_int($item[$field]) || $item[$field] < 0 || $item[$field] > 99999999)){
				return array(null, 'Must be a whole number of 0 or more.', $field);
			}
		}
		if(!is_int($item['quantity'] ?? null) || $item['quantity'] < 1){
			return array(null, 'Must be 1 or more.', 'quantity');
		}
		$product = null;
		$variant = null;
		if(isset($item['sku'])){
			if(!is_string($item['sku']) || isset($item['product_id']) || isset($item['variant_id'])){
				return array(null, 'Send a sku, or a product_id (and variant_id), not both.', 'sku');
			}
			$db->where('sku', $item['sku']);
			$variant = $db->getOne('product_variants') ?: null;
			if($variant !== null){
				$db->where('id', $variant['product_id']);
			}else{
				$db->where('sku', $item['sku']);
			}
			$product = $db->getOne('products') ?: null;
			if($product === null){
				return array(null, 'No product or variant has the SKU '.$item['sku'].'.', 'sku');
			}
		}elseif(isset($item['product_id'])){
			$db->where('id', $item['product_id']);
			$product = $db->getOne('products') ?: null;
			if($product === null){
				return array(null, 'No product has that id.', 'product_id');
			}
			if(isset($item['variant_id'])){
				$db->where('id', $item['variant_id']);
				$db->where('product_id', $product['id']);
				$variant = $db->getOne('product_variants') ?: null;
				if($variant === null){
					return array(null, 'That isn\'t one of the product\'s variants.', 'variant_id');
				}
			}
		}else{
			return array(null, 'Send a sku, or a product_id (and variant_id for a variant).', null);
		}
		if($product['status'] !== 'active'){
			return array(null, $product['name'].' isn\'t active, so it can\'t be ordered.', null);
		}
		if(!empty($product['is_gift_card'])){
			return array(null, 'Gift cards can\'t be ordered through the API. Issue one with POST /api/v1/gift_cards.', null);
		}
		if($variant === null && PouchVariants::hasOptions($product)){
			return array(null, $product['name'].' has options. Send the variant_id, or the variant\'s sku.', 'variant_id');
		}
		return array(array('product' => $product, 'variant' => $variant, 'quantity' => $item['quantity'], 'unit_price_cents' => $item['unit_price_cents'] ?? null), null, null);
	}

	//Makes the order from input() and marks it paid (and fulfilled) when asked.
	//Returns what PouchOrders::place() does. Throws PouchCheckoutException when
	//it can't be placed, such as a discount code that doesn't apply.
	public static function create($db, array $input, array $settings, $key_name){
		$cart = $input['cart'];
		$options = array('event' => 'Order created through the API ('.$key_name.').', 'external_id' => $input['external_id']);
		if(count($input['prices']) > 0){
			$options['prices'] = $input['prices'];
		}
		if($input['shipping'] !== null){
			$options['shipping'] = $input['shipping'];
		}
		$placed = PouchOrders::place($db, new PouchCart($cart), $input['customer'], $settings, 'manual', $input['discount_code'], $input['rate_id'], $input['gift_card_hash'], null, $options);
		$id = (int)$placed['id'];
		if($input['reference'] !== null){
			$db->where('id', $id);
			$db->update('orders', array('payment_reference' => $input['reference']));
		}
		$db->where('id', $id);
		$order = $db->getOne('orders');
		if($input['paid'] && $order['status'] === 'pending'){
			PouchOrders::changeStatus($db, $order, 'paid', null, array(), 'Marked as paid through the API ('.$key_name.')'.($input['reference'] !== null ? ', payment '.$input['reference'] : '').'.');
		}
		if($input['fulfill']){
			$db->where('id', $id);
			PouchOrders::changeStatus($db, $db->getOne('orders'), 'fulfilled', null, array(), 'Fulfilled through the API ('.$key_name.') when it was created.');
		}
		return $placed;
	}
}
?>
