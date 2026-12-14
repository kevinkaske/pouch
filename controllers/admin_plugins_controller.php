<?php
//Plugins: turn them on and off, and fill in their settings. Owners only
//(PouchRoles), since a plugin can reach every order and customer.
class AdminPluginsController extends AdminController{
	public $post_only_actions = array('update', 'enable', 'disable', 'rerun');

	//GET /admin/plugins
	function index(){
		$plugins = array();
		foreach(PouchPlugins::available() as $id => $manifest){
			$plugins[$id] = $manifest + array('enabled' => PouchPlugins::isEnabled($this->db, $id), 'load_error' => $this->loadError($id));
		}
		//Plugins that are on but whose folder was removed
		$missing = array();
		foreach(PouchPlugins::rows($this->db) as $id => $row){
			if((int)$row['enabled'] && !isset($plugins[$id])){
				$missing[] = $id;
			}
		}
		$this->values['plugins'] = $plugins;
		$this->values['missing'] = $missing;
		$this->values['plugins_dir'] = PouchPlugins::$dir;
		$this->title('Plugins');
	}

	//GET /admin/plugins/{id}
	function show(){
		list($manifest, $plugin) = $this->findPlugin();
		$this->page($manifest, $plugin, $plugin === null ? array() : $plugin->settings(), array());
	}

	//POST /admin/plugins/update/{id}
	function update(){
		list($manifest, $plugin) = $this->findPlugin();
		if($plugin === null){
			$this->redirect('/admin/plugins/'.$manifest['id']);
		}
		$input = is_array($_POST['settings'] ?? null) ? $_POST['settings'] : array();
		list($clean, $errors) = PouchPlugins::validateSettings($plugin, $input, $plugin->settings());
		if(count($errors) > 0){
			$this->page($manifest, $plugin, $clean, $errors);
			return;
		}
		PouchPlugins::saveSettings($this->db, $manifest['id'], $clean);
		flash('notice', $manifest['name'].' settings were saved.');
		$this->redirect('/admin/plugins/'.$manifest['id']);
	}

	//POST /admin/plugins/enable/{id}
	function enable(){
		list($manifest, $plugin) = $this->findPlugin();
		if($plugin === null){
			flash('error', $manifest['name'].' can\'t be turned on until it loads. See the problem below.');
			$this->redirect('/admin/plugins/'.$manifest['id']);
		}
		$missing = PouchPlugins::missingSettings($plugin);
		if(count($missing) > 0){
			flash('error', 'Fill in '.self::listOf(array_values($missing)).' and save, then turn '.$manifest['name'].' on.');
			$this->redirect('/admin/plugins/'.$manifest['id']);
		}
		PouchPlugins::setEnabled($this->db, $manifest['id'], true);
		flash('notice', $manifest['name'].' is on.');
		$this->redirect('/admin/plugins/'.$manifest['id']);
	}

	//POST /admin/plugins/disable/{id}. Works for a plugin whose folder is gone, too.
	function disable(){
		$id = (string)$this->id;
		if(preg_match(PouchPlugins::ID_PATTERN, $id) !== 1 || PouchPlugins::row($this->db, $id) === null){
			$this->notFound();
		}
		PouchPlugins::setEnabled($this->db, $id, false);
		$manifest = PouchPlugins::manifest($id);
		flash('notice', ($manifest['name'] ?? $id).' is off. Its settings are kept.');
		$this->redirect($manifest === null ? '/admin/plugins' : '/admin/plugins/'.$id);
	}

	//POST /admin/plugins/rerun/{event id}
	function rerun(){
		$event = $this->findOr404('plugin_events');
		if(PouchPlugins::rerun($this->db, $event)){
			flash('notice', 'The event will run again now.');
		}else{
			flash('error', 'Only failed events can run again.');
		}
		$this->redirect('/admin/plugins/'.$event['plugin'].'#activity-heading');
	}

	//array($manifest, $plugin), where $plugin is null when it can't be loaded
	private function findPlugin(){
		$id = (string)$this->id;
		$manifest = preg_match(PouchPlugins::ID_PATTERN, $id) === 1 ? PouchPlugins::manifest($id) : null;
		if($manifest === null){
			$this->notFound();
		}
		try{
			return array($manifest, PouchPlugins::load($this->db, $id));
		}catch(Throwable $e){
			return array($manifest, null);
		}
	}

	private function loadError($id){
		try{
			PouchPlugins::load($this->db, $id);
			return null;
		}catch(Throwable $e){
			return $e->getMessage();
		}
	}

	private function page(array $manifest, ?PouchPlugin $plugin, array $values, array $errors){
		$context = new PouchPluginContext($this->db, $manifest['id'], $this->settings, $this->config);
		$this->values['manifest'] = $manifest;
		$this->values['plugin'] = $plugin;
		$this->values['load_error'] = $plugin === null ? $this->loadError($manifest['id']) : null;
		$this->values['enabled'] = PouchPlugins::isEnabled($this->db, $manifest['id']);
		$this->values['fields'] = $plugin === null ? array() : PouchPlugins::fields($plugin);
		$this->values['values'] = $values;
		$this->values['saved'] = $plugin === null ? array() : $plugin->settings();
		$this->values['errors'] = $errors;
		$this->values['details'] = array();
		$this->values['steps'] = array();
		if($plugin !== null){
			//A plugin's own page code shouldn't stop its settings from showing
			try{
				$this->values['details'] = array_values(array_filter((array)$plugin->adminDetails($context), 'is_array'));
				$this->values['steps'] = array_values(array_filter((array)$plugin->setupSteps($context), 'is_string'));
			}catch(Throwable $e){
				error_log('Pouch: plugin '.$manifest['id'].' admin details failed: '.$e->getMessage());
			}
		}
		$this->values['listens'] = $plugin === null ? array() : array_keys(PouchPlugins::eventsOf($plugin));
		$this->values['events'] = PouchPlugins::recentEvents($this->db, $manifest['id']);
		$this->title($manifest['name']);
	}

	//"A", "A and B", "A, B and C"
	private static function listOf(array $items){
		$last = array_pop($items);
		return count($items) > 0 ? implode(', ', $items).' and '.$last : (string)$last;
	}
}
?>
