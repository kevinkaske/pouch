<?php
//Order totals from a subtotal and the store's settings. Pure arithmetic in
//integer cents, so it can be tested without a database.
final class PouchTotals{
	public static function calculate($subtotal_cents, array $settings){
		$subtotal = max(0, (int)$subtotal_cents);

		$shipping = (int)$settings['shipping_flat_cents'];
		$free_over = $settings['free_shipping_over_cents'];
		if($subtotal === 0 || ($free_over !== '' && $subtotal >= (int)$free_over)){
			$shipping = 0;
		}

		//Tax on the subtotal, rounded half up to the nearest cent.
		//Basis points: 825 = 8.25%.
		$tax = intdiv($subtotal * (int)$settings['tax_rate_bps'] + 5000, 10000);

		return array(
			'subtotal_cents' => $subtotal,
			'shipping_cents' => $shipping,
			'tax_cents' => $tax,
			'total_cents' => $subtotal + $shipping + $tax,
		);
	}
}
?>
