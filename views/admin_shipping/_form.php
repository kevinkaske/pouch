<?php
$z = $view_data['zone'];
$e = $view_data['errors'];
$is_new = $z['id'] === null;
$action = $is_new ? appUrl('/admin/shipping/create') : appUrl('/admin/shipping/update/'.$z['id']);
$currency = $application_data['settings']['currency'];
$symbol = PouchMoney::CURRENCIES[$currency]['symbol'] ?? $currency;
$unit = PouchWeight::unit($application_data['settings']['weight_unit']);
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/shipping'); ?>">Shipping</a></p>
		<h1><?php echo $is_new ? 'New shipping zone' : h($z['name']); ?></h1>
	</div>
</div>
<form method="post" action="<?php echo h($action); ?>" novalidate style="max-width: 820px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<section class="card">
		<div class="field" style="max-width: 360px">
			<label for="field-name">Zone name</label>
			<span class="hint">For you, such as Domestic or Europe. Shoppers don't see it.</span>
			<input id="field-name" type="text" name="name" value="<?php echo h($z['name']); ?>" required<?php echo fieldErrorAttrs($e, 'name'); ?>>
			<?php echo fieldError($e, 'name'); ?>
		</div>
		<div class="field">
			<label for="field-places">Places</label>
			<span class="hint">Countries, US states, Canadian provinces or Australian states, separated by commas. For example: United States, Canada. Use "Everywhere else" for places no other zone covers.</span>
			<textarea id="field-places" class="short" name="places" rows="3" required<?php echo fieldErrorAttrs($e, 'places'); ?>><?php echo h($view_data['places']); ?></textarea>
			<?php echo fieldError($e, 'places'); ?>
		</div>
	</section>
	<section class="card" aria-labelledby="rates-heading">
		<h2 id="rates-heading">Rates</h2>
		<p class="muted">Shoppers in this zone choose one of these at checkout. Leave a row blank to remove it.</p>
		<div class="table-wrap">
			<table class="data rate-table shipping-rate-table">
				<thead><tr><th scope="col">Name <span class="muted">(shown to shoppers)</span></th><th scope="col">Price</th><th scope="col">Free on orders over <span class="muted">(optional)</span></th><th scope="col">Order weight <span class="muted">(optional)</span></th></tr></thead>
				<tbody>
					<?php foreach($view_data['rates'] as $n => $rate){ $label = $rate['name'] !== '' ? $rate['name'] : 'new rate'; ?>
						<tr>
							<td>
								<input type="hidden" name="rates[<?php echo $n; ?>][id]" value="<?php echo h($rate['id']); ?>">
								<input id="field-rates_<?php echo $n; ?>_name" type="text" name="rates[<?php echo $n; ?>][name]" value="<?php echo h($rate['name']); ?>" aria-label="Name of rate <?php echo $n + 1; ?>" placeholder="<?php echo array('Standard', 'Express')[$n] ?? ''; ?>"<?php echo fieldErrorAttrs($e, 'rates_'.$n.'_name'); ?>>
								<?php echo fieldError($e, 'rates_'.$n.'_name'); ?>
							</td>
							<td>
								<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-rates_<?php echo $n; ?>_price" type="text" inputmode="decimal" name="rates[<?php echo $n; ?>][price]" value="<?php echo h($rate['price']); ?>" aria-label="Price of <?php echo h($label); ?>"<?php echo fieldErrorAttrs($e, 'rates_'.$n.'_price'); ?>></div>
								<?php echo fieldError($e, 'rates_'.$n.'_price'); ?>
							</td>
							<td>
								<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-rates_<?php echo $n; ?>_free_over" type="text" inputmode="decimal" name="rates[<?php echo $n; ?>][free_over]" value="<?php echo h($rate['free_over']); ?>" aria-label="Free on orders over, for <?php echo h($label); ?>"<?php echo fieldErrorAttrs($e, 'rates_'.$n.'_free_over'); ?>></div>
								<?php echo fieldError($e, 'rates_'.$n.'_free_over'); ?>
							</td>
							<td>
								<div class="weight-range">
									<div class="input-suffix"><input id="field-rates_<?php echo $n; ?>_min_weight" type="text" inputmode="decimal" name="rates[<?php echo $n; ?>][min_weight]" value="<?php echo h($rate['min_weight']); ?>" aria-label="Lowest order weight for <?php echo h($label); ?>, in <?php echo h($unit); ?>" placeholder="From"<?php echo fieldErrorAttrs($e, 'rates_'.$n.'_min_weight'); ?>><span aria-hidden="true"><?php echo h($unit); ?></span></div>
									<span aria-hidden="true">–</span>
									<div class="input-suffix"><input id="field-rates_<?php echo $n; ?>_max_weight" type="text" inputmode="decimal" name="rates[<?php echo $n; ?>][max_weight]" value="<?php echo h($rate['max_weight']); ?>" aria-label="Highest order weight for <?php echo h($label); ?>, in <?php echo h($unit); ?>" placeholder="To"<?php echo fieldErrorAttrs($e, 'rates_'.$n.'_max_weight'); ?>><span aria-hidden="true"><?php echo h($unit); ?></span></div>
								</div>
								<?php echo fieldError($e, 'rates_'.$n.'_min_weight'); ?>
								<?php echo fieldError($e, 'rates_'.$n.'_max_weight'); ?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
		<p class="muted">The free-shipping amount counts the order after discounts. A rate with an order weight is only offered for orders from that weight up to and including the highest; leave both blank for any weight. Set product weights on each product (the unit is in <a href="<?php echo appUrl('/admin/settings'); ?>">Settings</a>). Need more rows? Save, and more appear.</p>
	</section>
	<div class="actions">
		<button class="button" type="submit"><?php echo $is_new ? 'Create zone' : 'Save zone'; ?></button>
		<a href="<?php echo appUrl('/admin/shipping'); ?>">Cancel</a>
	</div>
</form>
<?php if(!$is_new){ ?>
	<section class="card danger-zone" style="max-width: 820px; margin-top: 48px" aria-labelledby="delete-heading">
		<h2 id="delete-heading">Delete zone</h2>
		<p class="muted">Shoppers in its places can't check out until another zone covers them. Past orders keep their shipping details.</p>
		<form method="post" action="<?php echo appUrl('/admin/shipping/delete/'.$z['id']); ?>" data-confirm="Delete the <?php echo h($z['name']); ?> zone?">
			<?php echo csrfField(); ?>
			<button class="button button-danger" type="submit">Delete zone</button>
		</form>
	</section>
<?php } ?>
