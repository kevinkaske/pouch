<?php
$config = Array();

//---------------------------------------------
// Job Password
// Pouch is open source, so this key comes from the environment (JOB_KEY in
// .env) rather than this file. Jobs refuse to run over HTTP while it is empty.
// Generate one with: php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
//---------------------------------------------
$config['job_key'] = env('JOB_KEY', '');

//---------------------------------------------
// Timezone
//---------------------------------------------
date_default_timezone_set(env('APP_TIMEZONE', 'UTC'));

//---------------------------------------------
// Money Format
//---------------------------------------------
setlocale(LC_ALL, "en_US.UTF-8");

//---------------------------------------------
// Environment
//---------------------------------------------
//Without APP_ENV, a real web server (Apache, nginx with PHP-FPM) runs as prod,
//so a forgotten setting never shows errors to visitors. PHP's built-in server
//defaults to dev, and so does the command line (jobs, tests, migrations) unless
//APP_ADDRESS names a real site, so a server's jobs match its web pages.
$config['env'] = env('APP_ENV', '');
if($config['env'] === ''){
	$host = strtolower((string)parse_url((string)env('APP_ADDRESS', ''), PHP_URL_HOST));
	$local = $host === '' || in_array($host, array('localhost', '127.0.0.1', '[::1]'), true) || preg_match('/\.(test|localhost|local)$/', $host) === 1;
	$config['env'] = PHP_SAPI === 'cli-server' || (in_array(PHP_SAPI, array('cli', 'phpdbg'), true) && $local) ? 'dev' : 'prod';
}

//---------------------------------------------
// Error Reporting
//---------------------------------------------
error_reporting(E_ALL);
if($config['env'] == 'dev'){
	//Show errors on the page while developing
	ini_set("display_errors", "1");
	ini_set("display_startup_errors", "1");
	ini_set("html_errors", "1");
	ini_set("docref_root", "http://www.php.net/");
	ini_set("error_prepend_string", "<div style='color:red; font-family:verdana; border:1px solid red; padding:5px;'>");
	ini_set("error_append_string", "</div>");
}else{
	//Everywhere else, log errors instead of showing them to visitors.
	//(Pooch also enforces this outside dev.)
	ini_set("display_errors", "0");
	ini_set("display_startup_errors", "0");
	ini_set("log_errors", "1");
}

//---------------------------------------------
// Error Pages (Prod only)
//---------------------------------------------
$config['404_page'] = '/pages/404.php';
//Shown outside development when the app hits an error it didn't catch.
//The error itself is logged.
$config['500_page'] = '/pages/500.php';

//---------------------------------------------
// Root
//---------------------------------------------
$config['root_controller'] = 'store';
$config['root_action'] = 'index';

//---------------------------------------------
// Password Options
// For password_hash(). Cost 12 makes each guess about 64 times slower
// to crack than cost 6. Raise it if your server can afford it.
//---------------------------------------------
$config['password_options'] = ['cost' => 12];

//---------------------------------------------
// CSRF Protection
// POST, PUT, PATCH and DELETE requests must include the token from
// csrfField() (in forms) or an X-CSRF-Token header (from JavaScript).
//---------------------------------------------
$config['csrf_protection'] = true;
//When a form's token is missing or wrong (usually because the visitor left
//the form open until their session expired), send them back to the form
//with this message instead of showing a 403 error page. JSON and XML
//requests still get a 403.
$config['csrf_failure'] = 'redirect';
$config['csrf_failure_message'] = 'Your session expired. Please try again.';

//---------------------------------------------
// Sessions
// Start a session for every page, before your controllers run, so
// ApplicationController and sign-in libraries can use $_SESSION.
// Jobs and the paths in sessionless_paths (for example '/webhooks' for
// services that call your app) never get a session cookie.
// Set session_name to name the cookie yourself. On HTTPS it gets the
// __Host- prefix. Changing it later signs everyone out once.
//---------------------------------------------
$config['sessions'] = true;
$config['sessionless_paths'] = array('/payments/webhook', '/theme.css', '/api', '/plugins');
$config['session_name'] = 'pouch_session';

//---------------------------------------------
// Production
//---------------------------------------------
if($config['env'] == 'prod'){
	//Serve production over HTTPS so logins and session cookies can't be read in transit.
	//An app in a folder includes it: https://www.example.com/shop
	$config['address'] = env('APP_ADDRESS', 'https://www.example.com');
	//Written by vendor/bin/pooch-build on every deploy
	if(is_file(ROOT.'/deploy_id.php')){
		include(ROOT.'/deploy_id.php');
	}
}

//---------------------------------------------
// Development
//---------------------------------------------
if($config['env'] == 'dev'){
	//Matches PHP's built in server: php -S localhost:8000 router.php
	//Change this if you serve the app from somewhere else.
	$config['address'] = env('APP_ADDRESS', 'http://localhost:8000');
	$config['controller_indent'] = false;
}

//A store in a folder: APP_ADDRESS=https://www.example.com/shop. Pooch wants the
//folder on its own, so it's split off here.
$folder = trim((string)parse_url($config['address'], PHP_URL_PATH), '/');
if($folder !== ''){
	$config['address'] = substr($config['address'], 0, strrpos(rtrim($config['address'], '/'), '/'.$folder));
	$config['controller_indent'] = $folder;
}
unset($folder);

//---------------------------------------------
// Pouch
// Store details (name, currency, shipping, tax, colors) are edited in the
// admin under Settings and kept in the database. These are platform options.
//---------------------------------------------
$config['pouch_version'] = '0.1.0';
//Uploaded images, handled by kevinkaske/pooch_images: product images go in
//public/uploads/products/ with these resized copies, and the store logo, tab
//icon and homepage image in public/uploads/store/
$config['images'] = array(
	'sizes' => array('small' => 400, 'large' => 1000),
	'max_bytes' => 5 * 1024 * 1024,
);
//Files for digital products: kept outside public/, so they're only reachable
//through buyers' download links. PHP's upload_max_filesize and post_max_size
//also limit uploads.
$config['downloads'] = array(
	'dir' => ROOT.'/storage/downloads',
	'max_bytes' => 200 * 1024 * 1024,
);
//Downloads are streamed by PHP. To have the web server send them instead, use
//'X-Sendfile' (Apache with mod_xsendfile), or 'X-Accel-Redirect' (nginx) with
//$config['send_file_accel_paths'] = array(ROOT.'/storage' => '/protected-storage/')
//and an internal location for it. See Pooch's README, Sending Files.
//$config['send_file_header'] = 'X-Sendfile';
//Requests each API key can make per minute (0: no limit). Over it, the API
//answers 429 with a Retry-After header.
$config['api_rate_limit'] = (int)env('POUCH_API_RATE_LIMIT', '120');
//Developer themes (docs/THEMES.md)
$config['pouch_themes_dir'] = ROOT.'/themes';
//Plugins (docs/PLUGINS.md): one folder per plugin, turned on under Admin → Plugins
$config['pouch_plugins_dir'] = ROOT.'/plugins';
//Lets webhooks go to http:// and private network addresses, such as a test
//server on this machine. On in development only; leave it off in production.
$config['pouch_webhooks_allow_local'] = $config['env'] == 'dev' && env('POUCH_WEBHOOKS_ALLOW_LOCAL', '1') === '1';
//Admin sign-in: lock an email + IP address out after this many failures...
$config['pouch_login_max_attempts'] = 5;
//...within this many minutes
$config['pouch_login_window_minutes'] = 15;
//Email, sent over SMTP. MAIL_DSN looks like smtp://user:password@smtp.example.com:587
//and MAIL_FROM is the address emails come from. Without them, development writes
//emails to storage/mail/ instead of sending them.
//Sent by kevinkaske/pooch_mail; the store's name and contact email are added
//as the sender's name and reply-to address (PouchMail::mailer()).
$config['mail'] = array(
	'dsn' => env('MAIL_DSN', ''),
	'from' => env('MAIL_FROM', ''),
);
//Online payments with Stripe Checkout. Both keys come from the Stripe dashboard:
//the secret key (sk_live_… or sk_test_…) and the signing secret (whsec_…) of a
//webhook pointing at /payments/webhook/stripe.
$config['stripe_secret_key'] = env('STRIPE_SECRET_KEY', '');
$config['stripe_webhook_secret'] = env('STRIPE_WEBHOOK_SECRET', '');
//Online payments with PayPal Checkout. From a REST app in the PayPal developer
//dashboard: its client ID and secret, and the ID of a webhook pointing at
///payments/webhook/paypal. PAYPAL_ENVIRONMENT is sandbox (the default) or live.
$config['paypal_client_id'] = env('PAYPAL_CLIENT_ID', '');
$config['paypal_client_secret'] = env('PAYPAL_CLIENT_SECRET', '');
$config['paypal_webhook_id'] = env('PAYPAL_WEBHOOK_ID', '');
$config['paypal_environment'] = env('PAYPAL_ENVIRONMENT', 'sandbox');


//---------------------------------------------
// Database
// Development uses a local MySQL server's default root account. In
// production, create a MySQL user just for this app, with a strong
// password and access to only this app's database. Never use root.
// Keep phinx.yml in step with these settings.
// In production, set these as environment variables on the server (or in
// a .env file there, never committed) so the password stays out of this
// file and source control.
//---------------------------------------------
if($config['env'] == 'prod'){
	$config['db_host'] = env('DB_HOST', 'localhost');
	$config['db_username'] = env('DB_USERNAME', 'your_db_user');
	$config['db_password'] = env('DB_PASSWORD', 'your_db_password');
	$config['db_database'] = env('DB_DATABASE', 'pouch');
}else{
	$config['db_host'] = env('DB_HOST', 'localhost');
	$config['db_username'] = env('DB_USERNAME', 'root');
	$config['db_password'] = env('DB_PASSWORD', '');
	$config['db_database'] = env('DB_DATABASE', 'pouch');
}
?>
