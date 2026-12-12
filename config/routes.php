<?php
/*
Pooch routes by convention: /controller/action/id. Pouch lists exceptions here so
storefront and admin URLs read naturally. Fixed paths come before :id paths,
because the first match wins.
*/
$config['routes'] = array(
	//Storefront
	array('/products/:id', 'products', 'show'),
	array('/category/:id', 'products', 'category'),
	array('/cart/discount', 'cart', 'apply_discount'),
	array('/cart/discount/remove', 'cart', 'remove_discount'),
	array('/orders/pay/:id', 'orders', 'pay'),
	array('/orders/:id', 'orders', 'show'),
	array('/payments/webhook/:id', 'payments', 'webhook'),
	array('/sitemap.xml', 'seo', 'sitemap'),
	array('/robots.txt', 'seo', 'robots'),

	//Admin
	array('/admin', 'admin_dashboard', 'index'),
	array('/admin/login', 'admin_sessions', 'login'),
	array('/admin/session', 'admin_sessions', 'create'),
	array('/admin/logout', 'admin_sessions', 'logout'),
	array('/admin/forgot-password', 'admin_passwords', 'forgot'),
	array('/admin/forgot-password/send', 'admin_passwords', 'send'),
	array('/admin/reset-password/:id', 'admin_passwords', 'reset'),
	array('/admin/reset-password/update/:id', 'admin_passwords', 'update'),

	array('/admin/products', 'admin_products', 'index'),
	array('/admin/products/new', 'admin_products', 'new'),
	array('/admin/products/export', 'admin_products', 'export'),
	array('/admin/products/import', 'admin_products', 'import'),
	array('/admin/products/import/upload', 'admin_products', 'import_upload'),
	array('/admin/products/create', 'admin_products', 'create'),
	array('/admin/products/edit/:id', 'admin_products', 'edit'),
	array('/admin/products/update/:id', 'admin_products', 'update'),
	array('/admin/products/delete/:id', 'admin_products', 'delete'),
	array('/admin/products/remove-image/:id', 'admin_products', 'remove_image'),
	array('/admin/products/move-image/:id', 'admin_products', 'move_image'),

	array('/admin/shipping', 'admin_shipping', 'index'),
	array('/admin/shipping/new', 'admin_shipping', 'new'),
	array('/admin/shipping/create', 'admin_shipping', 'create'),
	array('/admin/shipping/edit/:id', 'admin_shipping', 'edit'),
	array('/admin/shipping/update/:id', 'admin_shipping', 'update'),
	array('/admin/shipping/delete/:id', 'admin_shipping', 'delete'),
	array('/admin/taxes', 'admin_taxes', 'index'),
	array('/admin/taxes/update', 'admin_taxes', 'update'),
	array('/admin/discounts', 'admin_discounts', 'index'),
	array('/admin/discounts/new', 'admin_discounts', 'new'),
	array('/admin/discounts/create', 'admin_discounts', 'create'),
	array('/admin/discounts/edit/:id', 'admin_discounts', 'edit'),
	array('/admin/discounts/update/:id', 'admin_discounts', 'update'),
	array('/admin/discounts/delete/:id', 'admin_discounts', 'delete'),
	array('/admin/categories', 'admin_categories', 'index'),
	array('/admin/categories/new', 'admin_categories', 'new'),
	array('/admin/categories/create', 'admin_categories', 'create'),
	array('/admin/categories/edit/:id', 'admin_categories', 'edit'),
	array('/admin/categories/update/:id', 'admin_categories', 'update'),
	array('/admin/categories/delete/:id', 'admin_categories', 'delete'),

	array('/admin/orders', 'admin_orders', 'index'),
	array('/admin/orders/export', 'admin_orders', 'export'),
	array('/admin/orders/:id', 'admin_orders', 'show'),
	array('/admin/orders/status/:id', 'admin_orders', 'status'),
	array('/admin/orders/tracking/:id', 'admin_orders', 'tracking'),
	array('/admin/orders/note/:id', 'admin_orders', 'note'),

	array('/admin/account', 'admin_account', 'index'),
	array('/admin/account/update', 'admin_account', 'update'),
	array('/admin/account/password', 'admin_account', 'password'),

	array('/admin/admins', 'admin_users', 'index'),
	array('/admin/admins/new', 'admin_users', 'new'),
	array('/admin/admins/create', 'admin_users', 'create'),
	array('/admin/admins/delete/:id', 'admin_users', 'delete'),

	array('/admin/settings', 'admin_settings', 'index'),
	array('/admin/settings/update', 'admin_settings', 'update'),
	array('/admin/settings/test-email', 'admin_settings', 'test_email'),
	array('/admin/sample-data/delete', 'admin_dashboard', 'delete_sample_data'),
);
?>
