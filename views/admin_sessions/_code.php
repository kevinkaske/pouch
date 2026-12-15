<h1>Enter your code</h1>
<?php if($view_data['error']){ ?>
	<div class="error-summary" role="alert" tabindex="-1"><p><?php echo h($view_data['error']); ?></p></div>
<?php } ?>
<form method="post" action="<?php echo appUrl('/admin/session/code'); ?>">
	<?php echo csrfField(); ?>
	<div class="field">
		<label for="code">Code</label>
		<span class="hint" id="code-hint">The 6-digit code from your authenticator app, or one of your recovery codes.</span>
		<input id="code" type="text" name="code" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="20" aria-describedby="code-hint" required autofocus>
	</div>
	<button class="button" type="submit">Sign in</button>
</form>
<p style="margin: 16px 0 0; text-align: center"><a href="<?php echo appUrl('/admin/login'); ?>">Start again</a></p>
