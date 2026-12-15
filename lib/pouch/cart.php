<?php
//The shopping cart lives in the visitor's session as key => quantity, where the
//key is a product id, or "product id:variant id" for a product with options.
//A gift card line adds "~tag" for its recipient, whose details are kept
//alongside (PouchGiftCardSales::SESSION_KEY).
//Prices are always read fresh from the database, never from the session.
final class PouchCart{
	const MAX_QUANTITY = 99;
	const MAX_LINES = 50;

	private $items;
	private $gifts;
	private $no_gifts = array();

	//$items is the array stored in the session, passed by reference so changes
	//stick, and $gifts the gift card lines' details (key => details)
	public function __construct(array &$items, &$gifts = null){
		$this->items = &$items;
		if(is_array($gifts)){
			$this->gifts = &$gifts;
		}else{
			$this->gifts = &$this->no_gifts;
		}
	}

	public static function fromSession(){
		if(!isset($_SESSION['pouch_cart']) || !is_array($_SESSION['pouch_cart'])){
			$_SESSION['pouch_cart'] = array();
		}
		return new PouchCart($_SESSION['pouch_cart'], PouchGiftCardSales::sessionDetails());
	}

	public function items(){
		return $this->items;
	}

	public function count(){
		return array_sum($this->items);
	}

	public function isEmpty(){
		return count($this->items) === 0;
	}

	//The session key for a product, or for one of its variants: "12" or "12:5",
	//plus "~tag" for a gift card's recipient
	public static function key($product_id, $variant_id = null, $tag = null){
		return ($variant_id === null ? (string)(int)$product_id : (int)$product_id.':'.(int)$variant_id).($tag !== null ? '~'.$tag : '');
	}

	//array($product_id, $variant_id or null, $tag or null), or null for a malformed key
	public static function parseKey($key){
		if(preg_match('/^([1-9]\d{0,9})(?::([1-9]\d{0,9}))?(?:~([a-f0-9]{8}))?$/', (string)$key, $m) !== 1){
			return null;
		}
		return array((int)$m[1], isset($m[2]) && $m[2] !== '' ? (int)$m[2] : null, isset($m[3]) ? $m[3] : null);
	}

	//$gift is a gift card's recipient details from PouchGiftCardSales::validate()
	public function add($product_id, $quantity, $variant_id = null, ?array $gift = null){
		$product_id = (int)$product_id;
		$quantity = (int)$quantity;
		if($product_id <= 0 || $quantity <= 0 || ($variant_id !== null && (int)$variant_id <= 0)){
			return false;
		}
		$key = self::key($product_id, $variant_id, $gift !== null ? PouchGiftCardSales::tag($gift) : null);
		if(!isset($this->items[$key]) && count($this->items) >= self::MAX_LINES){
			return false;
		}
		$current = $this->items[$key] ?? 0;
		$this->items[$key] = min(self::MAX_QUANTITY, $current + $quantity);
		if($gift !== null){
			$this->gifts[$key] = $gift;
		}
		return true;
	}

	public function hasGiftCards(){
		foreach(array_keys($this->items) as $key){
			if(strpos((string)$key, '~') !== false){
				return true;
			}
		}
		return false;
	}

	//Quantity 0 removes the line. $key is from key() (a product id works too).
	public function set($key, $quantity){
		$key = (string)$key;
		$quantity = (int)$quantity;
		if(!isset($this->items[$key])){
			return;
		}
		if($quantity <= 0){
			unset($this->items[$key], $this->gifts[$key]);
		}else{
			$this->items[$key] = min(self::MAX_QUANTITY, $quantity);
		}
	}

	public function remove($key){
		unset($this->items[(string)$key], $this->gifts[(string)$key]);
	}

	public function clear(){
		foreach(array_keys($this->items) as $key){
			unset($this->items[$key]);
		}
		foreach(array_keys($this->gifts) as $key){
			unset($this->gifts[$key]);
		}
	}

	//Lines with current product data. Products or variants that are gone or no
	//longer for sale are dropped, and quantities are reduced to what's in stock.
	//Returns array($lines, $subtotal_cents, $notices) where notices explain any
	//changes. Each line has key, product, variant (or null), variant_name,
	//unit_price_cents, quantity and line_total_cents.
	public function lines($db){
		$lines = array();
		$notices = array();
		$subtotal = 0;
		if($this->isEmpty()){
			return array($lines, 0, $notices);
		}

		$parsed = array();
		foreach(array_keys($this->items) as $key){
			$ids = self::parseKey($key);
			if($ids === null){
				unset($this->items[$key]);
				continue;
			}
			$parsed[(string)$key] = $ids;
		}
		if(count($parsed) === 0){
			return array($lines, 0, $notices);
		}

		$db->where('id', array_unique(array_column($parsed, 0)), 'IN');
		$db->where('status', 'active');
		$products = array();
		foreach($db->get('products') as $product){
			$products[(int)$product['id']] = $product;
		}
		$variants = array();
		$variant_ids = array_values(array_filter(array_column($parsed, 1)));
		if(count($variant_ids) > 0){
			$db->where('v.id', $variant_ids, 'IN');
			$db->join('product_images i', 'i.id = v.image_id', 'LEFT');
			foreach($db->get('product_variants v', null, array('v.*', 'i.path AS image_path')) as $variant){
				$variants[(int)$variant['id']] = $variant;
			}
		}

		foreach($parsed as $key => list($product_id, $variant_id, $tag)){
			$quantity = (int)$this->items[$key];
			$product = $products[$product_id] ?? null;
			$variant = $variant_id !== null ? ($variants[$variant_id] ?? null) : null;
			$has_options = $product !== null && PouchVariants::hasOptions($product);
			$valid = $product !== null && ($variant_id === null
				? !$has_options
				: $variant !== null && (int)$variant['product_id'] === $product_id && $has_options);
			if(!$valid){
				unset($this->items[$key], $this->gifts[$key]);
				$notices[] = 'An item in your cart is no longer available and was removed.';
				continue;
			}
			//A gift card needs its recipient; anything else mustn't have one
			$gift = $tag !== null && is_array($this->gifts[$key] ?? null) ? $this->gifts[$key] : null;
			if(!empty($product['is_gift_card']) !== ($gift !== null)){
				unset($this->items[$key], $this->gifts[$key]);
				$notices[] = !empty($product['is_gift_card'])
					? 'A '.$product['name'].' in your cart was missing who it\'s for, so it was removed. Add it again from its page.'
					: 'An item in your cart is no longer available and was removed.';
				continue;
			}
			$name = $product['name'].($variant ? ' ('.PouchVariants::label($variant).')' : '');
			if($product['track_inventory']){
				$stock = max(0, (int)($variant ? $variant['inventory'] : $product['inventory']));
				if($stock === 0){
					unset($this->items[$key]);
					$notices[] = $name.' is sold out and was removed from your cart.';
					continue;
				}
				if($quantity > $stock){
					$quantity = $stock;
					$this->items[$key] = $stock;
					$notices[] = 'Only '.$stock.' of '.$name.' left, so your cart was updated.';
				}
			}
			//One purchase gives its buyer every copy they need
			if(!empty($product['is_software']) && $quantity > 1){
				$quantity = 1;
				$this->items[$key] = 1;
				$notices[] = $name.' is sold one at a time, so your cart has one.';
			}
			$unit = (int)($variant ? $variant['price_cents'] : $product['price_cents']);
			$line_total = $unit * $quantity;
			$subtotal += $line_total;
			$lines[] = array(
				'key' => (string)$key,
				'product' => $product,
				'variant' => $variant,
				'variant_name' => $variant ? PouchVariants::label($variant) : null,
				'unit_price_cents' => $unit,
				'quantity' => $quantity,
				'line_total_cents' => $line_total,
				//Per unit: a variant without its own weight weighs what its product does.
				//Downloads weigh nothing.
				'weight_grams' => !empty($product['is_digital']) || $gift !== null ? 0 : (int)($variant !== null && $variant['weight_grams'] !== null ? $variant['weight_grams'] : ($product['weight_grams'] ?? 0)),
				'digital' => !empty($product['is_digital']),
				//A gift card's recipient details, or null
				'gift' => $gift,
				'tax_class_id' => $product['tax_class_id'] !== null ? (int)$product['tax_class_id'] : null,
			);
		}

		return array($lines, $subtotal, $notices);
	}

	//The total weight of cart lines, in grams
	public static function weight(array $lines){
		$grams = 0;
		foreach($lines as $line){
			$grams += (int)($line['weight_grams'] ?? 0) * (int)$line['quantity'];
		}
		return $grams;
	}

	//False when every line is a download or gift card: nothing to ship, so no address or rate
	public static function needsShipping(array $lines){
		foreach($lines as $line){
			if(empty($line['digital']) && empty($line['gift'])){
				return true;
			}
		}
		return false;
	}

	//What the cart's total leaves out until checkout, such as "Shipping and tax are
	//worked out at checkout.", or '' when nothing is
	public static function laterNote($db, array $lines, array $settings){
		$later = array();
		if(self::needsShipping($lines)){
			$later[] = 'shipping';
		}
		if(($settings['prices_include_tax'] ?? '0') !== '1' && $db->has('tax_rates')){
			$later[] = 'tax';
		}
		return count($later) === 0 ? '' : ucfirst(implode(' and ', $later)).(count($later) > 1 ? ' are' : ' is').' worked out at checkout.';
	}

	//The subtotal discounts apply to: everything but gift cards
	public static function discountable(array $lines){
		$cents = 0;
		foreach($lines as $line){
			if(empty($line['gift'])){
				$cents += (int)$line['line_total_cents'];
			}
		}
		return $cents;
	}

	//Lines as PouchTotals takes them
	public static function taxLines(array $lines){
		return array_map(function($line){
			return array('cents' => (int)$line['line_total_cents'], 'tax_class_id' => $line['tax_class_id'] ?? null, 'exempt' => !empty($line['gift']));
		}, $lines);
	}
}
?>
