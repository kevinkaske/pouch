<?php
#Use this file to include libraries not managed by composer

#Settings from a .env file in the app folder, if there is one, for env() in config.php.
#Real environment variables take priority.
loadEnvFile(ROOT.'/.env');

include(ROOT.'/config/config.php');
include(ROOT.'/config/routes.php');

#Pouch's own code
foreach(array('money', 'text', 'weight', 'settings', 'totals', 'discounts', 'gift_cards', 'cart', 'embed', 'cart_reminders', 'countries', 'regions', 'shipping', 'catalog', 'listing', 'variants', 'inventory', 'csv', 'product_csv', 'orders', 'customers', 'reports', 'images', 'auth', 'admin_codes', 'roles', 'themes', 'store_images', 'api', 'webhooks', 'plugins', 'refunds', 'returns', 'exchanges', 'reviews', 'downloads', 'releases', 'gift_card_sales', 'mail', 'notifications', 'payments', 'paypal', 'api_orders', 'sample_data', 'view_helpers') as $pouch_lib){
	require_once(ROOT.'/lib/pouch/'.$pouch_lib.'.php');
}
unset($pouch_lib);
PouchPlugins::$dir = $config['pouch_plugins_dir'];
?>
