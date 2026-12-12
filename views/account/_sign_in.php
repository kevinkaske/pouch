<?php $e = $view_data['errors']; ?>
<div class="account-narrow">
	<h1>Sign in</h1>
	<?php if($view_data['sent']){ ?>
		<p>Open the link in the email to finish signing in. It can take a minute to arrive.</p>
		<p class="muted">No email? Check your spam folder, or send another below.</p>
	<?php }else{ ?>
		<p>Enter your email and we'll send you a link to sign in. No password needed.</p>
		<p class="muted">With an account you can see your orders<?php echo $view_data['returning_to_checkout'] ? ' and check out faster with your saved address' : ' and save your address for checkout'; ?>. You can still check out without one.</p>
	<?php } ?>
	<form method="post" action="<?php echo appUrl('/account/sign-in/send'); ?>" novalidate>
		<?php echo csrfField(); ?>
		<div class="field">
			<label for="field-email">Email</label>
			<input id="field-email" type="email" name="email" value="<?php echo h($view_data['email']); ?>" autocomplete="email" required<?php echo fieldErrorAttrs($e, 'email'); ?>>
			<?php echo fieldError($e, 'email'); ?>
		</div>
		<button class="button" type="submit"><?php echo $view_data['sent'] ? 'Send another link' : 'Email me a sign-in link'; ?></button>
	</form>
</div>
