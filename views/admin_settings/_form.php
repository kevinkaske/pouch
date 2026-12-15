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
<form method="post" action="<?php echo appUrl('/admin/settings/update'); ?>" enctype="multipart/form-data" novalidate style="max-width: 720px">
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
	<section class="card" aria-labelledby="logo-heading">
		<h2 id="logo-heading">Logo and tab icon</h2>
		<?php echo storeImageField($view_data['images']['store_logo'], 'store_logo', 'logo', 'Logo', 'Shown in place of your store name in the store header and in emails, up to 44 pixels tall. A PNG with a transparent background works best. Up to 5 MB.', $e); ?>
		<?php echo storeImageField($view_data['images']['store_logo_dark'], 'store_logo_dark', 'logo_dark', 'Logo for dark mode', 'Optional: shown instead of your logo when your store is dark (see Colors on the Theme page), such as a light version of a dark logo.', $e); ?>
		<?php echo storeImageField($view_data['images']['store_icon'], 'store_icon', 'icon', 'Tab icon', 'The small icon shown on your store\'s browser tabs and bookmarks, and on phone home screens. A simple square image works best, at least 180 by 180 pixels; other shapes are fitted inside a square. Up to 5 MB.', $e, 'icon'); ?>
	</section>
	<section class="card" aria-labelledby="money-heading">
		<h2 id="money-heading">Currency and weight</h2>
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
		<div class="field">
			<label for="field-weight_unit">Weight unit</label>
			<span class="hint">For product weights and weight-based shipping rates. Changing it converts what's shown; weights stay the same.</span>
			<select id="field-weight_unit" name="weight_unit"<?php echo fieldErrorAttrs($e, 'weight_unit'); ?>>
				<?php foreach(PouchWeight::UNITS as $code => $u){ ?>
					<option value="<?php echo h($code); ?>"<?php echo $f['weight_unit'] === $code ? ' selected' : ''; ?>><?php echo h($u['name']); ?></option>
				<?php } ?>
			</select>
			<?php echo fieldError($e, 'weight_unit'); ?>
		</div>
		<p class="muted">Shipping rates are set in <a href="<?php echo appUrl('/admin/shipping'); ?>">Shipping</a>, and tax rates in <a href="<?php echo appUrl('/admin/taxes'); ?>">Taxes</a>.</p>
	</section>
	<section class="card" aria-labelledby="payment-heading">
		<h2 id="payment-heading">Payment</h2>
		<fieldset class="field" id="field-payment_providers" tabindex="-1">
			<legend>Online payment</legend>
			<span class="hint">Checkout offers each one that's on, and the customer chooses. With none on, orders use manual payment: they're placed as “awaiting payment”, you collect payment your own way and mark them paid.</span>
			<?php echo fieldError($e, 'payment_providers'); ?>
			<?php $on = PouchPayments::ids($f['payment_providers']); ?>
			<?php foreach(PouchPayments::all($config) as $id){ $p = PouchPayments::provider($id, $config); $ready = isset($view_data['payment_providers'][$id]); $from_plugin = PouchPayments::pluginOf($id, $config); ?>
				<div class="check">
					<input id="field-payment_providers-<?php echo h($id); ?>" type="checkbox" name="payment_providers[]" value="<?php echo h($id); ?>"<?php echo $ready && in_array($id, $on, true) ? ' checked' : ''; ?><?php echo $ready ? '' : ' disabled'; ?>>
					<div>
					<label for="field-payment_providers-<?php echo h($id); ?>"><?php echo h($p->name()); ?></label>
					<?php if($ready){ ?>
						<span class="hint"><?php if($from_plugin !== null){ ?>From the <a href="<?php echo appUrl('/admin/plugins/'.$from_plugin); ?>"><?php echo h(PouchPlugins::manifest($from_plugin)['name'] ?? $from_plugin); ?></a> plugin. <?php } ?>Customers pay on <?php echo h($p->name()); ?>'s secure checkout page, and orders are marked paid automatically.<?php if(method_exists($p, 'testMode') && $p->testMode()){ ?> <strong>Test mode:</strong> no real money moves.<?php } ?> Webhook URL: <code><?php echo h(appUrl('/payments/webhook/'.$id)); ?></code></span>
					<?php }else{ ?>
						<?php if($from_plugin !== null){ ?>
							<span class="hint">Not set up. Fill in its settings under <a href="<?php echo appUrl('/admin/plugins/'.$from_plugin); ?>">Plugins</a>.</span>
						<?php }else{ ?>
							<span class="hint">Not set up. Add <?php echo $id === 'stripe' ? '<code>STRIPE_SECRET_KEY</code> and <code>STRIPE_WEBHOOK_SECRET</code>' : ($id === 'paypal' ? '<code>PAYPAL_CLIENT_ID</code>, <code>PAYPAL_CLIENT_SECRET</code> and <code>PAYPAL_WEBHOOK_ID</code>' : 'its keys'); ?> on the server (see the README).</span>
						<?php } ?>
					<?php } ?>
					</div>
				</div>
			<?php } ?>
		</fieldset>
		<div class="field">
			<label for="field-payment_instructions">Payment instructions</label>
			<span class="hint">For manual payment: shown at checkout, on the customer's order page and in the confirmation email.</span>
			<textarea id="field-payment_instructions" name="payment_instructions" rows="4"<?php echo fieldErrorAttrs($e, 'payment_instructions'); ?>><?php echo h($f['payment_instructions']); ?></textarea>
			<?php echo fieldError($e, 'payment_instructions'); ?>
		</div>
	</section>
	<section class="card" aria-labelledby="inventory-heading">
		<h2 id="inventory-heading">Inventory</h2>
		<?php echo $text('low_stock_threshold', 'Low stock at', 'Products and variants with this many or fewer left are listed on the dashboard.', 'number', ' min="0" max="9999" inputmode="numeric" style="max-width: 160px"'); ?>
		<div class="field check">
			<input id="field-low_stock_alerts" type="checkbox" name="low_stock_alerts" value="1"<?php echo $f['low_stock_alerts'] === '1' ? ' checked' : ''; ?>>
			<label for="field-low_stock_alerts">Email me when an order brings stock down to this level <span class="hint">Sent to the contact email, or to every admin if there isn't one.</span></label>
		</div>
	</section>
	<section class="card" aria-labelledby="downloads-heading">
		<h2 id="downloads-heading">Downloads</h2>
		<p class="hint">For digital products. Buyers get download links on their order page and in their email once they've paid.</p>
		<?php echo $text('download_limit', 'Downloads per file', 'How many times a buyer can download each file. 0 means no limit.', 'number', ' min="0" max="100" inputmode="numeric" style="max-width: 160px"'); ?>
		<?php echo $text('download_days', 'Links work for (days)', 'After payment. 0 means the links don\'t expire.', 'number', ' min="0" max="3650" inputmode="numeric" style="max-width: 160px"'); ?>
	</section>
	<section class="card" aria-labelledby="reminders-heading">
		<h2 id="reminders-heading">Cart reminders</h2>
		<div class="field check">
			<input id="field-cart_reminders" type="checkbox" name="cart_reminders" value="1"<?php echo $f['cart_reminders'] === '1' ? ' checked' : ''; ?>>
			<label for="field-cart_reminders">Email shoppers who start checking out but don't finish <span class="hint">One reminder, with a link back to their cart. Checkout tells shoppers about it, and every reminder has a link to stop them. Needs the <code>send_cart_reminders</code> job (see the README). Check your local rules on marketing emails first.</span></label>
		</div>
		<?php echo $text('cart_reminder_hours', 'Send the reminder after (hours)', 'How long after the shopper leaves checkout. Reminders aren\'t sent for checkouts over 3 days old.', 'number', ' min="1" max="48" inputmode="numeric" style="max-width: 160px"'); ?>
	</section>
	<section class="card" aria-labelledby="returns-heading">
		<h2 id="returns-heading">Returns</h2>
		<?php echo $text('return_window_days', 'Return window (days)', 'How long after an order ships (or is paid, if it isn\'t shipped) customers can ask for a return from their order page. 0 turns return requests off.', 'number', ' min="0" max="365" inputmode="numeric" style="max-width: 160px"'); ?>
		<div class="field">
			<label for="field-return_instructions">Return instructions</label>
			<span class="hint">Emailed to the customer when you approve a return, and shown on their order page.</span>
			<textarea id="field-return_instructions" class="short" name="return_instructions" rows="3"<?php echo fieldErrorAttrs($e, 'return_instructions'); ?>><?php echo h($f['return_instructions']); ?></textarea>
			<?php echo fieldError($e, 'return_instructions'); ?>
		</div>
	</section>
	<section class="card" aria-labelledby="reviews-heading">
		<h2 id="reviews-heading">Reviews</h2>
		<div class="field check">
			<input id="field-reviews_enabled" type="checkbox" name="reviews_enabled" value="1"<?php echo $f['reviews_enabled'] === '1' ? ' checked' : ''; ?>>
			<label for="field-reviews_enabled">Let customers review products they bought <span class="hint">From their order page once it's fulfilled. Reviews show on the product page after you approve them on the <a href="<?php echo appUrl('/admin/reviews'); ?>">Reviews</a> page.</span></label>
		</div>
		<div class="field check">
			<input id="field-review_requests" type="checkbox" name="review_requests" value="1"<?php echo $f['review_requests'] === '1' ? ' checked' : ''; ?>>
			<label for="field-review_requests">Email customers asking for a review <span class="hint">Once per order, with a link to review what they bought. Needs the <code>send_review_requests</code> job (see the README).</span></label>
		</div>
		<?php echo $text('review_request_days', 'Send the email after (days)', 'Days after the order is fulfilled, so it has time to arrive.', 'number', ' min="1" max="60" inputmode="numeric" style="max-width: 160px"'); ?>
	</section>
	<section class="card" aria-labelledby="look-heading">
		<h2 id="look-heading">Storefront look</h2>
		<p class="muted">The theme, accent color, homepage banner and footer are on the <a href="<?php echo appUrl('/admin/theme'); ?>">Theme</a> page.</p>
	</section>
	<button class="button" type="submit">Save settings</button>
</form>

<section class="card" id="email" aria-labelledby="email-heading" style="max-width: 720px; margin-top: 24px">
	<h2 id="email-heading">Email</h2>
	<?php if($view_data['mail_configured']){ ?>
		<p>Emails are sent from <strong><?php echo h($view_data['mail_from']); ?></strong>, with replies going to your contact email. Customers get order confirmations and shipping emails, and new orders are sent to <?php echo $application_data['settings']['contact_email'] !== '' ? h($application_data['settings']['contact_email']) : 'every admin'; ?>.</p>
	<?php }elseif($config['env'] === 'dev'){ ?>
		<p class="notice-box">Email isn't set up. While developing, emails are saved in <code>storage/mail/</code> instead of being sent. Set <code>MAIL_DSN</code> and <code>MAIL_FROM</code> in <code>.env</code> to send them.</p>
	<?php }else{ ?>
		<p class="notice-box"><strong>Email isn't set up</strong>, so customers aren't getting order emails. Set <code>MAIL_DSN</code> and <code>MAIL_FROM</code> on the server (see the README). Emails waiting to go out will be sent once it's set up, if the <code>send_email</code> job runs.</p>
	<?php } ?>
	<?php if($view_data['unsent_emails'] > 0){ ?>
		<p class="muted"><?php echo (int)$view_data['unsent_emails']; ?> <?php echo $view_data['unsent_emails'] === 1 ? 'email is' : 'emails are'; ?> waiting to be sent or retried.</p>
	<?php } ?>
	<form method="post" action="<?php echo appUrl('/admin/settings/test-email'); ?>">
		<?php echo csrfField(); ?>
		<button class="button button-secondary" type="submit">Send a test email to <?php echo h($application_data['admin']['email']); ?></button>
	</form>
</section>
