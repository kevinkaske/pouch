<?php
//Order totals from a subtotal, the store's settings, an optional discount, the
//chosen shipping rate and the address's tax rates. Pure arithmetic in integer
//cents, so it can be tested without a database.
final class PouchTotals{
	//$discount is a discounts row (kind and value) and $shipping_rate a
	//shipping_rates row; each may be null. With no shipping rate (no address
	//yet), shipping is 0.
	//
	//$tax_rate is null (no tax), one tax_rates row for everything, or rates by
	//tax class from PouchTaxes::ratesFor(): class id => row or null, where 0 is
	//the standard rate and a class that isn't listed pays the standard rate.
	//$lines lists the order's lines as array('cents' => line total,
	//'tax_class_id' => id or null, 'exempt' => true for a gift card, which gets
	//no discount and no tax); without it, the subtotal is one standard line.
	//Shipping pays the standard rate.
	//
	//Settings used: tax_shipping ('1' to tax shipping) and prices_include_tax
	//('1' when prices already include tax, so tax is part of the total rather
	//than added). The result's 'lines' give each line's share of the discount
	//and tax, in the order given.
	public static function calculate($subtotal_cents, array $settings, ?array $discount = null, ?array $shipping_rate = null, ?array $tax_rate = null, ?array $lines = null){
		$subtotal = max(0, (int)$subtotal_cents);
		//Something to ship: a free sample still pays postage, an empty cart doesn't
		$has_lines = $lines === null ? $subtotal > 0 : count($lines) > 0;
		if($lines === null){
			$lines = array(array('cents' => $subtotal, 'tax_class_id' => null));
		}
		$line_cents = array_map(function($line){ return max(0, (int)$line['cents']); }, array_values($lines));
		$exempt = array_map(function($line){ return !empty($line['exempt']); }, array_values($lines));
		//What discounts apply to: everything but gift cards
		$eligible_cents = array();
		foreach($line_cents as $i => $cents){
			$eligible_cents[$i] = $exempt[$i] ? 0 : $cents;
		}
		$eligible = min($subtotal, array_sum($eligible_cents));

		$discount_cents = 0;
		$free_shipping = false;
		if($discount !== null){
			if($discount['kind'] === 'percent'){
				//Basis points, rounded half up: 1500 = 15%
				$discount_cents = intdiv($eligible * (int)$discount['value'] + 5000, 10000);
			}elseif($discount['kind'] === 'fixed'){
				$discount_cents = (int)$discount['value'];
			}elseif($discount['kind'] === 'free_shipping'){
				$free_shipping = true;
			}
			$discount_cents = min($eligible, max(0, $discount_cents));
		}
		$goods = $subtotal - $discount_cents;
		$line_discounts = self::allocate($discount_cents, $eligible_cents);

		//A rate's free-over amount counts the discounted subtotal, without gift cards
		$shipping = 0;
		if($shipping_rate !== null && $has_lines && !$free_shipping){
			$shipping = PouchShipping::price($shipping_rate, $eligible - $discount_cents);
		}

		//Lines with the same rate are taxed together, then their tax is shared
		//out, so an order with one rate is taxed exactly as before classes existed
		$rates = $tax_rate !== null && array_key_exists('rate_bps', $tax_rate) ? array(0 => $tax_rate) : ($tax_rate ?? array());
		$standard = $rates[0] ?? null;
		$included = ($settings['prices_include_tax'] ?? '0') === '1';
		$groups = array();
		$line_rates = array();
		foreach(array_values($lines) as $i => $line){
			$class = (int)($line['tax_class_id'] ?? 0);
			$rate = $exempt[$i] ? null : (array_key_exists($class, $rates) ? $rates[$class] : $standard);
			$line_rates[$i] = $rate;
			$key = self::rateKey($rate);
			$groups[$key]['rate'] = $rate;
			$groups[$key]['parts'][$i] = $line_cents[$i] - $line_discounts[$i];
		}
		if(($settings['tax_shipping'] ?? '0') === '1' && $shipping > 0){
			$key = self::rateKey($standard);
			$groups[$key]['rate'] = $standard;
			$groups[$key]['parts']['shipping'] = $shipping;
		}

		$tax = 0;
		$line_taxes = array_fill(0, count($line_cents), 0);
		$charged = array();
		foreach($groups as $group){
			$bps = $group['rate'] !== null ? (int)$group['rate']['rate_bps'] : 0;
			$taxable = array_sum($group['parts']);
			if($included){
				//The tax inside a price: price × rate / (1 + rate), rounded half up
				$group_tax = intdiv($taxable * $bps + intdiv(10000 + $bps, 2), 10000 + $bps);
			}else{
				//Basis points: 825 = 8.25%, rounded half up to the cent
				$group_tax = intdiv($taxable * $bps + 5000, 10000);
			}
			$tax += $group_tax;
			if($group_tax > 0){
				$charged[self::rateKey($group['rate'])] = $group['rate'];
			}
			$shares = self::allocate($group_tax, array_values($group['parts']));
			foreach(array_keys($group['parts']) as $n => $part){
				if($part !== 'shipping'){
					$line_taxes[$part] = $shares[$n];
				}
			}
		}

		//One rate names the tax ("VAT (20%)"); several are just "Tax"
		$shown = count($charged) === 1 ? reset($charged) : (count($charged) === 0 ? $standard : null);
		$names = array_unique(array_map(function($r){ return $r['name']; }, $charged));
		$bps = $shown !== null ? (int)$shown['rate_bps'] : 0;
		$line_results = array();
		foreach($line_cents as $i => $cents){
			$line_results[] = array(
				'discount_cents' => $line_discounts[$i],
				'tax_cents' => $line_taxes[$i],
				'tax_rate_bps' => $line_rates[$i] !== null ? (int)$line_rates[$i]['rate_bps'] : 0,
			);
		}

		return array(
			'subtotal_cents' => $subtotal,
			'discount_cents' => $discount_cents,
			'shipping_cents' => $shipping,
			'shipping_rate_name' => $shipping_rate !== null ? $shipping_rate['name'] : null,
			'tax_cents' => $tax,
			'tax_name' => $tax > 0 ? ($shown !== null ? $shown['name'] : (count($names) === 1 ? reset($names) : 'Tax')) : ($shown !== null && $bps > 0 ? $shown['name'] : null),
			'tax_rate_bps' => $bps,
			'tax_included' => $included && $tax > 0 ? 1 : 0,
			'total_cents' => $goods + $shipping + ($included ? 0 : $tax),
			'lines' => $line_results,
		);
	}

	//Splits $total into parts in proportion to $weights, exactly: each part is
	//rounded down, then the cents left go to the largest remainders
	public static function allocate($total, array $weights){
		$total = (int)$total;
		$weights = array_map(function($w){ return max(0, (int)$w); }, array_values($weights));
		$sum = array_sum($weights);
		if($sum === 0 || $total === 0){
			return array_fill(0, count($weights), 0);
		}
		$parts = array();
		$remainders = array();
		foreach($weights as $i => $weight){
			$parts[$i] = intdiv($total * $weight, $sum);
			$remainders[$i] = ($total * $weight) % $sum;
		}
		arsort($remainders);
		$left = $total - array_sum($parts);
		foreach(array_keys($remainders) as $i){
			if($left <= 0){
				break;
			}
			$parts[$i]++;
			$left--;
		}
		return $parts;
	}

	private static function rateKey(?array $rate){
		return $rate === null ? 'none' : (int)$rate['rate_bps'].'|'.$rate['name'];
	}
}
?>
