<?php
//Requests to /plugins/{id}, answered by the plugin when it's on
//(docs/PLUGINS.md). Services such as ShipStation call these, so they have no
//session or CSRF token: each plugin checks who's calling.
class PluginsController extends ApplicationController{
	public $csrf_exempt_actions = array('endpoint');

	//Any method /plugins/{id}
	function endpoint(){
		header('Cache-Control: no-store');
		$plugin = PouchPlugins::enabledPlugin($this->db, (string)$this->id);
		if($plugin === null){
			$this->reply(PouchPluginResponse::text(404, 'Not found'));
		}
		$request = PouchPluginRequest::fromGlobals();
		if($request === null){
			$this->reply(PouchPluginResponse::text(413, 'The request is too large.'));
		}
		try{
			$response = $plugin->handleRequest($request, new PouchPluginContext($this->db, $plugin->id, $this->settings, $this->config));
		}catch(Throwable $e){
			error_log('Pouch: plugin '.$plugin->id.' failed to answer a request: '.$e->getMessage());
			$response = null;
		}
		if(!($response instanceof PouchPluginResponse)){
			$response = PouchPluginResponse::text(500, 'The plugin couldn\'t answer this request.');
		}
		$this->reply($response);
	}

	private function reply(PouchPluginResponse $response){
		foreach($response->headers as $name => $value){
			//Only plain header names and one-line values
			if(is_string($name) && preg_match('/^[A-Za-z0-9-]{1,64}$/', $name) === 1 && preg_match('/[\r\n\0]/', (string)$value) !== 1){
				header($name.': '.$value);
			}
		}
		$this->halt($response->status >= 100 && $response->status < 600 ? $response->status : 500, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' ? '' : $response->body);
	}
}
?>
