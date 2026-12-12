<?php
//Order totals from a subtotal, the store's settings, an optional discount, the
//chosen shipping rate and the address's tax rate. Pure arithmetic in integer
//cents, so it can be tested without a database.
final class PouchTotals{
	//$discount is a discounts row (kind and value), $shipping_rate a
	//shipping_rates row and $tax_rate a tax_rates row; each may be null. With no
	//shipping rate (no address yet), shipping is 0. Settings used:
	//tax_shipping ('1' to tax shipping) and prices_include_tax ('1' when prices
	//already include tax, so tax is part of the total rather than added).
	public static function calculate($subtotal_cents, array $settings, ?array $discount = null, ?array $shipping_rate = null, ?array $tax_rate = null){
		$subtotal = max(0, (int)$subtotal_cents);

		$discount_cents = 0;
		$free_shipping = false;
		if($discount !== null){
			if($discount['kind'] === 'percent'){
				//Basis points, rounded half up: 1500 = 15%
				$discount_cents = intdiv($subtotal * (int)$discount['value'] + 5000, 10000);
			}elseif($discount['kind'] === 'fixed'){
				$discount_cents = (int)$discount['value'];
			}elseif($discount['kind'] === 'free_shipping'){
				$free_shipping = true;
			}
			$discount_cents = min($subtotal, max(0, $discount_cents));
		}
		$goods = $subtotal - $discount_cents;

		//A rate's free-over amount counts the discounted subtotal
		$shipping = 0;
		if($shipping_rate !== null && $subtotal > 0 && !$free_shipping){
			$shipping = PouchShipping::price($shipping_rate, $goods);
		}

		$bps = $tax_rate !== null ? (int)$tax_rate['rate_bps'] : 0;
		$included = ($settings['prices_include_tax'] ?? '0') === '1';
		$taxable = $goods + (($settings['tax_shipping'] ?? '0') === '1' ? $shipping : 0);
		if($included){
			//The tax inside a price: price × rate / (1 + rate), rounded half up
			$tax = intdiv($taxable * $bps + intdiv(10000 + $bps, 2), 10000 + $bps);
		}else{
			//Basis points: 825 = 8.25%, rounded half up to the cent
			$tax = intdiv($taxable * $bps + 5000, 10000);
		}

		return array(
			'subtotal_cents' => $subtotal,
			'discount_cents' => $discount_cents,
			'shipping_cents' => $shipping,
			'shipping_rate_name' => $shipping_rate !== null ? $shipping_rate['name'] : null,
			'tax_cents' => $tax,
			'tax_name' => $tax_rate !== null && $bps > 0 ? $tax_rate['name'] : null,
			'tax_rate_bps' => $bps,
			'tax_included' => $included && $tax > 0 ? 1 : 0,
			'total_cents' => $goods + $shipping + ($included ? 0 : $tax),
		);
	}
}
?>
