<?php
//Order totals from a subtotal, the store's settings and an optional discount.
//Pure arithmetic in integer cents, so it can be tested without a database.
final class PouchTotals{
	//$discount is a discounts row (kind and value), or null
	public static function calculate($subtotal_cents, array $settings, ?array $discount = null){
		$subtotal = max(0, (int)$subtotal_cents);

		$shipping = (int)$settings['shipping_flat_cents'];
		$free_over = $settings['free_shipping_over_cents'];
		if($subtotal === 0 || ($free_over !== '' && $subtotal >= (int)$free_over)){
			$shipping = 0;
		}

		$discount_cents = 0;
		if($discount !== null){
			if($discount['kind'] === 'percent'){
				//Basis points, rounded half up: 1500 = 15%
				$discount_cents = intdiv($subtotal * (int)$discount['value'] + 5000, 10000);
			}elseif($discount['kind'] === 'fixed'){
				$discount_cents = (int)$discount['value'];
			}elseif($discount['kind'] === 'free_shipping'){
				$shipping = 0;
			}
			$discount_cents = min($subtotal, max(0, $discount_cents));
		}
		$taxable = $subtotal - $discount_cents;

		//Tax on the discounted subtotal, rounded half up to the nearest cent.
		//Basis points: 825 = 8.25%.
		$tax = intdiv($taxable * (int)$settings['tax_rate_bps'] + 5000, 10000);

		return array(
			'subtotal_cents' => $subtotal,
			'discount_cents' => $discount_cents,
			'shipping_cents' => $shipping,
			'tax_cents' => $tax,
			'total_cents' => $taxable + $shipping + $tax,
		);
	}
}
?>
