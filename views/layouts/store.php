<?php
//Storefront layout. Shows the merchant's store, not Pouch: its name or logo,
//theme and optional "Powered by Pouch" footer link come from the Theme page.
//A developer theme can replace this whole file, or just the head, header or
//footer partial (docs/THEMES.md).
$theme = storeTheme();
if($theme['dir'] !== null && is_file($theme['dir'].'/views/layouts/store.php')){
	include $theme['dir'].'/views/layouts/store.php';
	return;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<?php storePartial('layouts/_store_head'); ?>
</head>
<body class="store theme-<?php echo h($theme['base']); ?><?php echo $theme['dir'] !== null ? ' theme-'.h($theme['id']) : ''; ?>">
	<a class="skip-link" href="#main">Skip to content</a>
	<?php storePartial('layouts/_store_header'); ?>

	<main id="main">
		<div class="wrap">
			<?php echo flashMessages(); ?>
			<?php storeView(); ?>
		</div>
	</main>

	<?php storePartial('layouts/_store_footer'); ?>
</body>
</html>
