<?php
//Exchanges: a return request that swaps items for another variant of the same
//product at the same price or less, or for the same item again. Approving it
//makes a free replacement order, holding the new items' stock, for the store
//to ship as usual. When the returned items arrive the store records them, with
//a refund of any difference when the replacement cost less.
final class PouchExchanges{
	//What each order item can be exchanged for: order_item_id => array of
	//variant id => array('label', 'in_stock', 'price_cents', 'allowed'). A
	//product without options has one choice, keyed 0: the same item again.
	//Choices that cost more than the item did aren't allowed.
	public static function choices($db, array $order){
		$choices = array();
		$db->where('order_id', (int)$order['id']);
		foreach($db->get('order_items') as $item){
			if($item['product_id'] === null || $item['is_digital'] || $item['is_gift_card']){
				continue;
			}
			$db->where('id', (int)$item['product_id']);
			$db->where('status', 'active');
			$product = $db->getOne('products');
			if(!$product || $product['is_gift_card'] || $product['is_digital']){
				continue;
			}
			$options = array();
			if(PouchVariants::hasOptions($product)){
				foreach(PouchVariants::forProduct($db, $product['id']) as $variant){
					$options[(int)$variant['id']] = array(
						'label' => PouchVariants::label($variant).((int)$variant['id'] === (int)$item['variant_id'] ? ' (same)' : ''),
						'in_stock' => !$product['track_inventory'] || (int)$variant['inventory'] > 0,
						'price_cents' => (int)$variant['price_cents'],
					);
				}
			}elseif($item['variant_id'] === null){
				$options[0] = array('label' => 'The same item', 'in_stock' => !$product['track_inventory'] || (int)$product['inventory'] > 0, 'price_cents' => (int)$product['price_cents']);
			}
			foreach($options as &$option){
				$option['allowed'] = $option['in_stock'] && $option['price_cents'] <= (int)$item['unit_price_cents'];
			}
			unset($option);
			if(count($options) > 0){
				$choices[(int)$item['id']] = $options;
			}
		}
		return $choices;
	}

	//Checks the customer's choices, exchange[order_item_id] = variant id, for the
	//items being returned. Returns array(order_item_id => variant id or null, $error or null).
	public static function validate($db, array $order, array $items, array $wanted){
		$choices = self::choices($db, $order);
		$clean = array();
		foreach(array_keys($items) as $item_id){
			if(!isset($choices[$item_id])){
				return array(array(), 'One of these items can\'t be exchanged. Ask for a refund or store credit instead.');
			}
			$options = $choices[$item_id];
			$chosen = isset($options[0]) ? 0 : (int)($wanted[$item_id] ?? 0);
			if(!isset($options[$chosen])){
				return array(array(), 'Choose what you\'d like instead of each item.');
			}
			$label = str_replace(' (same)', '', $options[$chosen]['label']);
			if(!$options[$chosen]['in_stock']){
				return array(array(), $label.' is out of stock. Choose another, or ask for a refund or store credit.');
			}
			if(!$options[$chosen]['allowed']){
				return array(array(), $label.' costs more than you paid, so it can\'t be an exchange. Ask for a refund or store credit, and order it instead.');
			}
			$clean[$item_id] = $chosen === 0 ? null : $chosen;
		}
		return array($clean, null);
	}

	//Approves an exchange and makes its replacement order. Returns null, or why
	//it couldn't be (the request is left waiting).
	public static function approve($db, array $request, $response, ?array $admin, array $settings){
		$db->where('id', (int)$request['order_id']);
		$order = $db->getOne('orders');
		if($request['status'] !== 'requested' || !$order){
			return 'This return request was already answered.';
		}
		try{
			list($order_id, $refund) = self::replace($db, $order, $request, $settings);
		}catch(PouchCheckoutException $e){
			return 'The exchange couldn\'t be made: '.$e->getMessage();
		}
		$db->where('id', $order_id);
		$replacement = $db->getOne('orders');
		if(!PouchReturns::decide($db, $request, 'approved', $response, $admin)){
			//Answered meanwhile: give the stock back
			PouchOrders::changeStatus($db, $replacement, 'cancelled', null, array(), 'Cancelled: the exchange it was for was already answered.');
			return 'This return request was already answered.';
		}
		$db->where('id', (int)$request['id']);
		$db->update('return_requests', array('exchange_order_id' => $order_id, 'exchange_refund_cents' => $refund));
		PouchOrders::addEvent($db, $order['id'], 'return', 'Replacement order '.$replacement['number'].' was made for the exchange.'
			.($refund > 0 ? ' Refund the difference, '.PouchMoney::format($refund, $order['currency']).', once the items arrive.' : ''), $admin);
		return null;
	}

	//Makes the replacement order. Returns array($order_id, the refund owed for
	//a cheaper replacement); throws PouchCheckoutException when an item can't be
	//had (such as being out of stock).
	private static function replace($db, array $order, array $request, array $settings){
		$items = array();
		$refund = 0;
		foreach($request['items'] as $item){
			if($item['product_id'] === null){
				throw new PouchCheckoutException($item['name'].' is no longer in the store.');
			}
			$variant_id = $item['exchange_variant_id'] !== null ? (int)$item['exchange_variant_id'] : null;
			$key = PouchCart::key((int)$item['product_id'], $variant_id);
			$items[$key] = ($items[$key] ?? 0) + (int)$item['quantity'];
			$refund += self::difference($db, $order, $item, $variant_id);
		}
		$gifts = array();
		$cart = new PouchCart($items, $gifts);
		$customer = array('notes' => '');
		foreach(array('email', 'phone', 'customer_name', 'address_line1', 'address_line2', 'city', 'region', 'postal_code', 'country') as $field){
			$customer[$field] = (string)$order[$field];
		}
		$placed = PouchOrders::place($db, $cart, $customer, $settings, 'manual', null, null, null, array(
			'return_id' => (int)$request['id'],
			'number' => $order['number'],
		));
		return array((int)$placed['id'], min($refund, PouchRefunds::remaining($order)));
	}

	//What was paid for an exchanged item beyond what its replacement costs, in
	//proportion to the price: nothing for the same price
	private static function difference($db, array $order, array $item, $variant_id){
		$db->where('id', (int)$item['order_item_id']);
		$row = $db->getOne('order_items');
		$price = $row ? (int)$row['unit_price_cents'] : 0;
		if($variant_id === null || $price <= 0){
			return 0;
		}
		$db->where('id', $variant_id);
		$new_price = (int)$db->getValue('product_variants', 'price_cents');
		if($new_price >= $price){
			return 0;
		}
		$paid = PouchRefunds::unitPaid($order, $row) * (int)$item['quantity'];
		return (int)round($paid * ($price - $new_price) / $price);
	}

	//For a replacement order: the original order's number, or null
	public static function originalNumber($db, array $order){
		if(($order['exchange_return_id'] ?? null) === null){
			return null;
		}
		return $db->rawQueryValue('SELECT o.number FROM return_requests r JOIN orders o ON o.id = r.order_id WHERE r.id = ? LIMIT 1', array((int)$order['exchange_return_id'])) ?: null;
	}

	//The replacement order for a request, or null
	public static function replacement($db, array $request){
		if(($request['exchange_order_id'] ?? null) === null){
			return null;
		}
		$db->where('id', (int)$request['exchange_order_id']);
		return $db->getOne('orders') ?: null;
	}
}
?>
