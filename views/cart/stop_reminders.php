<div class="account-narrow">
	<h1>Stop cart reminders</h1>
	<p>We send one email when you leave items in your cart at checkout. Stop these reminders for <strong><?php echo h($view_data['checkout']['email']); ?></strong>?</p>
	<p class="muted">You'll still get emails about orders you place.</p>
	<form method="post" action="<?php echo appUrl('/cart/reminders/stop/confirm/'.$view_data['checkout']['token']); ?>">
		<?php echo csrfField(); ?>
		<button class="button" type="submit">Stop cart reminders</button>
	</form>
</div>
