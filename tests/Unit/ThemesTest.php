<?php
use PHPUnit\Framework\TestCase;

final class ThemesTest extends TestCase{
	private string $dir;

	protected function setUp(): void{
		$this->dir = sys_get_temp_dir().'/pouch-themes-'.bin2hex(random_bytes(4));
		mkdir($this->dir);
	}

	protected function tearDown(): void{
		exec('rm -rf '.escapeshellarg($this->dir));
	}

	private function theme(string $id, ?string $json, array $files = array()): void{
		mkdir($this->dir.'/'.$id, 0777, true);
		if($json !== null){
			file_put_contents($this->dir.'/'.$id.'/theme.json', $json);
		}
		foreach($files as $path => $contents){
			@mkdir(dirname($this->dir.'/'.$id.'/'.$path), 0777, true);
			file_put_contents($this->dir.'/'.$id.'/'.$path, $contents);
		}
	}

	public function testDeveloperThemesAreFound(): void{
		$this->theme('my-shop', '{"name": "My Shop", "description": "Ours", "base": "bold"}', array('theme.css' => 'body{}', 'views/products/show.php' => 'mine'));
		$this->theme('no-manifest', null);
		$this->theme('broken', '{not json');
		$this->theme('Bad_Name', '{"name": "Bad"}');
		$this->theme('classic', '{"name": "Fake classic"}');
		$this->theme('plain', '{"name": "Plain", "base": "nonsense"}');

		$custom = PouchThemes::custom($this->dir);
		$this->assertSame(array('my-shop', 'plain'), array_keys($custom));
		$this->assertSame('bold', $custom['my-shop']['base']);
		$this->assertSame(PouchThemes::BUILT_IN['bold']['tokens'], $custom['my-shop']['tokens']);
		$this->assertNotNull($custom['my-shop']['css']);
		$this->assertSame('classic', $custom['plain']['base'], 'an unknown base falls back to Classic');
		$this->assertNull($custom['plain']['css']);
		$this->assertSame(array('classic', 'boutique', 'bold', 'my-shop', 'plain'), array_keys(PouchThemes::all($this->dir)));
	}

	public function testActiveThemeAndViewFiles(): void{
		$this->theme('my-shop', '{"name": "My Shop"}', array('views/products/show.php' => 'mine'));
		$settings = array('store_theme' => 'my-shop', 'store_accent' => '#3E607B');
		$theme = PouchThemes::active($settings, $this->dir);
		$this->assertSame('my-shop', $theme['id']);
		$this->assertSame($this->dir.'/my-shop/views/products/show.php', PouchThemes::viewFile('products/show', $theme, '/app'));
		$this->assertSame('/app/views/cart/index.php', PouchThemes::viewFile('cart/index', $theme, '/app'), 'files a theme lacks come from Pouch');
		$this->assertSame('classic', PouchThemes::active(array('store_theme' => 'gone'), $this->dir)['id'], 'a removed theme falls back to Classic');

		$this->expectException(InvalidArgumentException::class);
		PouchThemes::viewFile('../config/config', $theme, '/app');
	}

	public function testCssAndValidation(): void{
		$css = PouchThemes::css(PouchThemes::active(array('store_theme' => 'boutique'), $this->dir), array('store_accent' => '#123456'));
		$this->assertStringStartsWith(':root { ', $css);
		$this->assertStringContainsString('--store-radius: 2px', $css);
		$this->assertStringContainsString('--store-accent: #123456', $css, 'a theme not saved yet keeps the store\'s accent');
		$this->assertStringContainsString('--store-surface: #F3EDE4', $css, 'the theme\'s own palette with its own colors');

		list($clean, $errors) = PouchThemes::validate(array('store_theme' => 'bold', 'colors_theme' => 'bold', 'colors' => array('accent' => '3e607b', 'background' => '#ffffff', 'text' => '#1F2421'), 'hero_heading' => ' Summer sale ', 'show_powered_by' => '1'), $this->dir);
		$this->assertSame(array(), $errors);
		$this->assertSame('#3E607B', $clean['store_accent']);
		$this->assertSame(array('bold' => array('accent' => '#3E607B', 'background' => '#FFFFFF', 'text' => '#1F2421')), json_decode($clean['theme_colors'], true));
		$this->assertSame('Summer sale', $clean['hero_heading']);
		$this->assertSame('', $clean['footer_text']);

		list(, $errors) = PouchThemes::validate(array('store_theme' => 'nope', 'hero_button' => str_repeat('x', 31)), $this->dir);
		$this->assertSame(array('store_theme', 'hero_button'), array_keys($errors));
	}

	public function testEachThemeKeepsItsOwnColors(): void{
		$settings = array('store_accent' => '#3E607B', 'theme_colors' => json_encode(array('boutique' => array('accent' => '#7A3E2B', 'background' => '#FFF8EE', 'text' => '#2A2420'))));
		$all = PouchThemes::all($this->dir);
		$this->assertSame('#7A3E2B', PouchThemes::colors($all['boutique'], $settings)['accent']);
		$this->assertSame(array('accent' => '#3E607B', 'background' => '#FFFFFF', 'text' => '#1F2421'), PouchThemes::colors($all['classic'], $settings));

		//Saving Classic leaves Boutique's colors alone
		list($clean) = PouchThemes::validate(array('store_theme' => 'classic', 'colors_theme' => 'classic', 'colors' => array('accent' => '#204060', 'background' => '#FFFFFF', 'text' => '#1F2421')), $this->dir, $settings);
		$saved = json_decode($clean['theme_colors'], true);
		$this->assertSame('#7A3E2B', $saved['boutique']['accent']);
		$this->assertSame('#204060', $saved['classic']['accent']);

		//Colors shown for another theme (switching without the page's script) don't count
		list($clean, $errors) = PouchThemes::validate(array('store_theme' => 'boutique', 'colors_theme' => 'classic', 'colors' => array('accent' => 'nope')), $this->dir, $settings);
		$this->assertSame(array(), $errors);
		$this->assertSame('#7A3E2B', $clean['store_accent']);
	}

	public function testUnreadableColorsAreRefused(): void{
		$classic = PouchThemes::all($this->dir)['classic'];
		$errors = PouchThemes::checkColors($classic, array('accent' => '#FFFF00', 'background' => '#FFFFFF', 'text' => '#CCCCCC'));
		$this->assertStringContainsString('contrast of at least 4.5:1 with the background to be easy to read (this is 1.6:1)', $errors['color_text']);
		$this->assertStringContainsString('Links use the accent color', $errors['color_accent']);
		$this->assertArrayHasKey('color_background', PouchThemes::checkColors($classic, array('accent' => '#3E607B', 'background' => 'white', 'text' => '#111111')));

		//A dark store: light text, and a light accent with dark button text
		$this->assertSame(array(), PouchThemes::checkColors($classic, array('accent' => '#F2C14E', 'background' => '#16181D', 'text' => '#F1EFEA')));
	}

	public function testThePaletteIsWorkedOutFromCustomColors(): void{
		$classic = PouchThemes::all($this->dir)['classic'];
		$own = PouchThemes::colorTokens($classic, PouchThemes::BASE_COLORS);
		$this->assertSame('#565F5A', $own['--store-muted'], 'the theme\'s own palette is kept');
		$boutique = PouchThemes::all($this->dir)['boutique'];
		$this->assertSame('#F3EDE4', PouchThemes::colorTokens($boutique, PouchThemes::colors($boutique, array()))['--store-surface']);
		$this->assertSame('#1F2421', $own['--store-accent-hover']);
		$this->assertSame('light', $own['--store-color-scheme']);

		$dark = PouchThemes::colorTokens($classic, array('accent' => '#F2C14E', 'background' => '#16181D', 'text' => '#F1EFEA'));
		$this->assertSame('#111111', $dark['--store-accent-contrast']);
		$this->assertSame('dark', $dark['--store-color-scheme']);
		$this->assertSame(PouchThemes::DANGER[1], $dark['--store-danger'], 'a lighter error color on dark backgrounds');
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio($dark['--store-muted'], '#16181D'));
		$this->assertLessThan(PouchColor::contrastRatio('#F1EFEA', '#16181D'), PouchColor::contrastRatio($dark['--store-muted'], '#16181D'), 'muted is softer than text');
		$this->assertGreaterThanOrEqual(3, PouchColor::contrastRatio($dark['--store-control-border'], '#16181D'));
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio($dark['--store-accent-hover'], '#111111'), 'button text stays readable on hover');
		$blue_on_dark = PouchThemes::colorTokens($classic, array('accent' => '#7FB2E5', 'background' => '#16181D', 'text' => '#F1EFEA'));
		$this->assertGreaterThanOrEqual(4.5, PouchColor::contrastRatio($blue_on_dark['--store-accent-hover'], $blue_on_dark['--store-accent-contrast']));
	}

	public function testDeveloperThemesCanSetAddAndLockColors(): void{
		$this->theme('cocoa', json_encode(array('name' => 'Cocoa', 'base' => 'boutique', 'colors' => array(
			'background' => '#F4ECE4', 'accent' => 'not a color',
			'sale' => array('label' => 'Sale badge', 'default' => '#b42318', 'hint' => 'For sale prices.'),
			'BAD KEY' => array('label' => 'x', 'default' => '#000000'),
			'nolabel' => array('default' => '#000000'),
		))));
		$this->theme('locked', json_encode(array('name' => 'Locked', 'lock_colors' => true, 'colors' => array('accent' => '#663399'))));
		$all = PouchThemes::all($this->dir);

		$fields = PouchThemes::colorFields($all['cocoa']);
		$this->assertSame(array('accent', 'background', 'text', 'sale'), array_keys($fields));
		$this->assertSame('#F4ECE4', $fields['background']['default']);
		$this->assertSame('#2A2420', $fields['text']['default'], 'from its base theme');
		$this->assertSame('#B42318', $fields['sale']['default']);
		$tokens = PouchThemes::colorTokens($all['cocoa'], PouchThemes::colors($all['cocoa'], array()));
		$this->assertSame('#B42318', $tokens['--store-color-sale']);
		$this->assertArrayHasKey('color_sale', PouchThemes::checkColors($all['cocoa'], array('accent' => '#3E607B', 'background' => '#FFFFFF', 'text' => '#111111', 'sale' => '#FFEEEE')));

		$settings = array('store_accent' => '#123456', 'theme_colors' => json_encode(array('locked' => array('accent' => '#000000'))));
		$this->assertSame('#663399', PouchThemes::colors($all['locked'], $settings)['accent']);
		list($clean) = PouchThemes::validate(array('store_theme' => 'locked', 'colors_theme' => 'locked', 'colors' => array('accent' => '#000000')), $this->dir, $settings);
		$this->assertSame('#663399', $clean['store_accent']);
	}

	public function testColorHelpers(): void{
		$this->assertSame('#3E607B', PouchColor::normalize(' 3e607b '));
		$this->assertNull(PouchColor::normalize('#FFF'));
		$this->assertSame('#808080', PouchColor::mix('#000000', '#FFFFFF', 0.5));
		$this->assertSame('#FFFFFF', PouchColor::textOn('#3E607B'));
		$this->assertSame('#111111', PouchColor::textOn('#F2C14E'));
	}

	public function testEachThemeHasADarkPalette(): void{
		$all = PouchThemes::all($this->dir);
		foreach($all as $theme){
			$dark = PouchThemes::colors($theme, array(), 'dark');
			$this->assertSame(array(), PouchThemes::checkColors($theme, $dark, 'dark'), $theme['name'].'\'s dark colors are readable');
			$this->assertSame('dark', PouchThemes::colorTokens($theme, $dark, 'dark')['--store-color-scheme']);
		}
		$tokens = PouchThemes::colorTokens($all['boutique'], PouchThemes::colors($all['boutique'], array(), 'dark'), 'dark');
		$this->assertNotSame('#F3EDE4', $tokens['--store-surface'], 'dark surfaces are worked out, not the light theme\'s');

		//Light and dark are saved separately
		list($clean, $errors) = PouchThemes::validate(array('store_theme' => 'classic', 'colors_theme' => 'classic', 'dark_colors' => array('accent' => '#F2C14E', 'background' => '#101010', 'text' => '#FAFAFA'), 'store_color_mode' => 'auto', 'store_color_switch' => '1'), $this->dir);
		$this->assertSame(array(), $errors);
		$this->assertSame('#F2C14E', json_decode($clean['theme_colors_dark'], true)['classic']['accent']);
		$this->assertSame('#3E607B', json_decode($clean['theme_colors'], true)['classic']['accent'], 'light colors that weren\'t sent are kept');
		$this->assertSame(array('auto', '1'), array($clean['store_color_mode'], $clean['store_color_switch']));

		list(, $errors) = PouchThemes::validate(array('store_theme' => 'classic', 'colors_theme' => 'classic', 'dark_colors' => array('text' => '#202020'), 'store_color_mode' => 'sepia'), $this->dir);
		$this->assertStringContainsString('Text (dark) needs a contrast', $errors['dark_color_text']);
		list($clean) = PouchThemes::validate(array('store_theme' => 'classic', 'store_color_mode' => 'sepia'), $this->dir);
		$this->assertSame('light', $clean['store_color_mode']);
	}

	public function testCssFollowsTheColorMode(): void{
		$classic = PouchThemes::all($this->dir)['classic'];
		$light = PouchThemes::css($classic, array('store_color_mode' => 'light'));
		$this->assertStringContainsString('--store-background: #FFFFFF', $light);
		$this->assertStringNotContainsString('#16181A', $light, 'no dark palette when it can\'t be shown');

		$dark = PouchThemes::css($classic, array('store_color_mode' => 'dark'));
		$this->assertStringStartsWith(':root { ', $dark);
		$this->assertStringContainsString('--store-background: #16181A', $dark);
		$this->assertStringContainsString(':root .store-logo-dark { display: block; }', $dark);

		$auto = PouchThemes::css($classic, array('store_color_mode' => 'auto', 'store_color_switch' => '1'));
		$this->assertStringContainsString('@media (prefers-color-scheme: dark) { :root:not([data-color-mode]) { ', $auto);
		$this->assertStringContainsString(':root[data-color-mode=light] { --store-accent: #3E607B', $auto);
		$this->assertStringContainsString(':root[data-color-mode=dark] { --store-accent: #8DB4D6', $auto);
		$this->assertMatchesRegularExpression('/:root\[data-color-mode=light\] \{[^}]*--store-muted: #565F5A/', $auto, 'switching back to light restores the whole light palette');
		$this->assertSame(array('light', false), PouchThemes::mode(array('store_color_mode' => 'nope')));
	}

	public function testDeveloperThemesCanSetDarkColors(): void{
		$this->theme('night', json_encode(array('name' => 'Night', 'base' => 'bold',
			'colors' => array('sale' => array('label' => 'Sale badge', 'default' => '#B42318')),
			'dark_colors' => array('background' => '#000000', 'sale' => '#FF8A80', 'unknown' => '#FFFFFF'))));
		$night = PouchThemes::all($this->dir)['night'];
		$fields = PouchThemes::colorFields($night, 'dark');
		$this->assertSame('#000000', $fields['background']['default']);
		$this->assertSame('#F1F3F5', $fields['text']['default'], 'from Bold\'s dark colors');
		$this->assertSame('#FF8A80', $fields['sale']['default']);
		$this->assertArrayNotHasKey('unknown', $fields);
	}
}
