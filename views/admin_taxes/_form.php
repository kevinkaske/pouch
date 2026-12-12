<?php $e = $view_data['errors']; ?>
<div class="page-header"><h1>Taxes</h1></div>
<p class="muted page-intro">Pouch charges the most specific rate for the shopper's address: a state or province rate, then a country rate, then "Everywhere else". Places without a rate pay no tax. Enter combined rates (for example state and local together). Pouch works out the tax you set; check with an accountant what you need to collect.</p>
<form method="post" action="<?php echo appUrl('/admin/taxes/update'); ?>" novalidate style="max-width: 820px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<section class="card" aria-labelledby="rates-heading">
		<h2 id="rates-heading">Tax rates</h2>
		<p class="muted">Leave a row blank to remove it. Need more rows? Save, and more appear.</p>
		<div class="table-wrap">
			<table class="data rate-table">
				<thead><tr><th scope="col">Place</th><th scope="col">Name <span class="muted">(shown to shoppers)</span></th><th scope="col">Rate</th></tr></thead>
				<tbody>
					<?php foreach($view_data['rows'] as $n => $row){ ?>
						<tr>
							<td>
								<input id="field-tax_<?php echo $n; ?>_place" type="text" name="taxes[<?php echo $n; ?>][place]" value="<?php echo h($row['place']); ?>" list="tax-places" aria-label="Place for rate <?php echo $n + 1; ?>" placeholder="<?php echo $n === 0 ? 'California' : ''; ?>"<?php echo fieldErrorAttrs($e, 'tax_'.$n.'_place'); ?>>
								<?php echo fieldError($e, 'tax_'.$n.'_place'); ?>
							</td>
							<td>
								<input id="field-tax_<?php echo $n; ?>_name" type="text" name="taxes[<?php echo $n; ?>][name]" value="<?php echo h($row['name']); ?>" aria-label="Name for rate <?php echo $n + 1; ?>" placeholder="<?php echo $n === 0 ? 'Sales tax' : ''; ?>"<?php echo fieldErrorAttrs($e, 'tax_'.$n.'_name'); ?>>
								<?php echo fieldError($e, 'tax_'.$n.'_name'); ?>
							</td>
							<td>
								<div class="input-suffix"><input id="field-tax_<?php echo $n; ?>_rate" type="text" inputmode="decimal" name="taxes[<?php echo $n; ?>][rate]" value="<?php echo h($row['rate']); ?>" aria-label="Rate for rate <?php echo $n + 1; ?>, in percent"<?php echo fieldErrorAttrs($e, 'tax_'.$n.'_rate'); ?>><span aria-hidden="true">%</span></div>
								<?php echo fieldError($e, 'tax_'.$n.'_rate'); ?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
		<datalist id="tax-places">
			<option value="Everywhere else">
			<?php foreach(PouchCountries::LIST as $name){ ?><option value="<?php echo h($name); ?>"><?php } ?>
			<?php foreach(PouchRegions::LIST as $country => $regions){ foreach($regions as $code => $name){ ?><option value="<?php echo h($name.' ('.$country.')'); ?>"><?php } } ?>
		</datalist>
	</section>
	<section class="card" aria-labelledby="options-heading">
		<h2 id="options-heading">Options</h2>
		<div class="field check">
			<input id="field-prices_include_tax" type="checkbox" name="prices_include_tax" value="1"<?php echo $view_data['prices_include_tax'] === '1' ? ' checked' : ''; ?>>
			<label for="field-prices_include_tax">My prices include tax <span class="hint">Common for VAT and GST. Checkout shows the tax inside the total instead of adding it.</span></label>
		</div>
		<div class="field check">
			<input id="field-tax_shipping" type="checkbox" name="tax_shipping" value="1"<?php echo $view_data['tax_shipping'] === '1' ? ' checked' : ''; ?>>
			<label for="field-tax_shipping">Charge tax on shipping</label>
		</div>
	</section>
	<div class="actions">
		<button class="button" type="submit">Save taxes</button>
	</div>
</form>
