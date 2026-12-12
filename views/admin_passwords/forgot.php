<h1>Forgot your password?</h1>
<?php if(!$view_data['email_ready']){ ?>
	<p class="notice-box">Email isn't set up for this store yet, so reset links can't be sent. Ask another admin to add you again, or set up email (see the README).</p>
<?php } ?>
<p class="muted">Enter your admin email and we'll send you a link to choose a new password.</p>
<form method="post" action="<?php echo appUrl('/admin/forgot-password/send'); ?>">
	<?php echo csrfField(); ?>
	<div class="field">
		<label for="email">Email</label>
		<input id="email" type="email" name="email" value="<?php echo h($view_data['email']); ?>" autocomplete="username" required autofocus>
	</div>
	<button class="button" type="submit">Send reset link</button>
</form>
<p style="margin: 16px 0 0; text-align: center"><a href="<?php echo appUrl('/admin/login'); ?>">Back to sign in</a></p>
