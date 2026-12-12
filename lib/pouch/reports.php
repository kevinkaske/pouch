<?php
//Sales reports. They count paid and fulfilled orders in the store's currency,
//by the date each order was placed. Orders awaiting payment and cancelled
//orders are left out. Sales means the item subtotal after discounts, before
//shipping and tax.
final class PouchReports{
	const COUNTED = array('paid', 'fulfilled');

	//Period choices: id => array(label, number of days or months, grain)
	const PERIODS = array(
		'7d' => array('Last 7 days', 7, 'day'),
		'30d' => array('Last 30 days', 30, 'day'),
		'90d' => array('Last 90 days', 90, 'day'),
		'12m' => array('Last 12 months', 12, 'month'),
	);
	const DEFAULT_PERIOD = '30d';

	//The dates a period covers, ending today: array('from' => 'Y-m-d' (first
	//day), 'to' => 'Y-m-d' (the day after the last), 'grain', 'label', and the
	//same-length period before it as 'previous_from' and 'previous_to')
	public static function range($period, $today = null){
		if(!isset(self::PERIODS[$period])){
			$period = self::DEFAULT_PERIOD;
		}
		list($label, $length, $grain) = self::PERIODS[$period];
		$today = new DateTimeImmutable($today ?? date('Y-m-d'));
		$to = $today->modify('+1 day');
		if($grain === 'month'){
			//Whole months, this one included
			$from = $today->modify('first day of this month')->modify('-'.($length - 1).' months');
			$previous_from = $from->modify('-'.$length.' months');
		}else{
			$from = $to->modify('-'.$length.' days');
			$previous_from = $from->modify('-'.$length.' days');
		}
		return array(
			'period' => $period, 'label' => $label, 'grain' => $grain,
			'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
			'previous_from' => $previous_from->format('Y-m-d'), 'previous_to' => $from->format('Y-m-d'),
		);
	}

	private static function counted($db, $from, $to, $currency, $alias = ''){
		$p = $alias === '' ? '' : $alias.'.';
		$db->where($p.'status', self::COUNTED, 'IN');
		$db->where($p.'currency', $currency);
		$db->where($p.'created_at', $from.' 00:00:00', '>=');
		$db->where($p.'created_at', $to.' 00:00:00', '<');
	}

	//Totals for orders placed from $from up to (not including) $to
	public static function summary($db, $from, $to, $currency){
		self::counted($db, $from, $to, $currency);
		$row = $db->getOne('orders', array(
			'COUNT(*) AS orders',
			'COALESCE(SUM(subtotal_cents), 0) AS gross_cents',
			'COALESCE(SUM(discount_cents), 0) AS discount_cents',
			'COALESCE(SUM(shipping_cents), 0) AS shipping_cents',
			'COALESCE(SUM(CASE WHEN tax_included = 1 THEN 0 ELSE tax_cents END), 0) AS tax_added_cents',
			'COALESCE(SUM(CASE WHEN tax_included = 1 THEN tax_cents ELSE 0 END), 0) AS tax_included_cents',
			'COALESCE(SUM(total_cents), 0) AS total_cents',
		));
		$summary = array_map('intval', $row);
		$summary['sales_cents'] = $summary['gross_cents'] - $summary['discount_cents'];
		$summary['average_cents'] = $summary['orders'] > 0 ? intdiv($summary['sales_cents'] + intdiv($summary['orders'], 2), $summary['orders']) : 0;

		$db->join('orders o', 'o.id = i.order_id');
		self::counted($db, $from, $to, $currency, 'o');
		$summary['units'] = (int)$db->getValue('order_items i', 'COALESCE(SUM(i.quantity), 0)');

		//Refunds made in the period, whenever their orders were placed
		$summary['refunds_cents'] = (int)$db->rawQueryValue('SELECT COALESCE(SUM(r.amount_cents), 0) FROM refunds r JOIN orders o ON o.id = r.order_id
			WHERE r.status IN (\'pending\', \'succeeded\') AND o.currency = ? AND r.created_at >= ? AND r.created_at < ? LIMIT 1',
			array($currency, $from.' 00:00:00', $to.' 00:00:00'));
		$summary['kept_cents'] = $summary['total_cents'] - $summary['refunds_cents'];
		return $summary;
	}

	//Sales and orders for every day (or month) in the range, zero-filled.
	//Each point: key ('2026-12-01' or '2026-12'), sales_cents, orders.
	public static function series($db, $from, $to, $grain, $currency){
		$format = $grain === 'month' ? '%Y-%m' : '%Y-%m-%d';
		self::counted($db, $from, $to, $currency);
		$db->groupBy('bucket');
		$rows = $db->get('orders', null, array(
			"DATE_FORMAT(created_at, '".$format."') AS bucket",
			'SUM(subtotal_cents - discount_cents) AS sales_cents',
			'COUNT(*) AS orders',
		));
		$found = array();
		foreach($rows as $row){
			$found[$row['bucket']] = $row;
		}
		$points = array();
		$step = $grain === 'month' ? '+1 month' : '+1 day';
		$end = new DateTimeImmutable($to);
		for($d = new DateTimeImmutable($from); $d < $end; $d = $d->modify($step)){
			$key = $d->format($grain === 'month' ? 'Y-m' : 'Y-m-d');
			$points[] = array(
				'key' => $key,
				'sales_cents' => (int)($found[$key]['sales_cents'] ?? 0),
				'orders' => (int)($found[$key]['orders'] ?? 0),
			);
		}
		return $points;
	}

	//The products (and variants) that sold the most units in the range
	public static function bestSellers($db, $from, $to, $currency, $limit = 10){
		$db->join('orders o', 'o.id = i.order_id');
		self::counted($db, $from, $to, $currency, 'o');
		$db->groupBy('i.product_id, i.variant_id, i.name, i.variant_name');
		$db->orderBy('units', 'desc');
		$db->orderBy('sales_cents', 'desc');
		$rows = $db->get('order_items i', (int)$limit, array(
			'i.product_id', 'i.variant_id', 'i.name', 'i.variant_name',
			'SUM(i.quantity) AS units', 'SUM(i.line_total_cents) AS sales_cents', 'COUNT(DISTINCT o.id) AS orders',
		));
		foreach($rows as $n => $row){
			foreach(array('units', 'sales_cents', 'orders') as $field){
				$rows[$n][$field] = (int)$row[$field];
			}
		}
		return $rows;
	}

	//Percent change from $before to $now, rounded, or null when there's nothing to compare
	public static function change($now, $before){
		if((int)$before === 0){
			return null;
		}
		return (int)round(((int)$now - (int)$before) * 100 / (int)$before);
	}

	//Up to 5 round axis ticks from 0 that cover $max, e.g. 0, 2500, 5000, 7500
	public static function ticks($max){
		$max = max(1, (int)$max);
		$raw = $max / 4;
		$magnitude = pow(10, floor(log10($raw)));
		foreach(array(1, 2, 2.5, 5, 10) as $m){
			$step = $m * $magnitude;
			if($step >= $raw){
				break;
			}
		}
		$step = (int)max(1, round($step));
		$ticks = array();
		for($t = 0; $t < $max + $step; $t += $step){
			$ticks[] = $t;
			if($t >= $max){
				break;
			}
		}
		return $ticks;
	}

	//Rows for the sales-by-day CSV
	public static function seriesRows(array $points){
		return array_map(function($p){
			return array($p['key'], $p['orders'], PouchMoney::toDecimalString($p['sales_cents']));
		}, $points);
	}
}
?>
