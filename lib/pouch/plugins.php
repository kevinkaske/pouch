<?php
//Plugins add features to Pouch without changing its code (docs/PLUGINS.md).
//Each is a folder in plugins/ with a plugin.json and a plugin.php whose class
//extends PouchPlugin. A store owner turns plugins on and fills in their
//settings under Admin → Plugins. A plugin that's on can:
// - hear store events (the webhook events, such as order.paid). They're queued
//   with the change that caused them, run when the request finishes, and tried
//   again by the run_plugin_events job when the plugin's handler fails.
// - answer requests at /plugins/{id}, for services that call the store
// - keep a little state of its own, such as when it last synced, and rows of
//   its own (PouchPluginRecords), such as license keys
// - show buyers details about a software purchase, such as its license key
//Plugins are PHP code running inside Pouch with the same access as Pouch:
//install only plugins you trust.

class PouchPluginException extends RuntimeException{}

abstract class PouchPlugin{
	public $id;
	public $manifest;
	public $dir;
	private $values;

	final public function __construct($id, array $manifest, $dir, array $settings){
		$this->id = $id;
		$this->manifest = $manifest;
		$this->dir = $dir;
		$this->values = $settings;
	}

	public function name(){
		return $this->manifest['name'];
	}

	//Fields for the plugin's settings page, by name (a-z, 0-9 and _):
	//  'label' (required), 'type' (text, secret, checkbox or select; text if
	//  left out), 'hint', 'options' (for select: value => label), 'default',
	//  'required' (true or false), 'max' and 'min' (characters; max is 200 if
	//  left out). A saved secret is never shown again; leaving it blank keeps it.
	public function settingsFields(){
		return array();
	}

	//Checks beyond the field rules. Return array(field name => message).
	public function validateSettings(array $settings){
		return array();
	}

	//Store events to hear, with the method that handles each, such as
	//array('order.paid' => 'orderPaid'). The method gets the event's data (the
	//same object a webhook sends) and a PouchPluginContext. Throw to have the
	//event tried again later.
	public function events(){
		return array();
	}

	//Answers requests to /plugins/{id}. Only called while the plugin is on.
	public function handleRequest(PouchPluginRequest $request, PouchPluginContext $context){
		return PouchPluginResponse::text(404, 'Not found');
	}

	//Shown on the plugin's admin page: a list of array('label' => ..., 'value'
	//=> ..., 'hint' => ..., 'copy' => true or false), such as an address to paste
	//into another service
	public function adminDetails(PouchPluginContext $context){
		return array();
	}

	//Online payment providers this plugin adds: a list of objects implementing
	//PouchPaymentProvider (and PouchRefundingProvider and PouchCapturingProvider
	//when they can). Each needs its own id: lowercase letters, digits, - and _,
	//up to 20 characters, and not one Pouch uses. Owners turn them on under
	//Settings → Payment once the plugin is on. See docs/PLUGINS.md.
	public function paymentProviders(PouchPluginContext $context){
		return array();
	}

	//Details to show the buyer of a software purchase, on their order page, in My
	//Library and in the emails with its downloads: a list of array('label' =>
	//..., 'value' => ..., 'hint' => ...), as plain text, such as a license key.
	//$purchase has order_id, order_number, item_id, product_id, product_slug,
	//name, variant_name, problem (why its downloads are off, for the buyer, or
	//null), access (the same as a code: see PouchReleases::accessCode()) and
	//updates_until (or null). Called while the page or email is made, maybe
	//before your order.paid handler has run, so make anything you need here, in
	//a way that's safe to repeat (PouchPluginRecords::add()). Keep it quick.
	public function purchaseDetails(array $purchase, PouchPluginContext $context){
		return array();
	}

	//Numbered setup steps for the plugin's admin page, as plain text
	public function setupSteps(PouchPluginContext $context){
		return array();
	}

	//A saved setting, or its default
	public function setting($name){
		if(array_key_exists($name, $this->values)){
			return $this->values[$name];
		}
		$fields = PouchPlugins::fields($this);
		return $fields[$name]['default'] ?? null;
	}

	//Every setting, saved or default
	public function settings(){
		$all = array();
		foreach(PouchPlugins::fields($this) as $name => $field){
			$all[$name] = $this->setting($name);
		}
		return $all;
	}
}

//What a plugin gets to work with when it handles an event or a request
final class PouchPluginContext{
	public $db;
	public $plugin_id;
	//The store's settings (PouchSettings::all) and Pouch's $config
	public $settings;
	public $config;
	//While handling an event: its id, the same on every attempt, so a plugin can
	//tell an event it already acted on (say, by keeping it in its state)
	public $event_id;

	public function __construct($db, $plugin_id, array $settings, array $config, $event_id = null){
		$this->db = $db;
		$this->plugin_id = $plugin_id;
		$this->settings = $settings;
		$this->config = $config;
		$this->event_id = $event_id === null ? null : (int)$event_id;
	}

	//The plugin's address, such as https://shop.example.com/plugins/shipstation,
	//or an address under it, such as url('check') for .../plugins/{id}/check
	public function url($path = ''){
		$path = trim((string)$path, '/');
		return appUrl('/plugins/'.$this->plugin_id.($path === '' ? '' : '/'.$path));
	}

	//The plugin's rows of one kind (a-z, 0-9 and _, up to 32 characters), such
	//as records('keys')
	public function records($kind){
		return new PouchPluginRecords($this->db, $this->plugin_id, $kind);
	}

	//Counts one use of $name (such as 'ip:'.$request->ip) and says whether it
	//has now been used more than $max times in the current $seconds (at most a
	//day). The count starts again at each window, so a burst can reach twice
	//$max across the change.
	public function tooMany($name, $max, $seconds){
		$seconds = (int)$seconds;
		if($seconds < 1 || $seconds > 86400 || (int)$max < 0){
			throw new InvalidArgumentException('Pouch: tooMany() takes a limit of 0 or more in 1 to 86400 seconds.');
		}
		$window = intdiv(time(), $seconds) * $seconds;
		$bucket = hash('sha256', $seconds.':'.(string)$name);
		$this->db->rawQuery('INSERT INTO plugin_rate_limits (plugin_id, bucket, window_start, hits) VALUES (?, ?, ?, 1)
			ON DUPLICATE KEY UPDATE hits = hits + 1', array($this->plugin_id, $bucket, $window));
		$this->db->where('plugin_id', $this->plugin_id);
		$this->db->where('bucket', $bucket);
		$this->db->where('window_start', $window);
		return (int)$this->db->getValue('plugin_rate_limits', 'hits') > (int)$max;
	}

	//The plugin's own saved values
	public function state(){
		return PouchPlugins::state($this->db, $this->plugin_id);
	}

	//Saves values into the plugin's state, keeping the rest
	public function saveState(array $changes){
		PouchPlugins::saveState($this->db, $this->plugin_id, $changes);
	}

	//Saves $value under $name unless a value is saved there already, in one step,
	//so two requests at once agree. Returns the saved value. For something made
	//once and kept, such as an id.
	public function stateOnce($name, $value){
		return PouchPlugins::stateOnce($this->db, $this->plugin_id, $name, $value);
	}

	//Sends a customer email from PouchNotifications, such as
	//notify('orderShipped', $order_id). A failure is logged, not thrown.
	public function notify($method, ...$args){
		if(!is_string($method) || !method_exists('PouchNotifications', $method)){
			throw new InvalidArgumentException('Pouch: unknown notification '.$method.'.');
		}
		try{
			PouchNotifications::$method($this->db, ...array_merge($args, array($this->settings, $this->config)));
			return true;
		}catch(Throwable $e){
			error_log('Pouch: '.$method.' email from plugin '.$this->plugin_id.' failed: '.$e->getMessage());
			return false;
		}
	}
}

//A request to /plugins/{id}
final class PouchPluginRequest{
	const MAX_BODY = 1048576;

	public $method;
	public $query;
	//Header names are lowercase
	public $headers;
	public $body;
	//From HTTP Basic authentication, when the request used it
	public $username;
	public $password;
	//What follows /plugins/{id}/ in the address, such as "check", or ''
	public $path;
	//The caller's IP address, as the web server saw it
	public $ip;

	public function __construct($method, array $query = array(), array $headers = array(), $body = '', $username = null, $password = null, $path = '', $ip = ''){
		$this->method = strtoupper((string)$method);
		$this->query = $query;
		$this->headers = array_change_key_case($headers, CASE_LOWER);
		$this->body = (string)$body;
		$this->username = $username;
		$this->password = $password;
		$this->path = trim((string)$path, '/');
		$this->ip = (string)$ip;
	}

	//This request. Returns null when the body is over MAX_BODY.
	public static function fromGlobals($path = ''){
		return self::fromPooch(PoochRequest::current(), $_GET, $path, $_SERVER['REMOTE_ADDR'] ?? '');
	}

	//A request read through Pooch's PoochRequest (PoochRequest::fromServer() in
	//tests). Returns null when the body is over MAX_BODY.
	public static function fromPooch(PoochRequest $request, array $query, $path = '', $ip = ''){
		$body = $request->body(self::MAX_BODY);
		if($body === null){
			return null;
		}
		list($username, $password) = $request->basicAuth() ?? array(null, null);
		return new self($request->method(), $query, $request->headers(), $body, $username, $password, $path, $ip);
	}

	//The plugin id and the rest of an address such as /plugins/{id}/check, with
	//the folder Pouch is served from (if any) left off: array($id, $path), or
	//array(null, '') when it isn't one. Pooch's routes give a controller only
	//the last part of the address, so it's read here.
	public static function split($request_path, $folder = ''){
		$parts = array_values(array_filter(explode('/', (string)$request_path), 'strlen'));
		$parts = array_slice($parts, count(array_filter(explode('/', (string)$folder), 'strlen')));
		if(count($parts) < 2 || $parts[0] !== 'plugins'){
			return array(null, '');
		}
		return array($parts[1], implode('/', array_slice($parts, 2)));
	}

	//A query string value, or null
	public function query($name){
		$value = $this->query[$name] ?? null;
		return is_string($value) ? $value : null;
	}

	public function header($name){
		return $this->headers[strtolower($name)] ?? null;
	}
}

//What a plugin answers a request with
final class PouchPluginResponse{
	public $status;
	public $body;
	public $headers;

	public function __construct($status, $body = '', array $headers = array()){
		$this->status = (int)$status;
		$this->body = (string)$body;
		$this->headers = $headers;
	}

	public static function text($status, $body){
		return new self($status, $body, array('Content-Type' => 'text/plain; charset=utf-8'));
	}

	public static function xml($body, $status = 200){
		return new self($status, $body, array('Content-Type' => 'application/xml; charset=utf-8'));
	}

	public static function json($data, $status = 200){
		return new self($status, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), array('Content-Type' => 'application/json'));
	}

	public function withHeader($name, $value){
		$this->headers[$name] = $value;
		return $this;
	}
}

//A plugin's rows of one kind, each found by its key (up to 191 characters),
//with an array of data (up to 64 KB as JSON) and, when it belongs to a
//purchase, the order item's id. Use a hash as the key for anything secret,
//such as a license key, so the database never holds the key itself.
final class PouchPluginRecords{
	const MAX_DATA = 65535;
	private $db;
	private $plugin_id;
	private $kind;

	public function __construct($db, $plugin_id, $kind){
		if(!is_string($kind) || preg_match('/^[a-z0-9_]{1,32}$/', $kind) !== 1){
			throw new InvalidArgumentException('Pouch: a record kind is a-z, 0-9 and _, up to 32 characters.');
		}
		$this->db = $db;
		$this->plugin_id = $plugin_id;
		$this->kind = $kind;
	}

	//The record: array('key', 'data', 'order_item_id', 'created_at',
	//'updated_at'), or null
	public function get($key){
		$this->where($key);
		$row = $this->db->getOne('plugin_records');
		return $row ? self::read($row) : null;
	}

	//Saves a new record. Returns false, changing nothing, when one has this key
	//already, so two requests at once can't both make it.
	public function add($key, array $data, $order_item_id = null){
		$now = date('Y-m-d H:i:s');
		try{
			$this->db->insert('plugin_records', $this->row($key, $data, $order_item_id) + array('created_at' => $now, 'updated_at' => $now));
		}catch(mysqli_sql_exception $e){
			if($e->getCode() === 1062){
				return false;
			}
			throw $e;
		}
		return true;
	}

	//Saves the record, replacing its data (and order item) if there is one
	public function put($key, array $data, $order_item_id = null){
		$row = $this->row($key, $data, $order_item_id);
		$now = date('Y-m-d H:i:s');
		$this->db->rawQuery('INSERT INTO plugin_records (plugin_id, kind, record_key, order_item_id, data, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE order_item_id = VALUES(order_item_id), data = VALUES(data), updated_at = VALUES(updated_at)',
			array($row['plugin_id'], $row['kind'], $row['record_key'], $row['order_item_id'], $row['data'], $now, $now));
	}

	//True when there was a record to delete
	public function delete($key){
		$this->where($key);
		$this->db->delete('plugin_records');
		return $this->db->count > 0;
	}

	//A purchase's records, oldest first
	public function forItem($order_item_id){
		$this->db->where('plugin_id', $this->plugin_id);
		$this->db->where('kind', $this->kind);
		$this->db->where('order_item_id', (int)$order_item_id);
		$this->db->orderBy('id', 'asc');
		return array_map(array(self::class, 'read'), $this->db->get('plugin_records', 500));
	}

	//The latest records, newest first
	public function latest($limit = 50, $offset = 0){
		$this->db->where('plugin_id', $this->plugin_id);
		$this->db->where('kind', $this->kind);
		$this->db->orderBy('id', 'desc');
		return array_map(array(self::class, 'read'), $this->db->get('plugin_records', array(max(0, (int)$offset), max(1, min(500, (int)$limit)))));
	}

	public function count(){
		$this->db->where('plugin_id', $this->plugin_id);
		$this->db->where('kind', $this->kind);
		return (int)$this->db->getValue('plugin_records', 'COUNT(*)');
	}

	private function where($key){
		$this->db->where('plugin_id', $this->plugin_id);
		$this->db->where('kind', $this->kind);
		$this->db->where('record_key', self::key($key));
	}

	private function row($key, array $data, $order_item_id){
		$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		if(strlen($json) > self::MAX_DATA){
			throw new InvalidArgumentException('Pouch: a plugin record\'s data is over 64 KB.');
		}
		return array('plugin_id' => $this->plugin_id, 'kind' => $this->kind, 'record_key' => self::key($key),
			'order_item_id' => $order_item_id === null ? null : (int)$order_item_id, 'data' => $json);
	}

	private static function key($key){
		if(!is_string($key) || $key === '' || mb_strlen($key) > 191){
			throw new InvalidArgumentException('Pouch: a plugin record\'s key is a string of 1 to 191 characters.');
		}
		return $key;
	}

	private static function read(array $row){
		$data = json_decode((string)$row['data'], true);
		return array('key' => $row['record_key'], 'data' => is_array($data) ? $data : array(),
			'order_item_id' => $row['order_item_id'] === null ? null : (int)$row['order_item_id'],
			'created_at' => $row['created_at'], 'updated_at' => $row['updated_at']);
	}
}

final class PouchPlugins{
	const ID_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';
	const FIELD_TYPES = array('text', 'secret', 'checkbox', 'select');
	//Seconds to wait after each failed try; after the last, the event fails
	const RETRY_DELAYS = array(60, 300, 1800, 7200, 43200);
	//How long one run has an event before another run may take it
	const CLAIM_SECONDS = 600;

	//The plugins folder (set from $config['pouch_plugins_dir'] in lib/autoload.php)
	public static $dir = null;
	//When false (in tests), queued events wait for the job instead of running
	//as the request ends
	public static $run_on_shutdown = true;
	private static $available = null;
	private static $rows = null;
	private static $instances = array();
	private static $queued = array();
	private static $shutdown_registered = false;

	//Every plugin folder with a plugin.json, by id: id, name, description,
	//version, author, url, class, dir, and error (why it can't be used) or null
	public static function available(){
		if(self::$available !== null && self::$available[0] === self::$dir){
			return self::$available[1];
		}
		$plugins = array();
		$root = self::$dir;
		foreach(is_string($root) && is_dir($root) ? scandir($root) : array() as $id){
			$dir = $root.'/'.$id;
			if(preg_match(self::ID_PATTERN, $id) !== 1 || !is_file($dir.'/plugin.json')){
				continue;
			}
			$manifest = json_decode((string)file_get_contents($dir.'/plugin.json'), true);
			$error = null;
			if(!is_array($manifest)){
				$manifest = array();
				$error = 'Its plugin.json isn\'t valid JSON.';
			}
			$text = function($key, $max) use ($manifest){
				return is_string($manifest[$key] ?? null) ? mb_substr(trim($manifest[$key]), 0, $max) : '';
			};
			$class = $text('class', 100);
			if($error === null && $text('name', 60) === ''){
				$error = 'Its plugin.json needs a "name".';
			}elseif($error === null && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class) !== 1){
				$error = 'Its plugin.json needs a "class": the name of the plugin\'s PHP class.';
			}elseif($error === null && !is_file($dir.'/plugin.php')){
				$error = 'It has no plugin.php.';
			}
			$url = $text('url', 300);
			$plugins[$id] = array(
				'id' => $id,
				'name' => $text('name', 60) !== '' ? $text('name', 60) : $id,
				'description' => $text('description', 300),
				'version' => $text('version', 20),
				'author' => $text('author', 100),
				'url' => preg_match('#^https?://#i', $url) === 1 ? $url : '',
				'class' => $class,
				'dir' => $dir,
				'error' => $error,
			);
		}
		uasort($plugins, function($a, $b){
			return strcasecmp($a['name'], $b['name']);
		});
		self::$available = array($root, $plugins);
		return $plugins;
	}

	public static function manifest($id){
		return self::available()[$id] ?? null;
	}

	//The plugin's object. Throws PouchPluginException when it can't be loaded.
	public static function load($db, $id){
		if(isset(self::$instances[$id])){
			return self::$instances[$id];
		}
		$manifest = is_string($id) ? self::manifest($id) : null;
		if($manifest === null){
			throw new PouchPluginException('There\'s no plugin called “'.$id.'” in the plugins folder.');
		}
		if($manifest['error'] !== null){
			throw new PouchPluginException($manifest['error']);
		}
		$class = $manifest['class'];
		$file = realpath($manifest['dir'].'/plugin.php');
		if(!class_exists($class, false)){
			try{
				(static function($file){
					require_once $file;
				})($file);
			}catch(Throwable $e){
				throw new PouchPluginException('Its code has an error: '.$e->getMessage(), 0, $e);
			}
		}
		if(!class_exists($class, false) || !is_subclass_of($class, 'PouchPlugin')){
			throw new PouchPluginException('Its plugin.php needs a class '.$class.' that extends PouchPlugin.');
		}
		if((new ReflectionClass($class))->getFileName() !== $file){
			throw new PouchPluginException('Another plugin, or Pouch, already has a class called '.$class.'. Rename this plugin\'s class.');
		}
		$row = self::row($db, $id);
		$settings = json_decode((string)($row['settings'] ?? ''), true);
		$plugin = new $class($id, $manifest, $manifest['dir'], is_array($settings) ? $settings : array());
		self::$instances[$id] = $plugin;
		return $plugin;
	}

	//Saved rows from the plugins table, by id
	public static function rows($db){
		if(self::$rows === null){
			$rows = array();
			foreach($db->get('plugins') as $row){
				$rows[$row['slug']] = $row;
			}
			self::$rows = $rows;
		}
		return self::$rows;
	}

	public static function row($db, $id){
		return self::rows($db)[$id] ?? null;
	}

	//Forgets what was read this request, after a change (and between tests)
	public static function forget(){
		self::$available = null;
		self::$rows = null;
		self::$instances = array();
		self::$payment_providers = null;
	}

	public static function isEnabled($db, $id){
		$row = self::row($db, $id);
		return $row !== null && (int)$row['enabled'] === 1;
	}

	//The plugins that are on, by id. One that can't be loaded is skipped and
	//logged, so a broken plugin can't break the store.
	public static function enabled($db){
		try{
			$rows = self::rows($db);
		}catch(Throwable $e){
			error_log('Pouch: plugins aren\'t available: '.$e->getMessage());
			return array();
		}
		$plugins = array();
		foreach($rows as $id => $row){
			if(!(int)$row['enabled']){
				continue;
			}
			try{
				$plugins[$id] = self::load($db, $id);
			}catch(Throwable $e){
				error_log('Pouch: plugin '.$id.' skipped: '.$e->getMessage());
			}
		}
		return $plugins;
	}

	//The plugin if it's on and loads, otherwise null
	public static function enabledPlugin($db, $id){
		if(!is_string($id) || preg_match(self::ID_PATTERN, $id) !== 1){
			return null;
		}
		return self::enabled($db)[$id] ?? null;
	}

	//What plugins that are on show the buyer of a software purchase (see
	//PouchPlugin::purchaseDetails), as a list of array('label', 'value', 'hint')
	//of plain text. A plugin that fails is left out and logged.
	public static function purchaseDetails($db, array $purchase, array $settings, array $config){
		$details = array();
		foreach(self::enabled($db) as $plugin){
			try{
				$rows = $plugin->purchaseDetails($purchase, new PouchPluginContext($db, $plugin->id, $settings, $config));
			}catch(Throwable $e){
				error_log('Pouch: plugin '.$plugin->id.' couldn\'t give details for order item '.$purchase['item_id'].': '.$e->getMessage());
				continue;
			}
			foreach(is_array($rows) ? $rows : array() as $row){
				$label = is_array($row) && is_scalar($row['label'] ?? null) ? trim((string)$row['label']) : '';
				$value = is_array($row) && is_scalar($row['value'] ?? null) ? (string)$row['value'] : '';
				if($label === '' || $value === ''){
					continue;
				}
				$details[] = array('label' => $label, 'value' => $value, 'hint' => is_scalar($row['hint'] ?? null) ? (string)$row['hint'] : '');
			}
		}
		return $details;
	}

	//The events a plugin listens for that Pouch sends, with their methods
	//Payment provider ids plugins can't use
	const RESERVED_PAYMENT_IDS = array('manual', 'store_credit', 'stripe', 'paypal');
	private static $payment_providers = null;

	//The payment providers that enabled plugins add, as id => array('provider'
	//=> the object, 'plugin' => the plugin's id). A plugin that fails, or a
	//provider with a bad or taken id, is left out and logged, so it can't break
	//checkout. Read once per request.
	public static function paymentProviders($db, array $config){
		if(self::$payment_providers !== null){
			return self::$payment_providers;
		}
		$found = array();
		foreach(self::enabled($db) as $plugin){
			try{
				$providers = $plugin->paymentProviders(new PouchPluginContext($db, $plugin->id, PouchSettings::all($db), $config));
			}catch(Throwable $e){
				error_log('Pouch: plugin '.$plugin->id.' couldn\'t list its payment providers: '.$e->getMessage());
				continue;
			}
			foreach(is_array($providers) ? $providers : array() as $provider){
				$id = $provider instanceof PouchPaymentProvider ? $provider->id() : null;
				if($id === null || preg_match('/^[a-z0-9][a-z0-9_-]{0,19}$/', $id) !== 1 || in_array($id, self::RESERVED_PAYMENT_IDS, true) || isset($found[$id])){
					error_log('Pouch: plugin '.$plugin->id.' offered a payment provider that was left out: it must implement PouchPaymentProvider, with an id of up to 20 lowercase letters, digits, - and _ that no other provider uses.');
					continue;
				}
				$found[$id] = array('provider' => $provider, 'plugin' => $plugin->id);
			}
		}
		return self::$payment_providers = $found;
	}

	public static function eventsOf(PouchPlugin $plugin){
		$events = array();
		foreach((array)$plugin->events() as $event => $method){
			if(isset(PouchWebhooks::EVENTS[$event]) && is_string($method) && method_exists($plugin, $method)){
				$events[$event] = $method;
			}
		}
		return $events;
	}

	//True when a plugin that's on listens for $event
	public static function wants($db, $event){
		foreach(self::enabled($db) as $plugin){
			if(isset(self::eventsOf($plugin)[$event])){
				return true;
			}
		}
		return false;
	}

	//Queues $event for every plugin that's on and listens for it. Called with
	//the change that caused it, inside its transaction, so a change that's
	//rolled back queues nothing. Returns how many were queued.
	public static function queue($db, $event, array $data){
		$payload = null;
		$count = 0;
		foreach(self::enabled($db) as $id => $plugin){
			if(!isset(self::eventsOf($plugin)[$event])){
				continue;
			}
			$payload = $payload ?? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
			$now = date('Y-m-d H:i:s');
			$row_id = (int)$db->insert('plugin_events', array(
				'plugin' => $id,
				'event' => $event,
				'payload' => $payload,
				'status' => 'pending',
				'attempts' => 0,
				'next_attempt_at' => $now,
				'created_at' => $now,
			));
			self::runLater($db, $row_id);
			$count++;
		}
		return $count;
	}

	private static function runLater($db, $event_id){
		self::$queued[] = (int)$event_id;
		if(self::$run_on_shutdown && !self::$shutdown_registered){
			self::$shutdown_registered = true;
			register_shutdown_function(array(self::class, 'runQueued'), $db);
		}
	}

	//Runs what this request queued, after the response has gone to the browser
	//when the server allows it. An event whose transaction was rolled back no
	//longer exists, so it's skipped.
	public static function runQueued($db){
		global $config;
		$ids = self::$queued;
		self::$queued = array();
		if(count($ids) === 0){
			return;
		}
		if(function_exists('fastcgi_finish_request')){
			fastcgi_finish_request();
		}elseif(function_exists('litespeed_finish_request')){
			litespeed_finish_request();
		}
		try{
			foreach($ids as $id){
				self::attempt($db, $id, (array)$config);
			}
		}catch(Throwable $e){
			error_log('Pouch: plugin events failed: '.$e->getMessage());
		}
	}

	//Runs events that are due (the run_plugin_events job). Returns
	//array($handled, $failed).
	public static function retry($db, array $config, $limit = 200){
		$db->where('status', 'pending');
		$db->where('next_attempt_at', date('Y-m-d H:i:s'), '<=');
		$db->orderBy('id', 'asc');
		$handled = 0;
		$failed = 0;
		foreach($db->get('plugin_events', $limit, array('id')) as $row){
			$result = self::attempt($db, (int)$row['id'], $config);
			if($result === true){
				$handled++;
			}elseif($result === false){
				$failed++;
			}
		}
		return array($handled, $failed);
	}

	//Hands one queued event to its plugin. Returns true when the plugin handled
	//it, false when it failed, or null when it wasn't due, another process took
	//it, or the plugin is off or no longer listens for it.
	public static function attempt($db, $event_id, array $config){
		$now = date('Y-m-d H:i:s');
		//Claim it, so the job and a request never run the same event at once. A
		//claim lasts CLAIM_SECONDS; its end time also marks it as this run's, so a
		//run that outlasts its claim can't overwrite what a later run recorded.
		$claim = date('Y-m-d H:i:s', time() + self::CLAIM_SECONDS);
		$db->where('id', (int)$event_id);
		$db->where('status', 'pending');
		$db->where('next_attempt_at', $now, '<=');
		$db->update('plugin_events', array('next_attempt_at' => $claim));
		if($db->count !== 1){
			return null;
		}
		$db->where('id', (int)$event_id);
		$row = $db->getOne('plugin_events');

		$plugin = self::enabledPlugin($db, $row['plugin']);
		$method = $plugin === null ? null : (self::eventsOf($plugin)[$row['event']] ?? null);
		if($method === null){
			$db->where('id', (int)$event_id);
			$db->where('status', 'pending');
			$db->where('next_attempt_at', $claim);
			$db->update('plugin_events', array('status' => 'skipped', 'next_attempt_at' => null, 'completed_at' => date('Y-m-d H:i:s'),
				'last_error' => $plugin === null ? 'The plugin was turned off or removed before this ran.' : 'The plugin no longer listens for this event.'));
			return null;
		}

		$error = null;
		try{
			$data = json_decode($row['payload'], true);
			$plugin->$method(is_array($data) ? $data : array(), new PouchPluginContext($db, $row['plugin'], PouchSettings::all($db), $config, $row['id']));
		}catch(Throwable $e){
			$error = trim($e->getMessage()) !== '' ? $e->getMessage() : get_class($e);
		}
		$attempts = (int)$row['attempts'] + 1;
		$changes = array('attempts' => $attempts, 'last_error' => $error === null ? null : mb_substr($error, 0, 255));
		if($error === null){
			$changes += array('status' => 'done', 'completed_at' => date('Y-m-d H:i:s'), 'next_attempt_at' => null);
		}elseif($attempts > count(self::RETRY_DELAYS)){
			$changes += array('status' => 'failed', 'next_attempt_at' => null);
		}else{
			$changes['next_attempt_at'] = date('Y-m-d H:i:s', time() + self::RETRY_DELAYS[$attempts - 1]);
		}
		$db->where('id', (int)$event_id);
		$db->where('status', 'pending');
		$db->where('next_attempt_at', $claim);
		$db->update('plugin_events', $changes);
		if($db->count !== 1){
			//The claim ran out and another run took the event: its result stands
			return null;
		}
		return $error === null;
	}

	//Runs a failed event again from the start
	public static function rerun($db, array $event){
		$db->where('id', (int)$event['id']);
		$db->where('status', 'failed');
		$db->update('plugin_events', array('status' => 'pending', 'attempts' => 0, 'next_attempt_at' => date('Y-m-d H:i:s'), 'last_error' => null));
		if($db->count === 1){
			self::runLater($db, $event['id']);
			return true;
		}
		return false;
	}

	//A plugin's latest events, newest first
	public static function recentEvents($db, $id, $limit = 20){
		$db->where('plugin', $id);
		$db->orderBy('id', 'desc');
		return $db->get('plugin_events', $limit);
	}

	//The plugin's settings fields, checked, with every key filled in
	public static function fields(PouchPlugin $plugin){
		$fields = array();
		foreach((array)$plugin->settingsFields() as $name => $field){
			if(!is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name) !== 1 || !is_array($field) || !is_string($field['label'] ?? null)){
				continue;
			}
			$type = in_array($field['type'] ?? 'text', self::FIELD_TYPES, true) ? ($field['type'] ?? 'text') : 'text';
			$options = array();
			foreach(is_array($field['options'] ?? null) ? $field['options'] : array() as $value => $label){
				$options[(string)$value] = (string)$label;
			}
			$fields[$name] = array(
				'label' => $field['label'],
				'type' => $type,
				'hint' => is_string($field['hint'] ?? null) ? $field['hint'] : '',
				'options' => $options,
				'default' => $field['default'] ?? ($type === 'checkbox' ? false : ''),
				'required' => ($field['required'] ?? false) === true,
				'max' => max(1, (int)($field['max'] ?? 200)),
				'min' => max(0, (int)($field['min'] ?? 0)),
			);
		}
		return $fields;
	}

	//Checks a plugin's settings form against its fields and its own rules.
	//$saved are the settings it has now (a blank secret keeps the saved one).
	//Returns array($clean, $errors).
	public static function validateSettings(PouchPlugin $plugin, array $input, array $saved){
		$clean = array();
		$errors = array();
		foreach(self::fields($plugin) as $name => $field){
			$value = $input[$name] ?? null;
			if($field['type'] === 'checkbox'){
				$clean[$name] = in_array($value, array('1', 'on', 'true'), true);
				continue;
			}
			if($field['type'] === 'select'){
				$value = is_string($value) ? $value : '';
				if(!isset($field['options'][$value])){
					if($value !== '' || $field['required']){
						$errors[$name] = 'Choose one of the options.';
					}
					$value = (string)$field['default'];
				}
				$clean[$name] = $value;
				continue;
			}
			$value = PouchText::input(is_string($value) ? $value : '');
			if($field['type'] === 'secret' && $value === '' && is_string($saved[$name] ?? null)){
				$value = $saved[$name];
			}
			$length = PouchText::length($value);
			if($value === '' && $field['required']){
				$errors[$name] = 'Fill in '.$field['label'].'.';
			}elseif($length > $field['max']){
				$errors[$name] = 'Keep it to '.$field['max'].' characters or fewer.';
			}elseif($value !== '' && $length < $field['min']){
				$errors[$name] = 'Use at least '.$field['min'].' characters.';
			}
			$clean[$name] = $value;
		}
		foreach((array)$plugin->validateSettings($clean) as $name => $message){
			if(isset($clean[$name]) && !isset($errors[$name]) && is_string($message)){
				$errors[$name] = $message;
			}
		}
		return array($clean, $errors);
	}

	//The required settings that are still empty, by name => label. A plugin
	//can't be turned on until they're filled in.
	public static function missingSettings(PouchPlugin $plugin){
		$missing = array();
		foreach(self::fields($plugin) as $name => $field){
			$value = $plugin->setting($name);
			if($field['required'] && ($value === null || $value === '' || $value === false)){
				$missing[$name] = $field['label'];
			}
		}
		return $missing;
	}

	public static function saveSettings($db, $id, array $clean){
		self::upsert($db, $id, array('settings' => json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
	}

	public static function setEnabled($db, $id, $enabled){
		self::upsert($db, $id, array('enabled' => $enabled ? 1 : 0));
	}

	//The plugin's own saved values
	public static function state($db, $id){
		$db->where('slug', $id);
		$state = json_decode((string)$db->getValue('plugins', 'state'), true);
		return is_array($state) ? $state : array();
	}

	public static function stateOnce($db, $id, $name, $value){
		if(!is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name) !== 1 || !is_scalar($value)){
			throw new InvalidArgumentException('Pouch: a state name is a-z, 0-9 and _, and its value a string or number.');
		}
		if(self::row($db, $id) === null){
			self::upsert($db, $id, array());
		}
		$db->rawQuery('UPDATE plugins SET state = JSON_SET(COALESCE(NULLIF(state, \'\'), \'{}\'), \'$.'.$name.'\', ?), updated_at = ?
			WHERE slug = ? AND JSON_EXTRACT(COALESCE(NULLIF(state, \'\'), \'{}\'), \'$.'.$name.'\') IS NULL', array($value, date('Y-m-d H:i:s'), $id));
		return self::state($db, $id)[$name] ?? null;
	}

	public static function saveState($db, $id, array $changes){
		self::upsert($db, $id, array('state' => json_encode(array_merge(self::state($db, $id), $changes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
	}

	private static function upsert($db, $id, array $changes){
		if(preg_match(self::ID_PATTERN, (string)$id) !== 1){
			throw new InvalidArgumentException('Pouch: invalid plugin id.');
		}
		$now = date('Y-m-d H:i:s');
		$db->where('slug', $id);
		if($db->getValue('plugins', 'COUNT(*)') > 0){
			$db->where('slug', $id);
			$db->update('plugins', $changes + array('updated_at' => $now));
		}else{
			$db->insert('plugins', $changes + array('slug' => $id, 'enabled' => 0, 'created_at' => $now, 'updated_at' => $now));
		}
		self::forget();
	}
}
?>
