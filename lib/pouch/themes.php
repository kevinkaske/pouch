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

	//The colors every theme lets merchants choose: name => label and hint. The
	//rest of a store's palette (muted text, panels, borders) is worked out from these.
	const COLORS = array(
		'accent' => array('label' => 'Accent', 'hint' => 'Buttons, links and highlights.'),
		'background' => array('label' => 'Background', 'hint' => 'Behind everything on the page.'),
		'text' => array('label' => 'Text', 'hint' => 'Headings and body text.'),
	);
	const BASE_COLORS = array('accent' => '#3E607B', 'background' => '#FFFFFF', 'text' => '#1F2421');
	//A developer theme can add up to this many colors of its own
	const MAX_EXTRA_COLORS = 6;
	//The error color, and a lighter one for dark backgrounds
	const DANGER = array('#B42318', '#FF9C8F');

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
			list($color_defaults, $extra_colors) = self::manifestColors($manifest['colors'] ?? null);
			$themes[$id] = array(
				'name' => mb_substr(trim($manifest['name']), 0, 60),
				'description' => is_string($manifest['description'] ?? null) ? mb_substr(trim($manifest['description']), 0, 200) : '',
				'tokens' => self::BUILT_IN[$base]['tokens'],
				'base' => $base,
				'dir' => $dir,
				'css' => is_file($dir.'/theme.css') ? $dir.'/theme.css' : null,
				'color_defaults' => $color_defaults,
				'extra_colors' => $extra_colors,
				'lock_colors' => ($manifest['lock_colors'] ?? false) === true,
			);
		}
		return $themes;
	}

	//A theme.json's "colors": a main color's name with its default ("background":
	//"#FBF8F3"), or a color of the theme's own ("sale": {"label": "Sale badge",
	//"default": "#B42318", "hint": "..."}). Anything else is ignored.
	//Returns array($defaults, $extras).
	private static function manifestColors($colors){
		$defaults = array();
		$extras = array();
		foreach(is_array($colors) ? $colors : array() as $name => $value){
			if(isset(self::COLORS[$name])){
				if(PouchColor::normalize(is_string($value) ? $value : '') !== null){
					$defaults[$name] = PouchColor::normalize($value);
				}
				continue;
			}
			if(!is_string($name) || preg_match('/^[a-z][a-z0-9-]{0,30}$/', $name) !== 1 || !is_array($value) || count($extras) >= self::MAX_EXTRA_COLORS){
				continue;
			}
			$default = PouchColor::normalize(is_string($value['default'] ?? null) ? $value['default'] : '');
			$label = is_string($value['label'] ?? null) ? trim($value['label']) : '';
			if($default === null || $label === ''){
				continue;
			}
			$extras[$name] = array('label' => mb_substr($label, 0, 40), 'hint' => is_string($value['hint'] ?? null) ? mb_substr(trim($value['hint']), 0, 120) : '', 'default' => $default);
		}
		return array($defaults, $extras);
	}

	public static function all($themes_dir){
		$all = array();
		foreach(self::BUILT_IN as $id => $theme){
			$all[$id] = $theme + array('base' => $id, 'dir' => null, 'css' => null, 'color_defaults' => array(), 'extra_colors' => array(), 'lock_colors' => false);
		}
		$all += self::custom($themes_dir);
		foreach($all as $id => $theme){
			$all[$id]['id'] = $id;
		}
		return $all;
	}

	//The theme a store uses, with its 'id'. A developer theme that was removed
	//falls back to Classic.
	public static function active(array $settings, $themes_dir){
		$all = self::all($themes_dir);
		$id = $settings['store_theme'] ?? self::DEFAULT_THEME;
		if(!isset($all[$id])){
			$id = self::DEFAULT_THEME;
		}
		return $all[$id];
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

	//The colors a theme offers: name => label, hint and default. The main
	//colors first, then any the theme adds.
	public static function colorFields(array $theme){
		$fields = array();
		foreach(self::COLORS as $name => $field){
			$fields[$name] = $field + array('default' => $theme['color_defaults'][$name] ?? $theme['tokens']['--store-'.$name] ?? self::BASE_COLORS[$name]);
		}
		return $fields + $theme['extra_colors'];
	}

	//Each theme's saved colors: theme id => name => #RRGGBB
	public static function savedColors(array $settings){
		$saved = json_decode((string)($settings['theme_colors'] ?? ''), true);
		return is_array($saved) ? $saved : array();
	}

	//The colors a store uses with $theme: what was saved for it, else the
	//theme's defaults. A theme that hasn't been saved yet keeps the store's accent
	//unless it has one of its own. A theme with lock_colors always uses its own.
	public static function colors(array $theme, array $settings){
		$saved = $theme['lock_colors'] ? null : (self::savedColors($settings)[$theme['id']] ?? null);
		$colors = array();
		foreach(self::colorFields($theme) as $name => $field){
			$value = is_array($saved) ? PouchColor::normalize($saved[$name] ?? '') : null;
			if($value === null && $saved === null && $name === 'accent' && !$theme['lock_colors'] && !isset($theme['color_defaults']['accent'])){
				$value = PouchColor::normalize($settings['store_accent'] ?? '');
			}
			$colors[$name] = $value ?? $field['default'];
		}
		return $colors;
	}

	//The --store-* tokens for a set of colors. With the theme's own background
	//and text, its muted, surface and border colors are kept; with others they're
	//worked out from the background and text.
	public static function colorTokens(array $theme, array $colors){
		$fields = self::colorFields($theme);
		$background = $colors['background'];
		$text = $colors['text'];
		$on_accent = PouchColor::textOn($colors['accent']);
		$tokens = array(
			'--store-accent' => $colors['accent'],
			'--store-accent-contrast' => $on_accent,
			//Buttons darken (or lighten) on hover, unless the text color works
			'--store-accent-hover' => PouchColor::contrastRatio($on_accent, $text) >= 4.5 ? $text : PouchColor::mix($colors['accent'], $on_accent === '#FFFFFF' ? '#000000' : '#FFFFFF', 0.2),
			'--store-background' => $background,
			'--store-text' => $text,
		);
		if($background !== $fields['background']['default'] || $text !== $fields['text']['default']){
			$tokens['--store-muted'] = self::mutedFor($text, $background);
			$tokens['--store-surface'] = PouchColor::mix($background, $text, 0.05);
			$tokens['--store-border'] = PouchColor::mix($background, $text, 0.15);
			$tokens['--store-control-border'] = PouchColor::readableMix($background, $text, $background, 3, 0.35);
		}
		//Dark backgrounds get light form controls and scrollbars from the browser
		$tokens['--store-color-scheme'] = PouchColor::textOn($background) === '#FFFFFF' ? 'dark' : 'light';
		$tokens['--store-danger'] = PouchColor::contrastRatio(self::DANGER[0], $background) >= PouchColor::contrastRatio(self::DANGER[1], $background) ? self::DANGER[0] : self::DANGER[1];
		foreach($theme['extra_colors'] as $name => $field){
			$tokens['--store-color-'.$name] = $colors[$name];
		}
		return $tokens;
	}

	//Muted text: the text color faded toward the background as far as it stays
	//readable (4.5:1), and no further than about halfway
	private static function mutedFor($text, $background){
		for($amount = 0.5; $amount > 0; $amount -= 0.05){
			$muted = PouchColor::mix($text, $background, $amount);
			if(PouchColor::contrastRatio($muted, $background) >= 4.5){
				return $muted;
			}
		}
		return $text;
	}

	//Problems with a set of colors for $theme: error key (color_<name>) => message
	public static function checkColors(array $theme, array $colors){
		$errors = array();
		$fields = self::colorFields($theme);
		foreach($fields as $name => $field){
			if(PouchColor::normalize($colors[$name] ?? '') === null){
				$errors['color_'.$name] = 'Enter '.strtolower($field['label']).' as a hex color, such as #3E607B.';
			}
		}
		if(count($errors) > 0){
			return $errors;
		}
		$ratio = function($a, $b){
			return number_format(floor(PouchColor::contrastRatio($a, $b) * 10) / 10, 1).':1';
		};
		$background = $colors['background'];
		if(PouchColor::contrastRatio($colors['text'], $background) < 4.5){
			$errors['color_text'] = 'Text needs a contrast of at least 4.5:1 with the background to be easy to read (this is '.$ratio($colors['text'], $background).'). Choose a darker or lighter text color.';
		}
		if(PouchColor::contrastRatio($colors['accent'], $background) < 4.5){
			$errors['color_accent'] = 'Links use the accent color, so it needs a contrast of at least 4.5:1 with the background (this is '.$ratio($colors['accent'], $background).'). Choose a darker or lighter accent.';
		}elseif(PouchColor::contrastRatio($colors['accent'], PouchColor::textOn($colors['accent'])) < 4.5){
			$errors['color_accent'] = 'Button text wouldn\'t be easy to read on this accent color. Choose a darker or lighter accent.';
		}
		foreach($theme['extra_colors'] as $name => $field){
			if(PouchColor::contrastRatio($colors[$name], $background) < 3){
				$errors['color_'.$name] = $field['label'].' needs a contrast of at least 3:1 with the background to stand out (this is '.$ratio($colors[$name], $background).').';
			}
		}
		return $errors;
	}

	//The :root rule with the theme's tokens and the store's colors
	public static function css(array $theme, array $settings){
		$tokens = array_merge($theme['tokens'], self::colorTokens($theme, self::colors($theme, $settings)));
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

	//Validates the theme form against the store's current $settings. Returns
	//array($clean, $errors). $clean['colors'] is the chosen theme's colors as
	//entered, for showing the form again; theme_colors and store_accent are saved.
	//Colors count only when colors_theme says they were shown for the chosen
	//theme: switching theme without the page's script keeps that theme's colors.
	public static function validate(array $input, $themes_dir, array $settings = array()){
		$clean = array();
		$errors = array();
		$all = self::all($themes_dir);
		$clean['store_theme'] = PouchText::input($input['store_theme'] ?? '');
		if(!isset($all[$clean['store_theme']])){
			$errors['store_theme'] = 'Choose a theme.';
			$clean['store_theme'] = self::DEFAULT_THEME;
		}
		$theme = $all[$clean['store_theme']];
		$colors = self::colors($theme, $settings);
		$entered = is_array($input['colors'] ?? null) ? $input['colors'] : array();
		if(!$theme['lock_colors'] && ($input['colors_theme'] ?? null) === $theme['id']){
			foreach($colors as $name => $value){
				$typed = is_string($entered[$name] ?? null) ? $entered[$name] : '';
				$colors[$name] = PouchColor::normalize($typed) ?? PouchText::input($typed);
			}
			$errors += self::checkColors($theme, $colors);
		}
		$clean['colors'] = $colors;
		$saved = self::savedColors($settings);
		if(!$theme['lock_colors']){
			$saved[$theme['id']] = $colors;
		}
		$clean['theme_colors'] = json_encode($saved);
		$clean['store_accent'] = $colors['accent'];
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

}
?>
