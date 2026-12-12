<?php
//Pouch-branded layout for first-run setup and admin sign-in
$page_title = (isset($view_data['page_title']) ? $view_data['page_title'].' · ' : '').'Pouch';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo h($page_title); ?></title>
	<link rel="icon" href="<?php echo appUrl('/favicon.svg'); ?>" type="image/svg+xml">
	<?php echo csrfMetaTag(); ?>
	<?php echo cssTags(); ?>
	<?php echo jsTags(); ?>
</head>
<body class="pouch-auth">
	<div class="auth">
		<header class="auth-header">
			<?php echo pouchLogo(); ?>
			<p class="tagline">Small footprint. Big commerce.</p>
		</header>
		<main id="main" class="auth-card<?php echo $controller === 'setup' ? ' wide' : ''; ?>">
			<?php echo flashMessages(); ?>
			<?php echo renderView(); ?>
		</main>
		<footer class="auth-footer">
			<p>Pouch <?php echo h($config['pouch_version']); ?> · Built by Cedar + Code · Powered by Pooch</p>
		</footer>
	</div>
</body>
</html>
