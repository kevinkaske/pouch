<?php
$p = $view_data['profile'];
$pe = $view_data['profile_errors'];
$we = $view_data['password_errors'];
?>
<div class="page-header"><h1>Your account</h1></div>
<div style="max-width: 640px">
	<form class="card" method="post" action="<?php echo appUrl('/admin/account/update'); ?>" novalidate aria-labelledby="details-heading">
		<h2 id="details-heading">Your details</h2>
		<?php echo csrfField(); ?>
		<?php echo errorSummary($pe); ?>
		<div class="field">
			<label for="field-name">Name</label>
			<input id="field-name" type="text" name="name" value="<?php echo h($p['name']); ?>" autocomplete="name" required<?php echo fieldErrorAttrs($pe, 'name'); ?>>
			<?php echo fieldError($pe, 'name'); ?>
		</div>
		<div class="field">
			<label for="field-email">Email</label>
			<span class="hint">You sign in with this address.</span>
			<input id="field-email" type="email" name="email" value="<?php echo h($p['email']); ?>" autocomplete="email" required<?php echo fieldErrorAttrs($pe, 'email'); ?>>
			<?php echo fieldError($pe, 'email'); ?>
		</div>
		<div class="field">
			<label for="field-email_password">Current password</label>
			<span class="hint">Only needed to change your email.</span>
			<input id="field-email_password" type="password" name="email_password" autocomplete="current-password"<?php echo fieldErrorAttrs($pe, 'email_password'); ?>>
			<?php echo fieldError($pe, 'email_password'); ?>
		</div>
		<button class="button" type="submit">Save details</button>
	</form>

	<form class="card" method="post" action="<?php echo appUrl('/admin/account/appearance'); ?>" aria-labelledby="appearance-heading">
		<h2 id="appearance-heading">Appearance</h2>
		<?php echo csrfField(); ?>
		<fieldset class="field">
			<legend>Admin colors</legend>
			<span class="hint">Just for you: other admins choose their own. Your store's colors are on the <a href="<?php echo appUrl('/admin/theme'); ?>">Theme</a> page.</span>
			<?php $current = $view_data['color_mode']; foreach(AdminAccountController::APPEARANCES as $mode => $label){ ?>
				<div class="check"><input id="field-color_mode-<?php echo $mode; ?>" type="radio" name="color_mode" value="<?php echo $mode; ?>"<?php echo $current === $mode ? ' checked' : ''; ?>><label for="field-color_mode-<?php echo $mode; ?>"><?php echo $label; ?><?php if($mode === 'auto'){ ?> <span class="muted">(light or dark, as your computer or phone is set)</span><?php } ?></label></div>
			<?php } ?>
		</fieldset>
		<button class="button" type="submit">Save appearance</button>
	</form>

	<form class="card" method="post" action="<?php echo appUrl('/admin/account/password'); ?>" novalidate aria-labelledby="password-heading">
		<h2 id="password-heading">Change password</h2>
		<p class="muted">You'll stay signed in here. Any other browsers signed in to your account will be signed out.</p>
		<?php echo csrfField(); ?>
		<?php echo errorSummary($we); ?>
		<input type="email" name="email" value="<?php echo h($p['email']); ?>" autocomplete="username" hidden>
		<div class="field">
			<label for="field-current_password">Current password</label>
			<input id="field-current_password" type="password" name="current_password" autocomplete="current-password" required<?php echo fieldErrorAttrs($we, 'current_password'); ?>>
			<?php echo fieldError($we, 'current_password'); ?>
		</div>
		<div class="field">
			<label for="field-new_password">New password</label>
			<span class="hint">At least 12 characters.</span>
			<input id="field-new_password" type="password" name="new_password" autocomplete="new-password" required minlength="12"<?php echo fieldErrorAttrs($we, 'new_password'); ?>>
			<?php echo fieldError($we, 'new_password'); ?>
		</div>
		<div class="field">
			<label for="field-confirm_password">Confirm new password</label>
			<input id="field-confirm_password" type="password" name="confirm_password" autocomplete="new-password" required<?php echo fieldErrorAttrs($we, 'confirm_password'); ?>>
			<?php echo fieldError($we, 'confirm_password'); ?>
		</div>
		<button class="button" type="submit">Change password</button>
	</form>

	<section class="card" aria-labelledby="codes-heading">
		<h2 id="codes-heading">Sign-in codes</h2>
		<p><?php echo $view_data['codes_on'] ? 'On. You sign in with your password and a code from your authenticator app.' : 'Off. Add a code from an app on your phone, so a stolen password isn\'t enough to get in.'; ?></p>
		<a class="button button-secondary" href="<?php echo appUrl('/admin/account/codes'); ?>"><?php echo $view_data['codes_on'] ? 'Manage codes' : 'Set up codes'; ?></a>
	</section>
</div>
