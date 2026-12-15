<?php
//The cart on other pages of the store's site (public/embed.js, docs/EMBED.md):
//adding products by their slug, and the cart as data for the script to draw.
final class PouchEmbed{
	//An active product by its slug, or null
	public static function product($db, $slug){
		if(!is_string($slug) || $slug === ''){
			return null;
		}
		$db->where('slug', $slug);
		$db->where('status', 'active');
		return $db->getOne('products') ?: null;
	}

	//The path of the product's own page, when that's where something has to be
	//chosen or filled in before it can go in the cart, otherwise null
	public static function needsItsPage(array $product, $variant_id = null){
		return !empty($product['is_gift_card']) || (PouchVariants::hasOptions($product) && $variant_id === null) ? '/products/'.$product['slug'] : null;
	}

	//Adds a product to the cart. Returns a reason it wasn't added, or null.
	public static function add($db, PouchCart $cart, array $product, $variant_id = null, $quantity = 1){
		$stock = $product;
		if(PouchVariants::hasOptions($product)){
			$db->where('id', (int)$variant_id);
			$db->where('product_id', (int)$product['id']);
			$stock = $db->getOne('product_variants');
			if(!$stock){
				return 'That choice is no longer available.';
			}
		}else{
			$variant_id = null;
		}
		if($product['track_inventory'] && (int)$stock['inventory'] <= 0){
			return $product['name'].' is sold out.';
		}
		return $cart->add((int)$product['id'], max(1, (int)$quantity), $variant_id === null ? null : (int)$variant_id) ? null : 'Your cart is full. Check out or remove something first.';
	}

	//The cart for the script: what's in it, with prices ready to show
	public static function cart($db, PouchCart $cart, array $settings){
		list($lines, $subtotal, $notices) = $cart->lines($db);
		return array(
			'count' => $cart->count(),
			'lines' => array_map(function($line) use ($settings){
				$product = $line['product'];
				return array(
					'key' => $line['key'],
					'name' => $product['name'],
					'detail' => trim(($line['variant_name'] ?? '').(!empty($line['gift']) ? ' '.PouchGiftCardSales::describe($line['gift']) : '')),
					'quantity' => $line['quantity'],
					//Sold one at a time: no quantity to change
					'single' => !empty($product['is_software']),
					'price' => PouchMoney::format($line['unit_price_cents'], $settings['currency']),
					'total' => PouchMoney::format($line['line_total_cents'], $settings['currency']),
					'image' => productImageUrl($product, $line['variant'], 'small'),
				);
			}, $lines),
			'subtotal' => PouchMoney::format($subtotal, $settings['currency']),
			'notices' => $notices,
			'max_quantity' => PouchCart::MAX_QUANTITY,
			'shipping' => PouchCart::needsShipping($lines),
			'tax_included' => ($settings['prices_include_tax'] ?? '0') === '1',
			'cart_url' => appUrl('/cart'),
			'checkout_url' => appUrl('/checkout'),
		);
	}
}
?>
