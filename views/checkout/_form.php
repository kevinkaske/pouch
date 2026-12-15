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
	<form method="post" action="<?php echo appUrl('/checkout/place'); ?>" novalidate id="checkout-form" data-quote-url="<?php echo h(appUrl('/checkout/quote')); ?>"<?php echo $view_data['cart_reminders'] ? ' data-remember-url="'.h(appUrl('/checkout/remember')).'"' : ''; ?>>
		<?php echo csrfField(); ?>
		<?php echo errorSummary($e); ?>
		<?php $account = $application_data['customer']; ?>
		<?php if($account === null){ ?>
			<p class="checkout-account muted">Have an account? <a href="<?php echo appUrl('/account/sign-in?return=checkout'); ?>">Sign in</a> to use your saved address. Or check out as a guest.</p>
		<?php }else{ ?>
			<p class="checkout-account muted">Signed in as <?php echo h($account['email']); ?>. This order will show in <a href="<?php echo appUrl('/account'); ?>">your account</a>.</p>
		<?php } ?>
		<fieldset>
			<legend>Contact</legend>
			<?php echo $field('email', 'Email', 'email', 'email'); ?>
			<?php if($view_data['cart_reminders']){ ?><p class="stock-note" id="cart-reminder-note">If you don't finish checking out, we may email you one reminder about your cart.</p><?php } ?>
			<?php echo $field('phone', 'Phone', 'tel', 'tel', true); ?>
		</fieldset>
		<?php $ships = $view_data['needs_shipping'] ?? true; ?>
		<fieldset>
			<legend><?php echo $ships ? 'Shipping address' : 'Your details'; ?></legend>
			<?php if(!$ships){ ?><p class="stock-note">Nothing in your cart needs shipping, so there's no address to give. Your country is kept with your order for tax.</p><?php } ?>
			<div class="field">
				<label for="field-country">Country</label>
				<select id="field-country" name="country" autocomplete="country"<?php echo fieldErrorAttrs($e, 'country'); ?>>
					<?php foreach(PouchCountries::LIST as $code => $name){ ?>
						<option value="<?php echo h($code); ?>"<?php echo $c['country'] === $code ? ' selected' : ''; ?>><?php echo h($name); ?></option>
					<?php } ?>
				</select>
				<?php echo fieldError($e, 'country'); ?>
			</div>
			<?php echo $field('customer_name', 'Full name', 'text', 'name'); ?>
			<?php if($ships){ ?>
				<?php echo $field('address_line1', 'Address', 'text', 'address-line1'); ?>
				<?php echo $field('address_line2', 'Apartment, suite, etc.', 'text', 'address-line2', true); ?>
			<?php } ?>
			<div class="field-row">
				<?php if($ships){ echo $field('city', 'City', 'text', 'address-level2'); } ?>
				<?php $region_list = PouchRegions::LIST[$c['country']] ?? null; ?>
				<div class="field" id="region-field">
					<label for="field-region"><span id="region-label"><?php echo h(PouchRegions::label($c['country'])); ?></span><?php if($region_list === null){ ?> <span class="muted" id="region-optional">(optional)</span><?php } ?></label>
					<?php if(!$ships){ ?><span class="hint">Kept with your order for tax. Nothing is shipped.</span><?php } ?>
					<?php if($region_list !== null){ ?>
						<select id="field-region" name="region" autocomplete="address-level1" required<?php echo fieldErrorAttrs($e, 'region'); ?>>
							<option value="">Choose…</option>
							<?php foreach($region_list as $code => $name){ ?>
								<option value="<?php echo h($code); ?>"<?php echo $c['region'] === $code ? ' selected' : ''; ?>><?php echo h($name); ?></option>
							<?php } ?>
						</select>
					<?php }else{ ?>
						<input id="field-region" type="text" name="region" value="<?php echo h($c['region']); ?>" autocomplete="address-level1"<?php echo fieldErrorAttrs($e, 'region'); ?>>
					<?php } ?>
					<?php echo fieldError($e, 'region'); ?>
				</div>
				<?php if($ships){ echo $field('postal_code', 'Postal code', 'text', 'postal-code'); } ?>
			</div>
		</fieldset>
		<?php if($account !== null && $ships){ ?>
			<div class="field check">
				<input id="field-save_address" type="checkbox" name="save_address" value="1"<?php echo $view_data['save_address'] ? ' checked' : ''; ?>>
				<label for="field-save_address">Save this address to my account</label>
			</div>
		<?php } ?>
		<?php storePartial('checkout/_shipping'); ?>
		<fieldset>
			<legend>Anything else?</legend>
			<div class="field">
				<label for="field-notes">Order notes <span class="muted">(optional)</span></label>
				<textarea id="field-notes" name="notes" rows="3"<?php echo fieldErrorAttrs($e, 'notes'); ?>><?php echo h($c['notes']); ?></textarea>
				<?php echo fieldError($e, 'notes'); ?>
			</div>
		</fieldset>
		<?php if(count($view_data['pay_options']) > 1){ ?>
			<fieldset class="shipping-options payment-options">
				<legend>Payment</legend>
				<?php foreach($view_data['pay_options'] as $id => $provider){ ?>
					<label class="rate-option">
						<input type="radio" name="payment_provider" value="<?php echo h($id); ?>"<?php echo $view_data['pay_choice'] === $id ? ' checked' : ''; ?>>
						<span class="rate-name"><?php echo h($provider->name()); ?>
							<span class="hint"><?php echo h(PouchPayments::hint($provider)); ?></span>
						</span>
					</label>
				<?php } ?>
				<p class="muted">You'll pay on the next page. Your card details never reach this store.</p>
			</fieldset>
			<button class="button" type="submit">Continue to payment</button>
		<?php }elseif(count($view_data['pay_options']) === 1){ ?>
			<div class="notice-box">
				<strong>Payment</strong>
				<p>You'll pay securely with <?php echo h(reset($view_data['pay_options'])->name()); ?> on the next page. Your card details never reach this store.</p>
			</div>
			<button class="button" type="submit">Continue to payment</button>
		<?php }elseif(!empty($view_data['gift_card']) && $view_data['totals']['due_cents'] === 0){ ?>
			<div class="notice-box">
				<strong>Payment</strong>
				<p>Your gift card pays for the whole order.</p>
			</div>
			<button class="button" type="submit">Place order</button>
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
				<tr><td><?php echo h($line['product']['name']); ?><?php if($line['variant_name']){ ?> <span class="variant-name"><?php echo h($line['variant_name']); ?></span><?php } ?> × <?php echo (int)$line['quantity']; ?><?php if(!empty($line['gift'])){ ?><span class="gift-for"><?php echo h(PouchGiftCardSales::describe($line['gift'])); ?></span><?php } ?></td><td><?php echo h(money($line['line_total_cents'])); ?></td></tr>
			<?php } ?>
		</table>
		<hr>
		<?php storePartial('cart/_summary'); ?>
		<script type="application/json" id="checkout-regions"><?php echo json_encode(array('lists' => PouchRegions::LIST, 'labels' => PouchRegions::LABELS), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
		<p><a href="<?php echo appUrl('/cart'); ?>">Edit cart</a></p>
	</aside>
</div>
