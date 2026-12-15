<?php
//Pouch admin layout: the platform's own interface, in Pouch brand colors.
$settings = $application_data['settings'];
$admin = $application_data['admin'];
$page_title = (isset($view_data['page_title']) ? $view_data['page_title'].' · ' : '').'Pouch admin';
$section = $controller === 'admin_releases' ? 'products' : str_replace('admin_', '', $controller);
$icons = array(
	'dashboard' => '<path d="M3 13h8V3H3zM13 21h8V11h-8zM3 21h8v-6H3zM13 3v6h8V3z"/>',
	'orders' => '<path d="M6 2h12l2 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6z"/><path d="M4 6h16M9 11h6M9 15h6"/>',
	'returns' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
	'reviews' => '<path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/>',
	'customers' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
	'reports' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
	'products' => '<path d="M20 7 12 3 4 7v10l8 4 8-4z"/><path d="m4 7 8 4 8-4M12 11v10"/>',
	'categories' => '<path d="M3 5h7v7H3zM14 5h7v7h-7zM3 15h7v5H3zM14 15h7v5h-7z"/>',
	'discounts' => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
	'gift_cards' => '<rect x="3" y="8" width="18" height="13" rx="1"/><path d="M3 12h18M12 8v13M12 8c-1.5-4-6-4-6-1.5S10 8 12 8zM12 8c1.5-4 6-4 6-1.5S14 8 12 8z"/>',
	'shipping' => '<path d="M2 6h11v10H2zM13 9h4l4 4v3h-8z"/><circle cx="6.5" cy="17.5" r="2"/><circle cx="17.5" cy="17.5" r="2"/>',
	'taxes' => '<path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><path d="m9 15 6-6"/><circle cx="9.5" cy="9.5" r="1"/><circle cx="14.5" cy="14.5" r="1"/>',
	'theme' => '<path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.6-.8 1.3-1.7l-.4-1.1A1.7 1.7 0 0 1 14.5 16H17a4 4 0 0 0 4-4c0-5-4-9-9-9z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="15" cy="7.5" r="1"/>',
	'api' => '<path d="M8 6l-6 6 6 6M16 6l6 6-6 6M14 4l-4 16"/>',
	'plugins' => '<path d="M10 3a2 2 0 0 1 4 0v2h4a1 1 0 0 1 1 1v4h-2a2 2 0 0 0 0 4h2v4a1 1 0 0 1-1 1h-4v-2a2 2 0 0 0-4 0v2H6a1 1 0 0 1-1-1v-4h2a2 2 0 0 0 0-4H5V6a1 1 0 0 1 1-1h4z"/>',
	'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z"/>',
	'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
	'store' => '<path d="M3 9h18l-2-5H5zM5 9v11h14V9M10 20v-6h4v6"/>',
);
$nav = array(
	array('dashboard', '/admin', 'Dashboard'),
	array('orders', '/admin/orders', 'Orders'),
	array('returns', '/admin/returns', 'Returns'),
	array('reviews', '/admin/reviews', 'Reviews'),
	array('customers', '/admin/customers', 'Customers'),
	array('products', '/admin/products', 'Products'),
	array('categories', '/admin/categories', 'Categories'),
	array('discounts', '/admin/discounts', 'Discounts'),
	array('gift_cards', '/admin/gift-cards', 'Gift cards'),
	array('reports', '/admin/reports', 'Reports'),
	array('shipping', '/admin/shipping', 'Shipping'),
	array('taxes', '/admin/taxes', 'Taxes'),
	array('theme', '/admin/theme', 'Theme'),
	array('settings', '/admin/settings', 'Settings'),
	array('api', '/admin/api', 'API'),
	array('plugins', '/admin/plugins', 'Plugins'),
	array('users', '/admin/admins', 'Admins'),
);
$icon = function($name) use ($icons){
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$icons[$name].'</svg>';
};
?>
<!DOCTYPE html>
<?php $color_mode = in_array($admin['color_mode'] ?? 'light', array('light', 'dark', 'auto'), true) ? $admin['color_mode'] : 'light'; ?>
<html lang="en" data-pouch-mode="<?php echo $color_mode; ?>">
<head>
	<meta charset="utf-8">
	<meta name="color-scheme" content="<?php echo $color_mode === 'auto' ? 'light dark' : $color_mode; ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo h($page_title); ?></title>
	<link rel="icon" href="<?php echo appUrl('/favicon.svg'); ?>" type="image/svg+xml">
	<?php echo csrfMetaTag(); ?>
	<?php echo cssTags(); ?>
	<?php echo jsTags(); ?>
</head>
<body class="pouch-admin">
	<a class="skip-link" href="#main">Skip to content</a>
	<div class="admin-topbar">
		<a href="<?php echo appUrl('/admin'); ?>" aria-label="Pouch admin home"><?php echo pouchLogo(); ?></a>
		<button type="button" class="button button-secondary" data-menu-toggle aria-expanded="false" aria-controls="admin-sidebar">Menu</button>
	</div>
	<div class="admin">
		<aside class="admin-sidebar" id="admin-sidebar">
			<a href="<?php echo appUrl('/admin'); ?>" aria-label="Pouch admin home"><?php echo pouchLogo(); ?></a>
			<nav class="admin-nav" aria-label="Admin">
				<ul>
					<?php foreach($nav as list($key, $path, $label)){ if(!PouchRoles::can($admin['role'], 'admin_'.$key)){ continue; } ?>
						<li><a href="<?php echo appUrl($path); ?>"<?php echo currentAttr($section === $key); ?>><?php echo $icon($key); ?><?php echo h($label); ?></a></li>
					<?php } ?>
					<li><a href="<?php echo appUrl('/'); ?>"><?php echo $icon('store'); ?>View store</a></li>
				</ul>
			</nav>
			<div class="admin-account">
				<p><strong><?php echo h($admin['name']); ?></strong><br><span class="muted"><?php echo h($admin['email']); ?></span></p>
				<p><a href="<?php echo appUrl('/admin/account'); ?>"<?php echo currentAttr($controller === 'admin_account'); ?>>Your account</a></p>
				<?php //Light/dark switch: posts the other mode; the script switches at once and saves in the background ?>
				<form class="admin-mode-form" method="post" action="<?php echo appUrl('/admin/account/appearance'); ?>" data-admin-mode-switch>
					<?php echo csrfField(); ?>
					<input type="hidden" name="return_to" value="<?php echo h(PouchAuth::returnPath()); ?>">
					<button class="admin-mode-switch" type="submit" name="color_mode" value="<?php echo $color_mode === 'dark' ? 'light' : 'dark'; ?>" aria-pressed="<?php echo $color_mode === 'dark' ? 'true' : 'false'; ?>">
						<span class="admin-mode-track" aria-hidden="true"><span class="admin-mode-thumb"></span></span>
						Dark mode
					</button>
				</form>
				<form method="post" action="<?php echo appUrl('/admin/logout'); ?>">
					<?php echo csrfField(); ?>
					<button class="button-link" type="submit">Sign out</button>
				</form>
			</div>
		</aside>
		<main class="admin-main" id="main">
			<?php echo flashMessages(); ?>
			<?php echo renderView(); ?>
			<footer class="admin-footer">
				Pouch <?php echo h($config['pouch_version']); ?> · Built by Cedar + Code · Powered by Pooch
			</footer>
		</main>
	</div>
</body>
</html>
