<?php
//Serves the active developer theme's theme.css. Theme files live outside
//public/, next to the theme's views. Sessionless (config sessionless_paths).
class ThemeController extends ApplicationController{
	//GET /theme.css?v={version}
	function css(){
		$theme = PouchThemes::active($this->settings, $this->config['pouch_themes_dir']);
		if($theme['css'] === null){
			$this->notFound();
		}
		header('Content-Type: text/css; charset=utf-8');
		header('X-Content-Type-Options: nosniff');
		//The URL changes with the file, so a versioned request can be kept a long time
		$versioned = ($this->query_string['v'] ?? '') === PouchThemes::cssVersion($theme);
		header('Cache-Control: '.($versioned ? 'public, max-age=31536000, immutable' : 'no-cache'));
		$this->halt(200, file_get_contents($theme['css']));
	}
}
?>
