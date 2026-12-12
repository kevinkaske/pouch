<?php
//Sales over time as an SVG column chart, drawn from $view_data['series'].
//One series, so no legend: the heading says what's plotted. Each column has a
//hover and keyboard tooltip (scripts.js); the table below the chart has every value.
$points = $view_data['series'];
$grain = $view_data['range']['grain'];
$currency = $application_data['settings']['currency'];
$max = max(array_merge(array(0), array_column($points, 'sales_cents')));
$ticks = PouchReports::ticks($max);
$top_tick = end($ticks);

$width = 960; $height = 280;
$left = 72; $right = 8; $top = 12; $bottom = 32;
$plot_w = $width - $left - $right;
$plot_h = $height - $top - $bottom;
$n = max(1, count($points));
$slot = $plot_w / $n;
$bar = max(1, min(24, $slot - 2));
$y = function($cents) use ($top, $plot_h, $top_tick){
	return $top + $plot_h - ($cents / max(1, $top_tick)) * $plot_h;
};
//Axis amounts: whole units, compact once the axis reaches 10,000
$axis = function($cents) use ($currency, $top_tick){
	$symbol = PouchMoney::CURRENCIES[$currency]['symbol'] ?? '';
	$units = $cents / 100;
	if($top_tick >= 1000000){
		$k = $units / 1000;
		return $symbol.rtrim(rtrim(number_format($k, $k < 10 ? 1 : 0), '0'), '.').'K';
	}
	return $symbol.number_format($units, $units == floor($units) ? 0 : 2);
};
$label = function($key, $long = false) use ($grain){
	$d = new DateTimeImmutable($grain === 'month' ? $key.'-01' : $key);
	return $grain === 'month' ? $d->format($long ? 'F Y' : 'M') : $d->format($long ? 'D, M j, Y' : 'M j');
};
$every = $grain === 'month' ? 1 : (int)ceil($n / 7);
?>
<figure class="chart">
	<svg viewBox="0 0 <?php echo $width; ?> <?php echo $height; ?>" role="img" aria-labelledby="chart-heading" class="chart-svg">
		<?php foreach($ticks as $t){ $ty = round($y($t)) + 0.5; ?>
			<line class="chart-grid" x1="<?php echo $left; ?>" x2="<?php echo $width - $right; ?>" y1="<?php echo $ty; ?>" y2="<?php echo $ty; ?>"/>
			<text class="chart-axis" x="<?php echo $left - 10; ?>" y="<?php echo $ty + 4; ?>" text-anchor="end"><?php echo h($axis($t)); ?></text>
		<?php } ?>
		<?php foreach($points as $i => $p){
			$cx = $left + $slot * $i + $slot / 2;
			$h = $p['sales_cents'] > 0 ? max(1, $top + $plot_h - $y($p['sales_cents'])) : 0;
			$x0 = $cx - $bar / 2; $base = $top + $plot_h; $r = min(4, $bar / 2, $h);
			$money = PouchMoney::format($p['sales_cents'], $currency);
			$orders = $p['orders'].' '.($p['orders'] === 1 ? 'order' : 'orders');
		?>
			<g class="chart-slot" tabindex="0" data-tip-value="<?php echo h($money); ?>" data-tip-label="<?php echo h($label($p['key'], true).' · '.$orders); ?>" aria-label="<?php echo h($label($p['key'], true).': '.$money.' from '.$orders); ?>">
				<rect class="chart-hit" x="<?php echo round($left + $slot * $i, 2); ?>" y="<?php echo $top; ?>" width="<?php echo round($slot, 2); ?>" height="<?php echo $plot_h; ?>"/>
				<?php if($h > 0){ ?>
					<path class="chart-bar" d="M<?php echo round($x0, 2); ?> <?php echo $base; ?>V<?php echo round($base - $h + $r, 2); ?>Q<?php echo round($x0, 2); ?> <?php echo round($base - $h, 2); ?> <?php echo round($x0 + $r, 2); ?> <?php echo round($base - $h, 2); ?>H<?php echo round($x0 + $bar - $r, 2); ?>Q<?php echo round($x0 + $bar, 2); ?> <?php echo round($base - $h, 2); ?> <?php echo round($x0 + $bar, 2); ?> <?php echo round($base - $h + $r, 2); ?>V<?php echo $base; ?>Z"/>
				<?php } ?>
			</g>
			<?php if($i % $every === 0){ ?>
				<text class="chart-axis" x="<?php echo round($cx, 2); ?>" y="<?php echo $height - 10; ?>" text-anchor="middle"><?php echo h($label($p['key'])); ?></text>
			<?php } ?>
		<?php } ?>
		<line class="chart-baseline" x1="<?php echo $left; ?>" x2="<?php echo $width - $right; ?>" y1="<?php echo $top + $plot_h + 0.5; ?>" y2="<?php echo $top + $plot_h + 0.5; ?>"/>
	</svg>
	<div class="chart-tooltip" hidden><strong></strong><span></span></div>
	<details class="chart-table">
		<summary>Show as a table</summary>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col"><?php echo $grain === 'month' ? 'Month' : 'Date'; ?></th><th scope="col" class="num">Orders</th><th scope="col" class="num">Sales</th></tr></thead>
				<tbody>
					<?php foreach($points as $p){ ?>
						<tr><td><?php echo h($label($p['key'], true)); ?></td><td class="num"><?php echo (int)$p['orders']; ?></td><td class="num"><?php echo h(money($p['sales_cents'])); ?></td></tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</details>
</figure>
