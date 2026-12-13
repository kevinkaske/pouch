<?php
$f = $view_data['fields'];
$e = $view_data['errors'];
$currency = $application_data['settings']['currency'];
$symbol = PouchMoney::CURRENCIES[$currency]['symbol'] ?? $currency;
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/gift-cards'); ?>">Gift cards</a></p>
		<h1>Issue a gift card</h1>
	</div>
</div>
<form method="post" action="<?php echo appUrl('/admin/gift-cards/create'); ?>" novalidate style="max-width: 720px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<section class="card">
		<div class="field">
			<label for="field-amount">Amount</label>
			<div class="input-prefix" style="max-width: 200px"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-amount" type="text" inputmode="decimal" name="amount" value="<?php echo h($f['amount']); ?>"<?php echo fieldErrorAttrs($e, 'amount'); ?>></div>
			<?php echo fieldError($e, 'amount'); ?>
		</div>
		<div class="field">
			<label for="field-email">Customer's email <span class="muted">(optional)</span></label>
			<span class="hint" id="email-hint">Who the card is for. Leave it blank to give the code out yourself.</span>
			<input id="field-email" type="email" name="email" value="<?php echo h($f['email']); ?>" autocomplete="off" aria-describedby="email-hint<?php echo isset($e['email']) ? ' email-error' : ''; ?>"<?php echo isset($e['email']) ? ' aria-invalid="true"' : ''; ?>>
			<?php echo fieldError($e, 'email'); ?>
		</div>
		<div class="field check">
			<input id="field-send" type="checkbox" name="send" value="1"<?php echo $f['send'] ? ' checked' : ''; ?>>
			<label for="field-send">Email the card and its code to the customer</label>
		</div>
		<div class="field">
			<label for="field-note">Message <span class="muted">(optional)</span></label>
			<span class="hint">Included in the email, and kept with the card.</span>
			<textarea id="field-note" class="short" name="note" rows="2" maxlength="255"<?php echo fieldErrorAttrs($e, 'note'); ?>><?php echo h($f['note']); ?></textarea>
			<?php echo fieldError($e, 'note'); ?>
		</div>
	</section>
	<p class="muted">The code is shown once, on the next page. Pouch keeps only its last four characters, so copy it if you're giving it out yourself.</p>
	<div class="actions">
		<button class="button" type="submit">Issue gift card</button>
		<a class="button button-secondary" href="<?php echo appUrl('/admin/gift-cards'); ?>">Cancel</a>
	</div>
</form>
