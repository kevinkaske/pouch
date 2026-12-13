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
		$this->assertStringContainsString('--store-accent: #123456', $css);

		list($clean, $errors) = PouchThemes::validate(array('store_theme' => 'bold', 'store_accent' => '#3e607b', 'hero_heading' => ' Summer sale ', 'show_powered_by' => '1'), $this->dir);
		$this->assertSame(array(), $errors);
		$this->assertSame('#3E607B', $clean['store_accent']);
		$this->assertSame('Summer sale', $clean['hero_heading']);
		$this->assertSame('', $clean['footer_text']);

		list(, $errors) = PouchThemes::validate(array('store_theme' => 'nope', 'store_accent' => '#FFFF00', 'hero_button' => str_repeat('x', 31)), $this->dir);
		$this->assertSame(array('store_theme', 'store_accent', 'hero_button'), array_keys($errors));
	}

	public function testEmailLogoIsScaledToFit(): void{
		mkdir($this->dir.'/uploads/store', 0777, true);
		$wide = imagecreatetruecolor(880, 88);
		imagepng($wide, $this->dir.'/uploads/store/wide.png');
		$small = imagecreatetruecolor(100, 20);
		imagepng($small, $this->dir.'/uploads/store/small.png');

		$logo = PouchThemes::emailLogo(array('store_logo' => 'uploads/store/wide.png'), $this->dir);
		$this->assertStringEndsWith('/uploads/store/wide.png', $logo[0]);
		$this->assertSame(array(220, 22), array($logo[1], $logo[2]), 'limited by width');
		$this->assertSame(array(100, 20), array_slice(PouchThemes::emailLogo(array('store_logo' => 'uploads/store/small.png'), $this->dir), 1), 'never enlarged');
		$this->assertNull(PouchThemes::emailLogo(array('store_logo' => ''), $this->dir));
		$this->assertNull(PouchThemes::emailLogo(array('store_logo' => 'uploads/store/missing.png'), $this->dir));
		$this->assertNull(PouchThemes::emailLogo(array('store_logo' => '../config/.env'), $this->dir), 'only store uploads');
	}
}
