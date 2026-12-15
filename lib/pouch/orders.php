<?php
class PouchCheckoutException extends RuntimeException{}

final class PouchOrders{
	const STATUSES = array(
		'pending' => 'Awaiting payment',
		'paid' => 'Paid',
		'fulfilled' => 'Fulfilled',
		'cancelled' => 'Cancelled',
	);

	//Which statuses an order may move to from each status
	const TRANSITIONS = array(
		'pending' => array('paid', 'cancelled'),
		'paid' => array('fulfilled', 'cancelled'),
		'fulfilled' => array(),
		'cancelled' => array(),
	);

	public static function label($status){
		return self::STATUSES[$status] ?? ucfirst((string)$status);
	}

	//"Shipping (Express)" for an order's totals
	public static function shippingLabel(array $order){
		return 'Shipping'.(($order['shipping_rate_name'] ?? null) !== null ? ' ('.$order['shipping_rate_name'].')' : '');
	}

	//"Sales tax (8.25%)", or "Includes VAT (20%)" when prices included it
	public static function taxLabel(array $order){
		$label = ($order['tax_name'] ?? null) ?: 'Tax';
		if((int)($order['tax_rate_bps'] ?? 0) > 0){
			$label .= ' ('.PouchTaxes::percent($order['tax_rate_bps']).')';
		}
		return !empty($order['tax_included']) ? 'Includes '.$label : $label;
	}

	public static function canMove($from, $to){
		return isset(self::TRANSITIONS[$from]) && in_array($to, self::TRANSITIONS[$from], true);
	}

	//Validates the checkout form. Returns array($clean, $errors). Without
	//$needs_shipping (only downloads), the street address is optional: the
	//country and region are still needed for tax.
	public static function validateCustomer(array $input, $needs_shipping = true){
		$fields = array(
			'email' => array('Email', 190, true),
			'phone' => array('Phone', 40, false),
			'customer_name' => array('Full name', 190, true),
			'address_line1' => array('Address', 190, $needs_shipping),
			'address_line2' => array('Apartment, suite, etc.', 190, false),
			'city' => array('City', 120, $needs_shipping),
			'region' => array('State / province / region', 120, false),
			'postal_code' => array('Postal code', 20, $needs_shipping),
			'country' => array('Country', 2, true),
			'notes' => array('Order notes', 1000, false),
		);
		$clean = array();
		$errors = array();
		foreach($fields as $name => list($label, $max, $required)){
			$value = PouchText::input($input[$name] ?? '');
			$clean[$name] = $value;
			if($required && $value === ''){
				$errors[$name] = $label.' is required.';
			}elseif(PouchText::length($value) > $max){
				$errors[$name] = $label.' must be '.$max.' characters or fewer.';
			}
		}
		if(!isset($errors['email']) && filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false){
			$errors['email'] = 'Enter a valid email address.';
		}
		$clean['country'] = strtoupper($clean['country']);
		if(!isset($errors['country']) && !isset(PouchCountries::LIST[$clean['country']])){
			$errors['country'] = 'Choose a country.';
		}elseif(PouchRegions::has($clean['country']) && !isset($errors['region'])){
			//A code from the list, so zones and tax rates can match it
			$region = PouchRegions::find($clean['country'], $clean['region']);
			if($region === null){
				$errors['region'] = 'Choose a '.strtolower(PouchRegions::label($clean['country'])).'.';
			}else{
				$clean['region'] = $region;
			}
		}
		//List errors in the same order as the form
		$errors = array_intersect_key(array_merge(array_fill_keys(array_keys($fields), null), $errors), $errors);
		return array($clean, $errors);
	}

	//The shipping rate for an address, an order's weight in grams and the
	//shopper's choice. Returns array($rate, null), or array(null, $message)
	//when there isn't one.
	public static function shippingFor($db, array $customer, $rate_id = null, $weight_grams = 0){
		$zone = PouchShipping::zoneFor($db, $customer['country'], $customer['region']);
		$where = PouchRegions::has($customer['country']) && $customer['region'] !== ''
			? PouchRegions::name($customer['country'], $customer['region'])
			: (PouchCountries::LIST[$customer['country']] ?? $customer['country']);
		if($zone === null){
			return array(null, 'Sorry, we don\'t ship to '.$where.' yet.');
		}
		$rates = PouchShipping::available($zone['rates'], $weight_grams);
		if(count($rates) === 0){
			return array(null, PouchShipping::tooHeavyMessage($where));
		}
		$rate = PouchShipping::choose($rates, $rate_id);
		if($rate === null){
			return array(null, 'Choose a shipping method.');
		}
		return array($rate, null);
	}

	//Creates the order from the cart in one transaction. Stock is taken with a
	//conditional update, so two shoppers can never buy the last item twice.
	//Throws PouchCheckoutException with a message for the shopper when it can't.
	//$discount_code is the code the shopper entered, if any. It's checked again
	//here, so a code that stopped applying stops the order with the reason.
	//$shipping_rate_id is the rate the shopper chose; null takes the zone's first.
	//$gift_card_hash is the code_hash of a card the shopper applied (not its id, so
	//an old code stops working once it's replaced): it pays what it can of the total.
	//$exchange makes a free replacement order for an exchange: array('return_id'
	//=> the return request, 'number' => the original order's number). The
	//returned items pay for it (as an exchange credit, kept like a discount),
	//and it ships free.
	//$options, for orders made through the API: 'prices' (cart key => unit price
	//in cents, in place of the product's), 'shipping' (array('name' =>,
	//'price_cents' =>): a shipping line of the caller's own, in place of a rate),
	//'event' (the timeline's first entry) and 'external_id'.
	public static function place($db, PouchCart $cart, array $customer, array $settings, $payment_method = 'manual', $discount_code = null, $shipping_rate_id = null, $gift_card_hash = null, ?array $exchange = null, array $options = array()){
		list($lines, $subtotal, $notices) = $cart->lines($db);
		if(isset($options['prices'])){
			$subtotal = 0;
			foreach($lines as $n => $line){
				if(isset($options['prices'][$line['key']])){
					$lines[$n]['unit_price_cents'] = (int)$options['prices'][$line['key']];
					$lines[$n]['line_total_cents'] = $lines[$n]['unit_price_cents'] * $line['quantity'];
				}
				$subtotal += $lines[$n]['line_total_cents'];
			}
		}
		if(count($notices) > 0){
			throw new PouchCheckoutException(implode(' ', $notices).' Please review your cart.');
		}
		if(count($lines) === 0){
			throw new PouchCheckoutException('Your cart is empty.');
		}

		$discount = null;
		if($discount_code !== null && $discount_code !== ''){
			list($discount, $reason) = PouchDiscounts::check($db, $discount_code, PouchCart::discountable($lines), $settings['currency'], $customer['email']);
			if($discount === null){
				throw new PouchCheckoutException($reason);
			}
		}
		$weight = PouchCart::weight($lines);
		$needs_shipping = PouchCart::needsShipping($lines);
		$rate = null;
		if(isset($options['shipping'])){
			$rate = array('name' => (string)$options['shipping']['name'], 'price_cents' => (int)$options['shipping']['price_cents'], 'free_over_cents' => null);
		}elseif($needs_shipping && $exchange === null){
			list($rate, $problem) = self::shippingFor($db, $customer, $shipping_rate_id, $weight);
			if($rate === null){
				throw new PouchCheckoutException($problem);
			}
		}
		$tax_rates = PouchTaxes::ratesFor($db, $customer['country'], $customer['region'], array_column($lines, 'tax_class_id'));
		$credit = $exchange !== null ? array('kind' => 'fixed', 'value' => (int)$subtotal) : null;
		$totals = PouchTotals::calculate($subtotal, $settings, $credit ?? $discount, $rate, $tax_rates, PouchCart::taxLines($lines));
		$line_shares = $totals['lines'];
		unset($totals['lines']);
		$totals['weight_grams'] = $weight > 0 ? $weight : null;
		$totals['requires_shipping'] = $needs_shipping ? 1 : 0;
		$totals['exchange_return_id'] = $exchange !== null ? (int)$exchange['return_id'] : null;
		$card = null;
		if($gift_card_hash !== null){
			$card = PouchGiftCards::findByHash($db, $gift_card_hash);
			$reason = $card === null ? PouchGiftCards::CODE_GONE : PouchGiftCards::problem($card, $settings['currency']);
			if($reason !== null){
				throw new PouchCheckoutException($reason.' Remove it from your cart to continue.');
			}
			if($cart->hasGiftCards()){
				throw new PouchCheckoutException(PouchGiftCardSales::NO_GIFT_CARD_PAYMENT.' Remove the gift card code from your cart to continue.');
			}
		}
		$totals['gift_card_id'] = $card ? (int)$card['id'] : null;
		$totals['gift_card_cents'] = PouchGiftCards::applied($card, $totals['total_cents']);
		//Nothing to pay online for a free order, or one a gift card pays in full
		if($totals['total_cents'] - $totals['gift_card_cents'] === 0){
			$payment_method = 'manual';
		}
		$access_token = bin2hex(random_bytes(32));

		$db->startTransaction();
		try{
			$now = date('Y-m-d H:i:s');
			$account = PouchCustomers::findByEmail($db, $customer['email']);
			$order_id = $db->insert('orders', array_merge($customer, $totals, array(
				'customer_id' => $account ? $account['id'] : null,
				'number' => 'tmp-'.bin2hex(random_bytes(8)),
				'external_id' => $options['external_id'] ?? null,
				'access_token' => $access_token,
				'status' => 'pending',
				'currency' => $settings['currency'],
				'payment_method' => $payment_method,
				'discount_code' => $discount ? $discount['code'] : null,
				'phone' => $customer['phone'] !== '' ? $customer['phone'] : null,
				'address_line2' => $customer['address_line2'] !== '' ? $customer['address_line2'] : null,
				'region' => $customer['region'] !== '' ? $customer['region'] : null,
				'notes' => $customer['notes'] !== '' ? $customer['notes'] : null,
				'created_at' => $now,
				'updated_at' => $now,
			)));
			if(!$order_id){
				throw new RuntimeException('Could not save the order: '.$db->getLastError());
			}
			$number = (string)(1000 + (int)$order_id);
			$db->where('id', $order_id);
			$db->update('orders', array('number' => $number));

			if($discount && !PouchDiscounts::redeem($db, $discount)){
				throw new PouchCheckoutException('The discount code '.$discount['code'].' was just used up. Remove it from your cart to continue.');
			}
			if($card && $totals['gift_card_cents'] > 0 && !PouchGiftCards::redeem($db, $card, $totals['gift_card_cents'], $order_id)){
				throw new PouchCheckoutException('Your gift card just changed. Please review your cart.');
			}
			$variant_products = array();
			$low_stock = array();
			$threshold = (int)($settings['low_stock_threshold'] ?? 3);
			$stock_changes = array();
			$item_ids = array();
			foreach($lines as $n => $line){
				$product = $line['product'];
				$variant = $line['variant'];
				if($product['track_inventory']){
					//Only take stock that's still there, even if another order got in first
					$db->where('id', $variant ? $variant['id'] : $product['id']);
					$db->where('inventory', $line['quantity'], '>=');
					$db->update($variant ? 'product_variants' : 'products', array('inventory' => $db->dec($line['quantity'])));
					if($db->count !== 1){
						throw new PouchCheckoutException($product['name'].($variant ? ' ('.$line['variant_name'].')' : '').' just sold out. Please review your cart.');
					}
					$db->where('id', $variant ? $variant['id'] : $product['id']);
					$after = (int)$db->getValue($variant ? 'product_variants' : 'products', 'inventory');
					$stock_changes[] = array($product['id'], $variant, -(int)$line['quantity'], $after);
					if(PouchInventory::crossedThreshold($after + (int)$line['quantity'], $after, $threshold)){
						$low_stock[] = array('product_id' => (int)$product['id'], 'name' => $product['name'], 'variant_name' => $line['variant_name'], 'inventory' => $after);
					}
				}
				if($variant){
					$variant_products[(int)$product['id']] = true;
				}
				$item_ids[$n] = $db->insert('order_items', array(
					'order_id' => $order_id,
					'product_id' => $product['id'],
					'variant_id' => $variant ? $variant['id'] : null,
					'name' => $product['name'],
					'variant_name' => $line['variant_name'],
					'is_digital' => !empty($line['digital']) ? 1 : 0,
					'is_software' => !empty($product['is_software']) ? 1 : 0,
					'update_months' => !empty($product['is_software']) ? $product['update_months'] : null,
					'is_gift_card' => !empty($line['gift']) ? 1 : 0,
					'sku' => $variant ? $variant['sku'] : $product['sku'],
					'unit_price_cents' => $line['unit_price_cents'],
					'quantity' => $line['quantity'],
					'line_total_cents' => $line['line_total_cents'],
					'discount_cents' => $line_shares[$n]['discount_cents'],
					'tax_cents' => $line_shares[$n]['tax_cents'],
					'tax_rate_bps' => $line_shares[$n]['tax_rate_bps'],
				));
			}
			foreach(array_keys($variant_products) as $product_id){
				PouchVariants::syncProduct($db, $product_id);
			}
			PouchGiftCardSales::recordForOrder($db, $order_id, $lines, $item_ids);
			foreach($stock_changes as list($product_id, $variant, $change, $after)){
				PouchInventory::record($db, $product_id, $variant, $change, 'order', $order_id, null, $after);
			}
			self::addEvent($db, $order_id, 'placed', isset($options['event']) ? $options['event'] : ($exchange !== null
				? 'Replacement order for an exchange on order '.$exchange['number'].', paid for by the items being returned.'
				: 'Order placed by the customer.').($totals['gift_card_cents'] > 0 && $exchange === null ? ' Gift card '.PouchGiftCards::label($card).' paid '.PouchMoney::format($totals['gift_card_cents'], $settings['currency']).'.' : ''));
			PouchWebhooks::orderEvent($db, $order_id, 'order.created');
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}

		$cart->clear();
		if($exchange !== null && $totals['total_cents'] === 0){
			$db->where('id', $order_id);
			self::changeStatus($db, $db->getOne('orders'), 'paid', null, array(), 'Nothing to pay: the returned items pay for it.');
		}
		//A gift card that pays the whole order is the payment
		if($totals['gift_card_cents'] > 0 && $totals['gift_card_cents'] === $totals['total_cents']){
			$db->where('id', $order_id);
			self::changeStatus($db, $db->getOne('orders'), 'paid', null, array(), 'Paid in full with gift card '.PouchGiftCards::label($card).'.');
		}
		//low_stock lists what this order took down to the low-stock level, for alerts
		return array('id' => $order_id, 'number' => $number, 'access_token' => $access_token, 'low_stock' => $low_stock);
	}

	//What's left to pay after a gift card: the amount charged online
	public static function due(array $order){
		return max(0, (int)$order['total_cents'] - (int)($order['gift_card_cents'] ?? 0));
	}

	//Moves an order to a new status and records it on the order's timeline.
	//Cancelling puts tracked stock back. When fulfilling, $tracking (from
	//validateTracking()) is saved too. $admin is the admin_users row, or null.
	//$message replaces the usual timeline entry. $unless_changed: columns that must
	//still have their values from $order, such as the payment attempt.
	public static function changeStatus($db, array $order, $status, $admin = null, array $tracking = array(), $message = null, array $also = array(), array $unless_changed = array()){
		if(!self::canMove($order['status'], $status)){
			return false;
		}
		$now = date('Y-m-d H:i:s');
		//$also: more columns to save in the same update, such as the payment's reference
		$changes = array_merge($also, array('status' => $status, 'updated_at' => $now));
		$changes[$status.'_at'] = $now;
		if($status === 'fulfilled'){
			$changes = array_merge($changes, self::trackingColumns($tracking));
		}
		$db->startTransaction();
		try{
			$db->where('id', $order['id']);
			$db->where('status', $order['status']);
			foreach($unless_changed as $column){
				$db->where($column, $order[$column]);
			}
			$db->update('orders', $changes);
			if($db->count !== 1){
				$db->rollback();
				return false;
			}
			if($status === 'cancelled'){
				if(!empty($order['discount_code'])){
					PouchDiscounts::release($db, $order['discount_code']);
				}
				//An unpaid order gives its gift card amount back; a paid one is refunded instead
				if($order['status'] === 'pending'){
					PouchGiftCards::restoreFor($db, $order);
				}
				$db->where('order_id', $order['id']);
				foreach($db->get('order_items') as $item){
					if($item['product_id'] === null){
						continue;
					}
					if($item['variant_id'] !== null){
						$db->rawQuery('UPDATE product_variants v JOIN products p ON p.id = v.product_id
							SET v.inventory = v.inventory + ? WHERE v.id = ? AND p.track_inventory = 1',
							array((int)$item['quantity'], (int)$item['variant_id']));
						if($db->count === 1){
							$db->where('id', $item['variant_id']);
							PouchInventory::record($db, $item['product_id'], $db->getOne('product_variants'), (int)$item['quantity'], 'cancelled', $order['id'], $admin);
						}
						PouchVariants::syncProduct($db, $item['product_id']);
						continue;
					}
					//A product that has variants now keeps its stock on them
					$db->rawQuery('UPDATE products SET inventory = inventory + ? WHERE id = ? AND track_inventory = 1
						AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = products.id)',
						array((int)$item['quantity'], (int)$item['product_id']));
					if($db->count === 1){
						PouchInventory::record($db, $item['product_id'], null, (int)$item['quantity'], 'cancelled', $order['id'], $admin);
					}
				}
			}
			$messages = array(
				'paid' => 'Marked as paid.',
				'fulfilled' => 'Marked as fulfilled.',
				'cancelled' => 'Order cancelled. Tracked stock was returned to inventory.',
			);
			$message = $message ?? $messages[$status];
			if($status === 'fulfilled' && $changes['tracking_number'] !== null){
				$message .= ' '.self::describeTracking($changes);
			}
			self::addEvent($db, $order['id'], 'status', $message, $admin);
			PouchWebhooks::orderEvent($db, $order['id'], 'order.'.$status);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		//Nothing to ship (downloads and gift cards): the order is done once it's paid
		if($status === 'paid' && isset($order['requires_shipping']) && !(int)$order['requires_shipping']){
			$db->where('id', $order['id']);
			self::changeStatus($db, $db->getOne('orders'), 'fulfilled', null, array(), 'Fulfilled automatically: nothing on this order ships.');
		}
		return true;
	}

	//Validates tracking details. All three are optional, but a carrier or link
	//needs a tracking number. Returns array($clean, $errors).
	public static function validateTracking(array $input){
		$clean = array(
			'tracking_carrier' => PouchText::input($input['tracking_carrier'] ?? ''),
			'tracking_number' => PouchText::input($input['tracking_number'] ?? ''),
			'tracking_url' => PouchText::input($input['tracking_url'] ?? ''),
		);
		$errors = array();
		if(PouchText::length($clean['tracking_carrier']) > 60){
			$errors['tracking_carrier'] = 'Keep the carrier name to 60 characters or fewer.';
		}
		if(PouchText::length($clean['tracking_number']) > 120){
			$errors['tracking_number'] = 'Keep the tracking number to 120 characters or fewer.';
		}
		if($clean['tracking_url'] !== ''){
			$scheme = strtolower((string)parse_url($clean['tracking_url'], PHP_URL_SCHEME));
			if(strlen($clean['tracking_url']) > 500 || filter_var($clean['tracking_url'], FILTER_VALIDATE_URL) === false || !in_array($scheme, array('http', 'https'), true)){
				$errors['tracking_url'] = 'Enter a full web address starting with https://, or leave it blank.';
			}
		}
		if($clean['tracking_number'] === '' && ($clean['tracking_carrier'] !== '' || $clean['tracking_url'] !== '') && !isset($errors['tracking_url'])){
			$errors['tracking_number'] = 'Enter the tracking number, or clear the carrier and link.';
		}
		return array($clean, $errors);
	}

	//Saves new tracking details on a fulfilled order
	public static function updateTracking($db, array $order, array $tracking, $admin = null){
		$columns = self::trackingColumns($tracking);
		$db->startTransaction();
		try{
			$db->where('id', $order['id']);
			$db->update('orders', array_merge($columns, array('updated_at' => date('Y-m-d H:i:s'))));
			self::addEvent($db, $order['id'], 'tracking', $columns['tracking_number'] === null ? 'Tracking details removed.' : 'Tracking updated: '.self::describeTracking($columns), $admin);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}

	//An internal note on the order's timeline. Customers never see notes.
	public static function addNote($db, array $order, $text, $admin = null){
		$text = PouchText::input($text);
		if($text === ''){
			return 'Write a note first.';
		}
		if(PouchText::length($text) > 2000){
			return 'Keep notes to 2,000 characters or fewer.';
		}
		self::addEvent($db, $order['id'], 'note', $text, $admin);
		return null;
	}

	public static function addEvent($db, $order_id, $kind, $message, $admin = null){
		$db->insert('order_events', array(
			'order_id' => $order_id,
			'admin_user_id' => is_array($admin) ? $admin['id'] : null,
			'kind' => $kind,
			'message' => $message,
			'created_at' => date('Y-m-d H:i:s'),
		));
	}

	//Timeline, newest first, with the name of the admin who made each change
	public static function events($db, $order_id){
		$db->join('admin_users a', 'a.id = e.admin_user_id', 'LEFT');
		$db->where('e.order_id', $order_id);
		$db->orderBy('e.created_at', 'desc');
		$db->orderBy('e.id', 'desc');
		return $db->get('order_events e', null, array('e.*', 'a.name AS admin_name'));
	}

	private static function trackingColumns(array $tracking){
		$value = function($name) use ($tracking){
			$v = isset($tracking[$name]) ? (string)$tracking[$name] : '';
			return $v === '' ? null : $v;
		};
		$columns = array(
			'tracking_carrier' => $value('tracking_carrier'),
			'tracking_number' => $value('tracking_number'),
			'tracking_url' => $value('tracking_url'),
		);
		if($columns['tracking_number'] === null){
			$columns['tracking_carrier'] = null;
			$columns['tracking_url'] = null;
		}
		return $columns;
	}

	private static function describeTracking(array $columns){
		return trim(($columns['tracking_carrier'] ?? '').' '.$columns['tracking_number']);
	}
}
?>
