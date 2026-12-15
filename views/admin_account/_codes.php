<?php $e = $view_data['errors']; $codes = $view_data['recovery_codes']; ?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/account'); ?>">Your account</a></p>
		<h1>Sign-in codes</h1>
	</div>
</div>
<div style="max-width: 640px">
	<?php if($codes !== null){ ?>
		<section class="card" aria-labelledby="recovery-heading">
			<h2 id="recovery-heading">Save your recovery codes</h2>
			<p>If you lose your authenticator app, each of these signs you in once instead of a code. Keep them somewhere safe, such as a password manager. <strong>They won't be shown again.</strong></p>
			<ul class="recovery-codes"><?php foreach($codes as $code){ ?><li><code><?php echo h($code); ?></code></li><?php } ?></ul>
			<a class="button" href="<?php echo appUrl('/admin/account'); ?>">I've saved them</a>
		</section>
	<?php } ?>
	<?php if($view_data['secret'] !== null){ ?>
		<form class="card" method="post" action="<?php echo appUrl('/admin/account/codes/enable'); ?>" novalidate>
			<?php echo csrfField(); ?>
			<?php echo errorSummary($e); ?>
			<p>After your password, you'll enter a code from an app on your phone, so a stolen password isn't enough to get in.</p>
			<h2>1. Scan this with an authenticator app</h2>
			<p class="hint">Such as 1Password, Google Authenticator or Microsoft Authenticator.</p>
			<img class="qr-code" src="<?php echo h($view_data['qr_code']); ?>" width="220" height="220" alt="QR code for your authenticator app. The setup key below does the same.">
			<p>Can't scan it? Enter this setup key in the app: <code><?php echo h(trim(chunk_split($view_data['secret'], 4, ' '))); ?></code></p>
			<h2>2. Enter the code it shows</h2>
			<div class="field" style="max-width: 240px">
				<label for="field-code">6-digit code</label>
				<input id="field-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required<?php echo fieldErrorAttrs($e, 'code'); ?>>
				<?php echo fieldError($e, 'code'); ?>
			</div>
			<div class="field">
				<label for="field-password">Your password</label>
				<input id="field-password" type="password" name="password" autocomplete="current-password" required<?php echo fieldErrorAttrs($e, 'password'); ?>>
				<?php echo fieldError($e, 'password'); ?>
			</div>
			<button class="button" type="submit">Turn on codes</button>
		</form>
	<?php }elseif($codes === null){ ?>
		<form class="card" method="post" action="<?php echo appUrl('/admin/account/codes/recovery'); ?>" novalidate>
			<?php echo csrfField(); ?>
			<?php echo errorSummary($e); ?>
			<p><strong>Codes are on.</strong> You have <?php echo (int)$view_data['codes_left']; ?> unused recovery <?php echo (int)$view_data['codes_left'] === 1 ? 'code' : 'codes'; ?>.</p>
			<div class="field">
				<label for="field-password">Your password</label>
				<span class="hint">To get new recovery codes (the old ones stop working), or to turn codes off.</span>
				<input id="field-password" type="password" name="password" autocomplete="current-password" required<?php echo fieldErrorAttrs($e, 'password'); ?>>
				<?php echo fieldError($e, 'password'); ?>
			</div>
			<div class="actions">
				<button class="button" type="submit">Get new recovery codes</button>
				<button class="button-link danger" type="submit" formaction="<?php echo appUrl('/admin/account/codes/disable'); ?>">Turn off codes</button>
			</div>
		</form>
	<?php } ?>
</div>
