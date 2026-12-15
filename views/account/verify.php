<div class="account-narrow">
	<h1>Sign in</h1>
	<?php if($view_data['email'] !== null){ ?>
		<p>Sign in to <?php echo h($application_data['settings']['store_name']); ?> as <strong><?php echo h($view_data['email']); ?></strong> on this device?</p>
		<form method="post" action="<?php echo appUrl('/account/confirm/'.$view_data['token']); ?>">
			<?php echo csrfField(); ?>
			<button class="button" type="submit">Sign in</button>
		</form>
	<?php }else{ ?>
		<p>This sign-in link has expired or was already used. Links work once, for <?php echo PouchCustomers::LINK_MINUTES; ?> minutes.</p>
		<p><a class="button" href="<?php echo appUrl('/account/sign-in'); ?>">Get a new link</a></p>
	<?php } ?>
</div>
