<?php $e = $view_data['errors']; ?>
<h1>Choose a new password</h1>
<form method="post" action="<?php echo appUrl('/admin/reset-password/update/'.$view_data['token']); ?>" novalidate>
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<div class="field">
		<label for="field-new_password">New password</label>
		<span class="hint">At least 12 characters.</span>
		<input id="field-new_password" type="password" name="new_password" autocomplete="new-password" required minlength="12"<?php echo fieldErrorAttrs($e, 'new_password'); ?>>
		<?php echo fieldError($e, 'new_password'); ?>
	</div>
	<div class="field">
		<label for="field-confirm_password">Confirm new password</label>
		<input id="field-confirm_password" type="password" name="confirm_password" autocomplete="new-password" required<?php echo fieldErrorAttrs($e, 'confirm_password'); ?>>
		<?php echo fieldError($e, 'confirm_password'); ?>
	</div>
	<button class="button" type="submit">Save new password</button>
</form>
