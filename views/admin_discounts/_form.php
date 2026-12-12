<?php
$d = $view_data['discount'];
$f = $view_data['fields'];
$e = $view_data['errors'];
$is_new = $d['id'] === null;
$action = $is_new ? appUrl('/admin/discounts/create') : appUrl('/admin/discounts/update/'.$d['id']);
$currency = $application_data['settings']['currency'];
$symbol = PouchMoney::CURRENCIES[$currency]['symbol'] ?? $currency;
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/discounts'); ?>">Discounts</a></p>
		<h1><?php echo $is_new ? 'New discount code' : h($d['code']); ?></h1>
	</div>
</div>
<form method="post" action="<?php echo h($action); ?>" novalidate style="max-width: 720px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<section class="card">
		<div class="field" style="max-width: 320px">
			<label for="field-code">Code</label>
			<span class="hint">What shoppers type in their cart. Letters and numbers, not case-sensitive.</span>
			<input id="field-code" type="text" name="code" value="<?php echo h($d['code']); ?>" required autocapitalize="characters" spellcheck="false" style="text-transform: uppercase"<?php echo fieldErrorAttrs($e, 'code'); ?>>
			<?php echo fieldError($e, 'code'); ?>
		</div>
		<fieldset class="field">
			<legend>Discount</legend>
			<?php echo fieldError($e, 'kind'); ?>
			<div class="check">
				<input id="field-kind" type="radio" name="kind" value="percent"<?php echo $d['kind'] === 'percent' ? ' checked' : ''; ?>>
				<div>
					<label for="field-kind">Percentage off the subtotal</label>
					<div class="input-suffix" style="max-width: 160px; margin-top: 8px">
						<input id="field-percent" type="text" inputmode="decimal" name="percent" value="<?php echo h($f['percent']); ?>" aria-label="Percentage"<?php echo fieldErrorAttrs($e, 'percent'); ?>><span aria-hidden="true">%</span>
					</div>
					<?php echo fieldError($e, 'percent'); ?>
				</div>
			</div>
			<div class="check">
				<input id="field-kind-fixed" type="radio" name="kind" value="fixed"<?php echo $d['kind'] === 'fixed' ? ' checked' : ''; ?>>
				<div>
					<label for="field-kind-fixed">Amount off the subtotal</label>
					<div class="input-prefix" style="max-width: 160px; margin-top: 8px">
						<span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-amount" type="text" inputmode="decimal" name="amount" value="<?php echo h($f['amount']); ?>" aria-label="Amount"<?php echo fieldErrorAttrs($e, 'amount'); ?>>
					</div>
					<?php echo fieldError($e, 'amount'); ?>
				</div>
			</div>
			<div class="check">
				<input id="field-kind-free_shipping" type="radio" name="kind" value="free_shipping"<?php echo $d['kind'] === 'free_shipping' ? ' checked' : ''; ?>>
				<label for="field-kind-free_shipping">Free shipping</label>
			</div>
		</fieldset>
	</section>
	<section class="card" aria-labelledby="limits-heading">
		<h2 id="limits-heading">Limits <span class="muted">(all optional)</span></h2>
		<div class="field-row">
			<div class="field">
				<label for="field-min_subtotal">Minimum subtotal</label>
				<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-min_subtotal" type="text" inputmode="decimal" name="min_subtotal" value="<?php echo h($f['min_subtotal']); ?>"<?php echo fieldErrorAttrs($e, 'min_subtotal'); ?>></div>
				<?php echo fieldError($e, 'min_subtotal'); ?>
			</div>
			<div class="field">
				<label for="field-usage_limit">Total uses</label>
				<span class="hint">Leave blank for no limit.</span>
				<input id="field-usage_limit" type="number" min="1" inputmode="numeric" name="usage_limit" value="<?php echo h($f['usage_limit']); ?>"<?php echo fieldErrorAttrs($e, 'usage_limit'); ?>>
				<?php echo fieldError($e, 'usage_limit'); ?>
			</div>
		</div>
		<div class="field-row">
			<div class="field">
				<label for="field-starts_on">Starts</label>
				<input id="field-starts_on" type="date" name="starts_on" value="<?php echo h($f['starts_on']); ?>"<?php echo fieldErrorAttrs($e, 'starts_on'); ?>>
				<?php echo fieldError($e, 'starts_on'); ?>
			</div>
			<div class="field">
				<label for="field-ends_on">Ends</label>
				<span class="hint">Works through the end of this day.</span>
				<input id="field-ends_on" type="date" name="ends_on" value="<?php echo h($f['ends_on']); ?>"<?php echo fieldErrorAttrs($e, 'ends_on'); ?>>
				<?php echo fieldError($e, 'ends_on'); ?>
			</div>
		</div>
		<div class="field check">
			<input id="field-once_per_customer" type="checkbox" name="once_per_customer" value="1"<?php echo $d['once_per_customer'] ? ' checked' : ''; ?>>
			<label for="field-once_per_customer">Once per customer <span class="hint">Checked by email address at checkout.</span></label>
		</div>
		<div class="field check">
			<input id="field-active" type="checkbox" name="active" value="1"<?php echo $d['active'] ? ' checked' : ''; ?>>
			<label for="field-active">Active <span class="hint">Turn this off to stop the code working without deleting it.</span></label>
		</div>
		<?php if(!$is_new){ ?><p class="muted">Used <?php echo (int)$d['used_count']; ?> <?php echo (int)$d['used_count'] === 1 ? 'time' : 'times'; ?>. Cancelled orders don't count.</p><?php } ?>
	</section>
	<div class="actions">
		<button class="button" type="submit"><?php echo $is_new ? 'Create discount code' : 'Save discount code'; ?></button>
		<a href="<?php echo appUrl('/admin/discounts'); ?>">Cancel</a>
	</div>
</form>
<?php if(!$is_new){ ?>
	<section class="card danger-zone" style="max-width: 720px; margin-top: 48px" aria-labelledby="delete-heading">
		<h2 id="delete-heading">Delete discount code</h2>
		<p class="muted">Orders that used it still show it.</p>
		<form method="post" action="<?php echo appUrl('/admin/discounts/delete/'.$d['id']); ?>" data-confirm="Delete <?php echo h($d['code']); ?>?">
			<?php echo csrfField(); ?>
			<button class="button button-danger" type="submit">Delete discount code</button>
		</form>
	</section>
<?php } ?>
