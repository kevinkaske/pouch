<?php
$r = $view_data['range'];
$s = $view_data['summary'];
$prev = $view_data['previous'];
$compare = 'previous '.strtolower(str_replace('Last ', '', $r['label']));
//"▲ 12%" against the period before; arrows and signs, so not color alone
$delta = function($now, $before) use ($compare){
	$change = PouchReports::change($now, $before);
	if($change === null){
		return '<p class="stat-delta">No sales in the '.h($compare).'</p>';
	}
	$dir = $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat');
	$arrow = array('up' => '▲', 'down' => '▼', 'flat' => '■')[$dir];
	return '<p class="stat-delta stat-delta-'.$dir.'"><span aria-hidden="true">'.$arrow.'</span> '
		.($change > 0 ? '+' : '').$change.'% <span class="muted">vs '.h($compare).'</span></p>';
};
$to_display = (new DateTimeImmutable($r['to']))->modify('-1 day');
?>
<div class="page-header">
	<div>
		<h1>Reports</h1>
		<p class="muted"><?php echo h(formatDate($r['from'], false).' – '.formatDate($to_display->format('Y-m-d'), false)); ?></p>
	</div>
	<a class="button button-secondary" href="<?php echo appUrl('/admin/reports/export?period='.urlencode($r['period'])); ?>">Export CSV</a>
</div>
<form class="filters" method="get" action="<?php echo appUrl('/admin/reports'); ?>">
	<div class="field">
		<label for="period">Period</label>
		<select id="period" name="period" data-autosubmit>
			<?php foreach(PouchReports::PERIODS as $id => $p){ ?>
				<option value="<?php echo h($id); ?>"<?php echo $r['period'] === $id ? ' selected' : ''; ?>><?php echo h($p[0]); ?></option>
			<?php } ?>
		</select>
	</div>
	<noscript><button class="button button-secondary" type="submit">Show</button></noscript>
</form>

<dl class="stats">
	<div class="stat"><dt>Sales</dt><dd><?php echo h(money($s['sales_cents'])); ?></dd><?php echo $delta($s['sales_cents'], $prev['sales_cents']); ?></div>
	<div class="stat"><dt>Orders</dt><dd><?php echo number_format($s['orders']); ?></dd><?php echo $delta($s['orders'], $prev['orders']); ?></div>
	<div class="stat"><dt>Average order</dt><dd><?php echo h(money($s['average_cents'])); ?></dd><?php echo $delta($s['average_cents'], $prev['average_cents']); ?></div>
	<div class="stat"><dt>Items sold</dt><dd><?php echo number_format($s['units']); ?></dd><?php echo $delta($s['units'], $prev['units']); ?></div>
</dl>

<section class="card" aria-labelledby="chart-heading">
	<h2 id="chart-heading">Sales by <?php echo $r['grain'] === 'month' ? 'month' : 'day'; ?>, <?php echo h(strtolower($r['label'])); ?></h2>
	<p class="muted chart-caveat">Paid and fulfilled orders by the date they were placed. Sales are item totals after discounts, before shipping and tax.</p>
	<?php if($s['orders'] === 0){ ?>
		<div class="empty-state"><?php echo pouchIcon(); ?><p>No paid orders in this period yet.</p></div>
	<?php }else{ ?>
		<?php includePartial('admin_reports/_chart'); ?>
	<?php } ?>
</section>

<div class="grid-2 reports-grid">
	<section class="card card-flush" aria-labelledby="best-heading">
		<h2 id="best-heading" class="card-title">Best sellers</h2>
		<?php if(count($view_data['best_sellers']) === 0){ ?>
			<p class="muted card-body">Nothing sold in this period yet.</p>
		<?php }else{ ?>
			<div class="table-wrap">
				<table class="data">
					<thead><tr><th scope="col">Product</th><th scope="col" class="num">Sold</th><th scope="col" class="num">Sales</th></tr></thead>
					<tbody>
						<?php foreach($view_data['best_sellers'] as $b){ ?>
							<tr>
								<td>
									<?php if($b['product_id'] !== null){ ?><a href="<?php echo appUrl('/admin/products/edit/'.(int)$b['product_id']); ?>"><?php echo h($b['name']); ?></a><?php }else{ echo h($b['name']); } ?>
									<?php if($b['variant_name']){ ?><div class="muted"><?php echo h($b['variant_name']); ?></div><?php } ?>
								</td>
								<td class="num"><?php echo number_format($b['units']); ?></td>
								<td class="num"><?php echo h(money($b['sales_cents'])); ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
			<p class="muted card-body">Sales here are before order-level discounts.</p>
		<?php } ?>
	</section>
	<section class="card card-flush" aria-labelledby="breakdown-heading">
		<h2 id="breakdown-heading" class="card-title">Breakdown</h2>
		<div class="table-wrap">
			<table class="data">
				<tbody>
					<tr><th scope="row">Item totals</th><td class="num"><?php echo h(money($s['gross_cents'])); ?></td></tr>
					<tr><th scope="row">Discounts</th><td class="num"><?php echo $s['discount_cents'] > 0 ? '−'.h(money($s['discount_cents'])) : h(money(0)); ?></td></tr>
					<tr><th scope="row">Sales</th><td class="num"><strong><?php echo h(money($s['sales_cents'])); ?></strong></td></tr>
					<tr><th scope="row">Shipping</th><td class="num"><?php echo h(money($s['shipping_cents'])); ?></td></tr>
					<tr><th scope="row">Tax added</th><td class="num"><?php echo h(money($s['tax_added_cents'])); ?></td></tr>
					<tr><th scope="row">Total collected</th><td class="num"><strong><?php echo h(money($s['total_cents'])); ?></strong></td></tr>
					<?php if($s['tax_included_cents'] > 0){ ?><tr><th scope="row" class="muted">Tax included in prices</th><td class="num muted"><?php echo h(money($s['tax_included_cents'])); ?></td></tr><?php } ?>
					<?php if($s['refunds_cents'] > 0){ ?>
						<tr><th scope="row">Refunds made in this period</th><td class="num">−<?php echo h(money($s['refunds_cents'])); ?></td></tr>
						<tr><th scope="row">Collected after refunds</th><td class="num"><strong><?php echo h(money($s['kept_cents'])); ?></strong></td></tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</section>
</div>
