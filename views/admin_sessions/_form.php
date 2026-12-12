<h1>Sign in to your store</h1>
<?php if($view_data['error']){ ?>
	<div class="error-summary" role="alert" tabindex="-1"><p><?php echo h($view_data['error']); ?></p></div>
<?php } ?>
<form method="post" action="<?php echo appUrl('/admin/session'); ?>">
	<?php echo csrfField(); ?>
	<div class="field">
		<label for="email">Email</label>
		<input id="email" type="email" name="email" value="<?php echo h($view_data['email']); ?>" autocomplete="username" required autofocus>
	</div>
	<div class="field">
		<label for="password">Password</label>
		<input id="password" type="password" name="password" autocomplete="current-password" required>
	</div>
	<button class="button" type="submit">Sign in</button>
</form>
<p style="margin: 16px 0 0; text-align: center"><a href="<?php echo appUrl('/admin/forgot-password'); ?>">Forgot your password?</a></p>
