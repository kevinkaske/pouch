<?php
//The storefront's look: theme, accent color, logo, homepage banner and footer
class AdminThemeController extends AdminController{
	public $post_only_actions = array('update');

	//GET /admin/theme
	function index(){
		$this->form($this->settings, array());
	}

	//POST /admin/theme/update, multipart with optional logo and hero_image files
	function update(){
		list($clean, $errors) = PouchThemes::validate($_POST, $this->config['pouch_themes_dir']);
		$dir = $this->config['pouch_store_upload_dir'];
		$saved = array();
		foreach(array('store_logo' => 'logo', 'hero_image' => 'hero_image_file') as $setting => $field){
			if(count($errors) > 0){
				break;
			}
			list($path, $error) = PouchImages::saveUpload($_FILES[$field] ?? null, $dir, $this->config['pouch_upload_max_bytes'], 'uploads/store');
			if($error !== null){
				$errors[$field] = $error;
			}elseif($path !== null){
				$saved[$setting] = $path;
			}elseif(!empty($_POST['remove_'.$setting])){
				$saved[$setting] = '';
			}
		}
		if(count($errors) === 0){
			PouchSettings::save($this->db, array_merge($clean, $saved));
			//Replaced or removed images are deleted
			foreach($saved as $setting => $path){
				if($this->settings[$setting] !== $path){
					PouchThemes::deleteImage($this->settings[$setting], $dir);
				}
			}
			flash('notice', 'Your theme was saved.');
			$this->redirect('/admin/theme');
		}
		//Files saved before a later error aren't kept
		foreach($saved as $path){
			PouchThemes::deleteImage($path, $dir);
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
