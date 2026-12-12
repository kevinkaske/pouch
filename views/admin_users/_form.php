<?php
$a = $view_data['admin_form'];
$e = $view_data['errors'];
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/admins'); ?>">Admins</a></p>
		<h1>Add an admin</h1>
	</div>
</div>
<form class="card" method="post" action="<?php echo appUrl('/admin/admins/create'); ?>" novalidate style="max-width: 640px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<p class="muted">They'll be able to manage the whole store. Pouch doesn't send email yet, so share the password with them yourself, privately, and ask them to change it after signing in.</p>
	<div class="field">
		<label for="field-name">Name</label>
		<input id="field-name" type="text" name="name" value="<?php echo h($a['name']); ?>" autocomplete="off" required<?php echo fieldErrorAttrs($e, 'name'); ?>>
		<?php echo fieldError($e, 'name'); ?>
	</div>
	<div class="field">
		<label for="field-email">Email</label>
		<input id="field-email" type="email" name="email" value="<?php echo h($a['email']); ?>" autocomplete="off" required<?php echo fieldErrorAttrs($e, 'email'); ?>>
		<?php echo fieldError($e, 'email'); ?>
	</div>
	<div class="field">
		<label for="field-password">Starting password</label>
		<span class="hint">At least 12 characters.</span>
		<input id="field-password" type="password" name="password" autocomplete="new-password" required minlength="12"<?php echo fieldErrorAttrs($e, 'password'); ?>>
		<?php echo fieldError($e, 'password'); ?>
	</div>
	<div class="actions">
		<button class="button" type="submit">Add admin</button>
		<a href="<?php echo appUrl('/admin/admins'); ?>">Cancel</a>
	</div>
</form>
