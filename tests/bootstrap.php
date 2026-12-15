<?php
//Loads Pooch (through Composer) and Pouch's own library code, without starting
//a web request. Integration tests also need a database: see tests/Integration.
define('ROOT', dirname(__DIR__));
require ROOT.'/vendor/autoload.php';
foreach(array('money', 'text', 'weight', 'settings', 'totals', 'discounts', 'gift_cards', 'cart', 'embed', 'cart_reminders', 'countries', 'regions', 'shipping', 'catalog', 'listing', 'variants', 'inventory', 'csv', 'product_csv', 'orders', 'customers', 'reports', 'images', 'auth', 'admin_codes', 'roles', 'themes', 'store_images', 'api', 'webhooks', 'plugins', 'refunds', 'returns', 'exchanges', 'reviews', 'downloads', 'releases', 'gift_card_sales', 'mail', 'notifications', 'payments', 'paypal', 'api_orders', 'sample_data', 'view_helpers') as $lib){
	require_once ROOT.'/lib/pouch/'.$lib.'.php';
}
//Tests send no webhooks over the network; queued events stay in the database
PouchWebhooks::$deliver_on_shutdown = false;
//Plugin events wait for PouchPlugins::retry() too. Tests use the plugins in
//tests/fixtures, not the ones installed in plugins/.
PouchPlugins::$run_on_shutdown = false;
PouchPlugins::$dir = ROOT.'/tests/fixtures/plugins';
