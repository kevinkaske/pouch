<?php
//Phinx settings for vendor/bin/phinx. Database details come from the same
//environment variables (or .env file) as config/config.php, so there is one
//place to set them.
require __DIR__.'/vendor/autoload.php';
loadEnvFile(__DIR__.'/.env');

$database = array(
	'adapter' => 'mysql',
	'host' => env('DB_HOST', 'localhost'),
	'name' => env('DB_DATABASE', 'pouch'),
	'user' => env('DB_USERNAME', 'root'),
	'pass' => env('DB_PASSWORD', ''),
	'port' => (int)env('DB_PORT', 3306),
	'charset' => 'utf8mb4',
	'collation' => 'utf8mb4_unicode_ci',
);

return array(
	'paths' => array(
		'migrations' => '%%PHINX_CONFIG_DIR%%/migrations',
		'seeds' => '%%PHINX_CONFIG_DIR%%/seeds',
	),
	'environments' => array(
		'default_migration_table' => 'phinxlog',
		'default_environment' => 'default',
		'default' => $database,
	),
);
