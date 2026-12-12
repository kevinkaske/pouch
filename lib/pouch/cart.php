<?php
//The shopping cart lives in the visitor's session as product id => quantity.
//Prices are always read fresh from the database, never from the session.
final class PouchCart{
	const MAX_QUANTITY = 99;
	const MAX_LINES = 50;

	private $items;

	//$items is the array stored in the session, passed by reference so changes stick
	public function __construct(array &$items){
		$this->items = &$items;
	}

	public static function fromSession(){
		if(!isset($_SESSION['pouch_cart']) || !is_array($_SESSION['pouch_cart'])){
			$_SESSION['pouch_cart'] = array();
		}
		return new PouchCart($_SESSION['pouch_cart']);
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

	public function add($product_id, $quantity){
		$product_id = (int)$product_id;
		$quantity = (int)$quantity;
		if($product_id <= 0 || $quantity <= 0){
			return false;
		}
		if(!isset($this->items[$product_id]) && count($this->items) >= self::MAX_LINES){
			return false;
		}
		$current = $this->items[$product_id] ?? 0;
		$this->items[$product_id] = min(self::MAX_QUANTITY, $current + $quantity);
		return true;
	}

	//Quantity 0 removes the line
	public function set($product_id, $quantity){
		$product_id = (int)$product_id;
		$quantity = (int)$quantity;
		if(!isset($this->items[$product_id])){
			return;
		}
		if($quantity <= 0){
			unset($this->items[$product_id]);
		}else{
			$this->items[$product_id] = min(self::MAX_QUANTITY, $quantity);
		}
	}

	public function remove($product_id){
		unset($this->items[(int)$product_id]);
	}

	public function clear(){
		foreach(array_keys($this->items) as $key){
			unset($this->items[$key]);
		}
	}

	//Lines with current product data. Products that are gone or no longer for sale
	//are dropped, and quantities are reduced to what's in stock. Returns
	//array($lines, $subtotal_cents, $notices) where notices explain any changes.
	public function lines($db){
		$lines = array();
		$notices = array();
		$subtotal = 0;
		if($this->isEmpty()){
			return array($lines, 0, $notices);
		}

		$db->where('id', array_keys($this->items), 'IN');
		$db->where('status', 'active');
		$products = array();
		foreach($db->get('products') as $product){
			$products[(int)$product['id']] = $product;
		}

		foreach($this->items as $product_id => $quantity){
			if(!isset($products[$product_id])){
				unset($this->items[$product_id]);
				$notices[] = 'An item in your cart is no longer available and was removed.';
				continue;
			}
			$product = $products[$product_id];
			if($product['track_inventory']){
				$stock = max(0, (int)$product['inventory']);
				if($stock === 0){
					unset($this->items[$product_id]);
					$notices[] = $product['name'].' is sold out and was removed from your cart.';
					continue;
				}
				if($quantity > $stock){
					$quantity = $stock;
					$this->items[$product_id] = $stock;
					$notices[] = 'Only '.$stock.' of '.$product['name'].' left, so your cart was updated.';
				}
			}
			$line_total = (int)$product['price_cents'] * $quantity;
			$subtotal += $line_total;
			$lines[] = array(
				'product' => $product,
				'quantity' => $quantity,
				'line_total_cents' => $line_total,
			);
		}

		return array($lines, $subtotal, $notices);
	}
}
?>
