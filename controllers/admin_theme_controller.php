<?php
//The storefront's look: theme, accent color, homepage banner and footer
class AdminThemeController extends AdminController{
	public $post_only_actions = array('update');

	//GET /admin/theme
	function index(){
		$this->form($this->settings, array());
	}

	//POST /admin/theme/update, multipart with an optional hero_image_file
	function update(){
		list($clean, $errors) = PouchThemes::validate($_POST, $this->config['pouch_themes_dir']);
		$files = PouchImages::storeFiles($this->config);
		$saved = array();
		if(count($errors) === 0){
			list($saved, $errors) = PouchStoreImages::upload($files, array('hero_image' => 'hero_image_file'), ROOT.'/public');
		}
		if(count($errors) === 0){
			PouchSettings::save($this->db, array_merge($clean, $saved));
			PouchStoreImages::replaced($files, $this->settings, $saved);
			flash('notice', 'Your theme was saved.');
			$this->redirect('/admin/theme');
		}
		$this->form(array_merge($this->settings, $clean), $errors);
	}

	private function form(array $values, array $errors){
		$this->values['themes'] = PouchThemes::all($this->config['pouch_themes_dir']);
		//A developer theme that was removed shows as Classic, which the store now uses
		if(!isset($this->values['themes'][$values['store_theme']])){
			$values['store_theme'] = PouchThemes::DEFAULT_THEME;
		}
		$this->values['fields'] = $values;
		$this->values['errors'] = $errors;
		$this->title('Theme');
	}
}
?>
