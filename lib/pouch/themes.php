<?php
//Storefront themes. A built-in theme is a set of --store-* token values plus a
//"theme-<id>" class on <body>. A developer theme is a folder in themes/ with a
//theme.json, and optionally a theme.css and a views/ folder whose files take
//the place of the storefront's own (see docs/THEMES.md).
final class PouchThemes{
	const DEFAULT_THEME = 'classic';

	const BUILT_IN = array(
		'classic' => array(
			'name' => 'Classic',
			'description' => 'Clean and simple, with a sans-serif face and soft corners.',
			'tokens' => array(),
		),
		'boutique' => array(
			'name' => 'Boutique',
			'description' => 'Warm and editorial: serif headings, a cream background, square corners and a centered header.',
			'tokens' => array(
				'--store-background' => '#FBF8F3',
				'--store-surface' => '#F3EDE4',
				'--store-border' => '#E2D8CA',
				'--store-text' => '#2A2420',
				'--store-muted' => '#6B5F55',
				'--store-radius' => '2px',
				'--store-button-radius' => '2px',
				'--store-heading-font' => '"Iowan Old Style", "Palatino Linotype", Palatino, Georgia, serif',
				'--store-heading-weight' => '500',
				'--store-image-ratio' => '4 / 5',
			),
		),
		'bold' => array(
			'name' => 'Bold',
			'description' => 'Big type, rounded shapes and a homepage banner in your accent color.',
			'tokens' => array(
				'--store-surface' => '#F1F3F5',
				'--store-border' => '#E1E5E9',
				'--store-radius' => '16px',
				'--store-button-radius' => '999px',
				'--store-heading-weight' => '800',
			),
		),
	);

	//Limits for the theme settings
	const LIMITS = array('hero_heading' => 80, 'hero_text' => 200, 'hero_button' => 30, 'footer_text' => 300);

	//Developer themes found in $themes_dir: id => definition. A folder counts when
	//its name is lowercase letters, numbers and dashes, it doesn't reuse a
	//built-in name, and it has a theme.json with a name.
	public static function custom($themes_dir){
		$themes = array();
		foreach(is_dir($themes_dir) ? scandir($themes_dir) : array() as $id){
			$dir = $themes_dir.'/'.$id;
			if(preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $id) !== 1 || isset(self::BUILT_IN[$id]) || !is_file($dir.'/theme.json')){
				continue;
			}
			$manifest = json_decode((string)file_get_contents($dir.'/theme.json'), true);
			if(!is_array($manifest) || !is_string($manifest['name'] ?? null) || trim($manifest['name']) === ''){
				continue;
			}
			$base = is_string($manifest['base'] ?? null) && isset(self::BUILT_IN[$manifest['base']]) ? $manifest['base'] : self::DEFAULT_THEME;
			$themes[$id] = array(
				'name' => mb_substr(trim($manifest['name']), 0, 60),
				'description' => is_string($manifest['description'] ?? null) ? mb_substr(trim($manifest['description']), 0, 200) : '',
				'tokens' => self::BUILT_IN[$base]['tokens'],
				'base' => $base,
				'dir' => $dir,
				'css' => is_file($dir.'/theme.css') ? $dir.'/theme.css' : null,
			);
		}
		return $themes;
	}

	public static function all($themes_dir){
		$all = array();
		foreach(self::BUILT_IN as $id => $theme){
			$all[$id] = $theme + array('base' => $id, 'dir' => null, 'css' => null);
		}
		return $all + self::custom($themes_dir);
	}

	//The theme a store uses, with its 'id'. A developer theme that was removed
	//falls back to Classic.
	public static function active(array $settings, $themes_dir){
		$all = self::all($themes_dir);
		$id = $settings['store_theme'] ?? self::DEFAULT_THEME;
		if(!isset($all[$id])){
			$id = self::DEFAULT_THEME;
		}
		return $all[$id] + array('id' => $id);
	}

	//The file for a storefront view such as "products/show": the active
	//developer theme's copy when it has one, otherwise Pouch's
	public static function viewFile($path, array $theme, $root){
		if(!isSafeViewPath($path)){
			throw new InvalidArgumentException('Pouch: invalid view path.');
		}
		if($theme['dir'] !== null && is_file($theme['dir'].'/views/'.$path.'.php')){
			return $theme['dir'].'/views/'.$path.'.php';
		}
		return $root.'/views/'.$path.'.php';
	}

	//The :root rule with the theme's tokens and the store's accent color
	public static function css(array $theme, array $settings){
		$tokens = $theme['tokens'];
		$tokens['--store-accent'] = $settings['store_accent'];
		$rules = array();
		foreach($tokens as $name => $value){
			//Values come from this file, or a hex color checked on save
			$rules[] = $name.': '.str_replace(array('<', '>', '{', '}', ';'), '', $value);
		}
		return ':root { '.implode('; ', $rules).'; }';
	}

	//A version for theme.css's URL, so browsers can keep it until it changes
	public static function cssVersion(array $theme){
		return $theme['css'] === null ? null : substr(md5(filemtime($theme['css']).':'.filesize($theme['css'])), 0, 12);
	}

	//Validates the theme form. Returns array($clean, $errors).
	public static function validate(array $input, $themes_dir){
		$clean = array();
		$errors = array();
		$clean['store_theme'] = PouchText::input($input['store_theme'] ?? '');
		if(!isset(self::all($themes_dir)[$clean['store_theme']])){
			$errors['store_theme'] = 'Choose a theme.';
			$clean['store_theme'] = self::DEFAULT_THEME;
		}
		$clean['store_accent'] = strtoupper(PouchText::input($input['store_accent'] ?? ''));
		if(preg_match('/^#[0-9A-F]{6}$/', $clean['store_accent']) !== 1){
			$errors['store_accent'] = 'Enter a color as a hex code, such as #3E607B.';
		}elseif(PouchColor::contrastRatio($clean['store_accent'], '#FFFFFF') < 4.5){
			$errors['store_accent'] = 'This color is too light for white button text. Choose a darker color (contrast of at least 4.5:1 with white).';
		}
		$labels = array('hero_heading' => 'the heading', 'hero_text' => 'the text', 'hero_button' => 'the button label', 'footer_text' => 'the footer text');
		foreach(self::LIMITS as $field => $max){
			$clean[$field] = PouchText::input($input[$field] ?? '');
			if(PouchText::length($clean[$field]) > $max){
				$errors[$field] = 'Keep '.$labels[$field].' to '.$max.' characters or fewer.';
			}
		}
		$clean['show_powered_by'] = !empty($input['show_powered_by']) ? '1' : '0';
		return array($clean, $errors);
	}

	//The logo's size in emails, where it can't be sized with CSS: scaled to fit
	//$max_width by $max_height. array(url, width, height), or null without a logo
	//or when the file can't be read.
	public static function emailLogo(array $settings, $public_dir, $max_width = 220, $max_height = 44){
		$path = $settings['store_logo'] ?? '';
		if(!is_string($path) || strpos($path, 'uploads/store/') !== 0){
			return null;
		}
		$size = @getimagesize($public_dir.'/'.$path);
		if($size === false || $size[0] < 1 || $size[1] < 1){
			return null;
		}
		$scale = min(1, $max_width / $size[0], $max_height / $size[1]);
		return array(appUrl('/'.$path), max(1, (int)round($size[0] * $scale)), max(1, (int)round($size[1] * $scale)));
	}

	//Deletes a stored logo or hero image. Only file names Pouch made are accepted.
	public static function deleteImage($relative_path, PoochImages\Images $files){
		if(is_string($relative_path) && strpos($relative_path, 'uploads/store/') === 0){
			$files->delete($relative_path);
		}
	}
}
?>
