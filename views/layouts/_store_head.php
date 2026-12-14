<?php
//The storefront's <head> contents: title, search and sharing tags, styles
//(with the theme's tokens) and scripts. Theme layouts should include it.
$settings = $application_data['settings'];
$theme = storeTheme();
$page_title = isset($view_data['page_title']) ? $view_data['page_title'].' · '.$settings['store_name'] : $settings['store_name'];
$seo = $view_data['seo'] ?? array();
$seo_description = isset($seo['description']) && $seo['description'] !== '' ? PouchText::excerpt($seo['description']) : '';
$seo_canonical = isset($seo['canonical']) ? appUrl($seo['canonical']) : null;
?>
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
	<?php if($settings['store_icon'] !== ''){ ?>
		<link rel="icon" href="<?php echo h(appUrl('/'.$settings['store_icon'])); ?>" type="image/png" sizes="180x180">
		<link rel="apple-touch-icon" href="<?php echo h(appUrl('/'.$settings['store_icon'])); ?>">
	<?php }else{ ?>
		<link rel="icon" href="<?php echo appUrl('/favicon.svg'); ?>" type="image/svg+xml">
	<?php } ?>
	<?php echo csrfMetaTag(); ?>
	<?php if(PouchThemes::mode($settings)[1]){ ?>
		<?php //A shopper's light or dark choice, applied before the page is drawn so it doesn't flash ?>
		<script>try{var m=localStorage.getItem('pouch-color-mode');if(m==='light'||m==='dark'){document.documentElement.setAttribute('data-color-mode',m);}}catch(e){}</script>
	<?php } ?>
	<?php echo cssTags(); ?>
	<style><?php echo PouchThemes::css($theme, $settings); ?></style>
	<?php if($theme['css'] !== null){ ?><link rel="stylesheet" href="<?php echo appUrl('/theme.css?v='.PouchThemes::cssVersion($theme)); ?>"><?php } ?>
	<?php echo jsTags(); ?>
