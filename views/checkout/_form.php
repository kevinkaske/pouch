<?php
$c = $view_data['customer'];
$e = $view_data['errors'];
$field = function($name, $label, $type = 'text', $autocomplete = '', $optional = false) use ($c, $e){
	$html = '<div class="field"><label for="field-'.h($name).'">'.h($label).($optional ? ' <span class="muted">(optional)</span>' : '').'</label>';
	$html .= '<input id="field-'.h($name).'" type="'.h($type).'" name="'.h($name).'" value="'.h($c[$name]).'"'
		.($autocomplete !== '' ? ' autocomplete="'.h($autocomplete).'"' : '').($optional ? '' : ' required').fieldErrorAttrs($e, $name).'>';
	return $html.fieldError($e, $name).'</div>';
};
?>
<h1>Checkout</h1>
<div class="checkout">
	<form method="post" action="<?php echo appUrl('/checkout/place'); ?>" novalidate>
		<?php echo csrfField(); ?>
		<?php echo errorSummary($e); ?>
		<fieldset>
			<legend>Contact</legend>
			<?php echo $field('email', 'Email', 'email', 'email'); ?>
			<?php echo $field('phone', 'Phone', 'tel', 'tel', true); ?>
		</fieldset>
		<fieldset>
			<legend>Shipping address</legend>
			<?php echo $field('customer_name', 'Full name', 'text', 'name'); ?>
			<?php echo $field('address_line1', 'Address', 'text', 'address-line1'); ?>
			<?php echo $field('address_line2', 'Apartment, suite, etc.', 'text', 'address-line2', true); ?>
			<div class="field-row">
				<?php echo $field('city', 'City', 'text', 'address-level2'); ?>
				<?php echo $field('region', 'State / province / region', 'text', 'address-level1', true); ?>
				<?php echo $field('postal_code', 'Postal code', 'text', 'postal-code'); ?>
			</div>
			<div class="field">
				<label for="field-country">Country</label>
				<select id="field-country" name="country" autocomplete="country"<?php echo fieldErrorAttrs($e, 'country'); ?>>
					<?php foreach(PouchCountries::LIST as $code => $name){ ?>
						<option value="<?php echo h($code); ?>"<?php echo $c['country'] === $code ? ' selected' : ''; ?>><?php echo h($name); ?></option>
					<?php } ?>
				</select>
				<?php echo fieldError($e, 'country'); ?>
			</div>
		</fieldset>
		<fieldset>
			<legend>Anything else?</legend>
			<div class="field">
				<label for="field-notes">Order notes <span class="muted">(optional)</span></label>
				<textarea id="field-notes" name="notes" rows="3"<?php echo fieldErrorAttrs($e, 'notes'); ?>><?php echo h($c['notes']); ?></textarea>
				<?php echo fieldError($e, 'notes'); ?>
			</div>
		</fieldset>
		<?php if($view_data['pay_online'] !== null){ ?>
			<div class="notice-box">
				<strong>Payment</strong>
				<p>You'll pay securely with <?php echo h($view_data['pay_online']); ?> on the next page. Your card details never reach this store.</p>
			</div>
			<button class="button" type="submit">Continue to payment</button>
		<?php }else{ ?>
			<div class="notice-box">
				<strong>Payment</strong>
				<?php echo paragraphs($application_data['settings']['payment_instructions']); ?>
			</div>
			<button class="button" type="submit">Place order</button>
		<?php } ?>
	</form>

	<aside class="summary" aria-label="Order summary">
		<h2>Summary</h2>
		<table>
			<?php foreach($view_data['lines'] as $line){ ?>
				<tr><td><?php echo h($line['product']['name']); ?><?php if($line['variant_name']){ ?> <span class="variant-name"><?php echo h($line['variant_name']); ?></span><?php } ?> × <?php echo (int)$line['quantity']; ?></td><td><?php echo h(money($line['line_total_cents'])); ?></td></tr>
			<?php } ?>
		</table>
		<hr>
		<?php includePartial('cart/_summary'); ?>
		<p><a href="<?php echo appUrl('/cart'); ?>">Edit cart</a></p>
	</aside>
</div>
