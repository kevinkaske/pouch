<?php
$f = $view_data['fields'];
$e = $view_data['errors'];
$text = function($name, $label, $hint = '', $type = 'text', $attrs = '') use ($f, $e){
	return '<div class="field"><label for="field-'.$name.'">'.h($label).'</label>'
		.($hint !== '' ? '<span class="hint">'.h($hint).'</span>' : '')
		.'<input id="field-'.$name.'" type="'.$type.'" name="'.$name.'" value="'.h($f[$name]).'"'.$attrs.fieldErrorAttrs($e, $name).'>'
		.fieldError($e, $name).'</div>';
};
?>
<div class="page-header"><h1>Settings</h1></div>
<form method="post" action="<?php echo appUrl('/admin/settings/update'); ?>" novalidate style="max-width: 720px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<section class="card" aria-labelledby="store-heading">
		<h2 id="store-heading">Store</h2>
		<?php echo $text('store_name', 'Store name'); ?>
		<?php echo $text('store_tagline', 'Tagline', 'Shown on your store\'s home page. Optional.'); ?>
		<div class="field">
			<label for="field-store_description">Store description</label>
			<span class="hint">A sentence or two about your store, shown by search engines and when your store's link is shared. Optional.</span>
			<textarea id="field-store_description" class="short" name="store_description" rows="2"<?php echo fieldErrorAttrs($e, 'store_description'); ?>><?php echo h($f['store_description']); ?></textarea>
			<?php echo fieldError($e, 'store_description'); ?>
		</div>
		<?php echo $text('contact_email', 'Contact email', 'Shown in your store\'s footer. Optional.', 'email'); ?>
	</section>
	<section class="card" aria-labelledby="money-heading">
		<h2 id="money-heading">Currency, shipping and tax</h2>
		<div class="field">
			<label for="field-currency">Currency</label>
			<span class="hint">Changing it doesn't convert existing prices or orders.</span>
			<select id="field-currency" name="currency"<?php echo fieldErrorAttrs($e, 'currency'); ?>>
				<?php foreach(PouchMoney::CURRENCIES as $code => $c){ ?>
					<option value="<?php echo h($code); ?>"<?php echo $f['currency'] === $code ? ' selected' : ''; ?>><?php echo h($code.' — '.$c['name']); ?></option>
				<?php } ?>
			</select>
			<?php echo fieldError($e, 'currency'); ?>
		</div>
		<div class="field-row">
			<?php echo $text('shipping_flat', 'Flat shipping rate', 'Per order. 0 for free shipping.', 'text', ' inputmode="decimal"'); ?>
			<?php echo $text('free_shipping_over', 'Free shipping over', 'Optional order subtotal.', 'text', ' inputmode="decimal"'); ?>
			<?php echo $text('tax_rate', 'Tax rate (%)', 'Applied to the subtotal.', 'text', ' inputmode="decimal"'); ?>
		</div>
	</section>
	<section class="card" aria-labelledby="payment-heading">
		<h2 id="payment-heading">Payment</h2>
		<p class="muted">Pouch doesn't take card payments yet. Orders are placed as “awaiting payment” and you mark them paid yourself.</p>
		<div class="field">
			<label for="field-payment_instructions">Payment instructions</label>
			<span class="hint">Shown at checkout and on the customer's order page.</span>
			<textarea id="field-payment_instructions" name="payment_instructions" rows="4"<?php echo fieldErrorAttrs($e, 'payment_instructions'); ?>><?php echo h($f['payment_instructions']); ?></textarea>
			<?php echo fieldError($e, 'payment_instructions'); ?>
		</div>
	</section>
	<section class="card" aria-labelledby="look-heading">
		<h2 id="look-heading">Storefront look</h2>
		<?php echo $text('store_accent', 'Accent color', 'Used for buttons and links in your store. Must be dark enough for white text.', 'text', ' pattern="#[0-9A-Fa-f]{6}" maxlength="7" style="max-width: 160px"'); ?>
		<div class="field check">
			<input id="field-show_powered_by" type="checkbox" name="show_powered_by" value="1"<?php echo $f['show_powered_by'] === '1' ? ' checked' : ''; ?>>
			<label for="field-show_powered_by">Show “Powered by Pouch” in the store footer</label>
		</div>
	</section>
	<button class="button" type="submit">Save settings</button>
</form>
