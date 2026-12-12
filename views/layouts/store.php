<?php
//Storefront layout. Shows the merchant's store, not Pouch: its name, accent color
//and optional "Powered by Pouch" footer link all come from Settings.
$settings = $application_data['settings'];
$page_title = isset($view_data['page_title']) ? $view_data['page_title'].' · '.$settings['store_name'] : $settings['store_name'];
$seo = $view_data['seo'] ?? array();
$seo_description = isset($seo['description']) && $seo['description'] !== '' ? PouchText::excerpt($seo['description']) : '';
$seo_canonical = isset($seo['canonical']) ? appUrl($seo['canonical']) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo h($page_title); ?></title>
	<?php if(!empty($seo['noindex'])){ ?>
		<meta name="robots" content="noindex">
	<?php }else{ ?>
		<?php if($seo_description !== ''){ ?><meta name="description" content="<?php echo h($seo_description); ?>"><?php } ?>
		<?php if($seo_canonical){ ?><link rel="canonical" href="<?php echo h($seo_canonical); ?>"><?php } ?>
		<meta property="og:site_name" content="<?php echo h($settings['store_name']); ?>">
		<meta property="og:title" content="<?php echo h($view_data['page_title'] ?? $settings['store_name']); ?>">
		<meta property="og:type" content="<?php echo h($seo['type'] ?? 'website'); ?>">
		<?php if($seo_canonical){ ?><meta property="og:url" content="<?php echo h($seo_canonical); ?>"><?php } ?>
		<?php if($seo_description !== ''){ ?><meta property="og:description" content="<?php echo h($seo_description); ?>"><?php } ?>
		<?php if(!empty($seo['image'])){ ?>
			<meta property="og:image" content="<?php echo h($seo['image']); ?>">
			<meta name="twitter:card" content="summary_large_image">
		<?php }else{ ?>
			<meta name="twitter:card" content="summary">
		<?php } ?>
	<?php } ?>
	<link rel="icon" href="<?php echo appUrl('/favicon.svg'); ?>" type="image/svg+xml">
	<?php echo csrfMetaTag(); ?>
	<?php echo cssTags(); ?>
	<style>:root { --store-accent: <?php echo h($settings['store_accent']); ?>; }</style>
	<?php echo jsTags(); ?>
</head>
<body class="store">
	<a class="skip-link" href="#main">Skip to content</a>
	<header class="store-header">
		<div class="wrap">
			<a class="store-name" href="<?php echo appUrl('/'); ?>"><?php echo h($settings['store_name']); ?></a>
			<nav class="store-nav" aria-label="Shop">
				<ul>
					<li><a href="<?php echo appUrl('/products'); ?>"<?php echo currentAttr($controller === 'products' && $action === 'index'); ?>>Shop all</a></li>
				</ul>
			</nav>
			<div class="store-tools">
				<form class="store-search" role="search" method="get" action="<?php echo appUrl('/products'); ?>">
					<label class="visually-hidden" for="store-search">Search products</label>
					<input id="store-search" type="search" name="q" placeholder="Search" value="<?php echo h($query_string['q'] ?? ''); ?>">
				</form>
				<a class="account-link" href="<?php echo appUrl($application_data['customer'] ? '/account' : '/account/sign-in'); ?>"<?php echo currentAttr($controller === 'account'); ?>><?php echo $application_data['customer'] ? 'Account' : 'Sign in'; ?></a>
				<a class="cart-link" href="<?php echo appUrl('/cart'); ?>"<?php echo currentAttr($controller === 'cart'); ?>>
					<?php echo bagIcon('cart-icon'); ?>
					Cart
					<span class="cart-count"><span class="visually-hidden">items: </span><?php echo (int)$application_data['cart_count']; ?></span>
				</a>
			</div>
		</div>
	</header>

	<main id="main">
		<div class="wrap">
			<?php echo flashMessages(); ?>
			<?php echo renderView(); ?>
		</div>
	</main>

	<footer class="store-footer">
		<div class="wrap">
			<p>&copy; <?php echo date('Y'); ?> <?php echo h($settings['store_name']); ?><?php if($settings['contact_email'] !== ''){ ?> · <a href="mailto:<?php echo h($settings['contact_email']); ?>"><?php echo h($settings['contact_email']); ?></a><?php } ?></p>
			<?php if($settings['show_powered_by'] === '1'){ ?><p>Powered by Pouch</p><?php } ?>
		</div>
	</footer>
</body>
</html>
