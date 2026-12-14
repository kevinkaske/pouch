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
		list($clean, $errors) = PouchThemes::validate($_POST, $this->config['pouch_themes_dir'], $this->settings);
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
		$themes = PouchThemes::all($this->config['pouch_themes_dir']);
		//A developer theme that was removed shows as Classic, which the store now uses
		if(!isset($themes[$values['store_theme']])){
			$values['store_theme'] = PouchThemes::DEFAULT_THEME;
		}
		//Each theme with its light and dark color fields, its colors (as typed, for
		//the chosen theme after an error) and the tokens its swatch and preview use
		foreach($themes as $id => $theme){
			foreach(array('light' => 'colors', 'dark' => 'dark_colors') as $mode => $key){
				$saved = PouchThemes::colors($theme, $this->settings, $mode);
				$colors = $id === $values['store_theme'] && isset($values[$key]) ? $values[$key] : $saved;
				$themes[$id][$mode.'_fields'] = PouchThemes::colorFields($theme, $mode);
				$themes[$id][$mode.'_colors'] = $colors;
				$themes[$id][$mode.'_tokens'] = PouchThemes::colorTokens($theme, count(PouchThemes::checkColors($theme, $colors, $mode)) === 0 ? $colors : $saved, $mode);
			}
			//Layout tokens (corners, fonts) for the preview
			$themes[$id]['layout_tokens'] = array_diff_key(array_merge(array('--store-radius' => '8px', '--store-button-radius' => '6px', '--store-heading-font' => 'inherit', '--store-heading-weight' => '700'), $theme['tokens']), $themes[$id]['light_tokens']);
		}
		$values += array('store_color_mode' => 'light', 'store_color_switch' => '0');
		$this->values['themes'] = $themes;
		$this->values['fields'] = $values;
		$this->values['errors'] = $errors;
		$this->title('Theme');
	}
}
?>
