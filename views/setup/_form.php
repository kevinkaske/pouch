<?php
$f = $view_data['form'];
$e = $view_data['errors'];
?>
<h1>Set up your store</h1>
<p class="muted">Pouch is in early development (version <?php echo h($config['pouch_version']); ?>). Create the first admin account to get started.</p>
<form method="post" action="<?php echo appUrl('/setup/create'); ?>" novalidate>
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<?php if($config['env'] !== 'dev'){ ?>
		<div class="field">
			<label for="field-setup_key">Setup key</label>
			<span class="hint">The JOB_KEY from the server's .env file. It shows that this is your server.</span>
			<input id="field-setup_key" type="password" name="setup_key" autocomplete="off" required<?php echo fieldErrorAttrs($e, 'setup_key'); ?>>
			<?php echo fieldError($e, 'setup_key'); ?>
		</div>
	<?php } ?>
	<div class="field">
		<label for="field-store_name">Store name</label>
		<input id="field-store_name" type="text" name="store_name" value="<?php echo h($f['store_name']); ?>" required<?php echo fieldErrorAttrs($e, 'store_name'); ?>>
		<?php echo fieldError($e, 'store_name'); ?>
	</div>
	<div class="field">
		<label for="field-name">Your name</label>
		<input id="field-name" type="text" name="name" value="<?php echo h($f['name']); ?>" autocomplete="name" required<?php echo fieldErrorAttrs($e, 'name'); ?>>
		<?php echo fieldError($e, 'name'); ?>
	</div>
	<div class="field">
		<label for="field-email">Email</label>
		<input id="field-email" type="email" name="email" value="<?php echo h($f['email']); ?>" autocomplete="email" required<?php echo fieldErrorAttrs($e, 'email'); ?>>
		<?php echo fieldError($e, 'email'); ?>
	</div>
	<div class="field">
		<label for="field-password">Password</label>
		<span class="hint" id="password-hint">At least 12 characters.</span>
		<input id="field-password" type="password" name="password" autocomplete="new-password" required minlength="12" aria-describedby="password-hint<?php echo isset($e['password']) ? ' password-error' : ''; ?>"<?php echo isset($e['password']) ? ' aria-invalid="true"' : ''; ?>>
		<?php echo fieldError($e, 'password'); ?>
	</div>
	<div class="field check">
		<input id="field-sample_data" type="checkbox" name="sample_data" value="1"<?php echo $f['sample_data'] ? ' checked' : ''; ?>>
		<label for="field-sample_data">Add sample products so I can try things out <span class="hint">They're labelled as sample data, and you can delete them all from the dashboard.</span></label>
	</div>
	<button class="button" type="submit">Create store</button>
</form>
