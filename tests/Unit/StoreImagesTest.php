<?php
use PHPUnit\Framework\TestCase;

final class StoreImagesTest extends TestCase{
	private PoochImages\Images $files;
	private array $paths = array();

	protected function setUp(): void{
		$this->files = PouchImages::storeFiles(array());
	}

	protected function tearDown(): void{
		foreach($this->paths as $path){
			$this->files->delete($path);
		}
	}

	//A PNG saved in public/uploads/store, as an upload would be
	private function png(int $w, int $h): string{
		$image = imagecreatetruecolor($w, $h);
		imagefill($image, 0, 0, imagecolorallocate($image, 200, 80, 40));
		$source = tempnam(sys_get_temp_dir(), 'pouch');
		imagepng($image, $source);
		$path = $this->files->saveFile($source, PouchStoreImages::FOLDER);
		unlink($source);
		$this->paths[] = $path;
		return $path;
	}

	public function testIconsAreMadeSquareWithoutCropping(): void{
		$upload = $this->png(400, 100);
		$icon = PouchStoreImages::square($this->files, $upload, ROOT.'/public');
		$this->paths[] = $icon;
		$this->assertFileDoesNotExist(ROOT.'/public/'.$upload, 'the upload is replaced');
		$this->assertMatchesRegularExpression('#^uploads/store/[a-f0-9]{32}\.png$#', $icon);
		$this->assertSame(array(180, 180), array_slice(getimagesize(ROOT.'/public/'.$icon), 0, 2));

		$image = imagecreatefrompng(ROOT.'/public/'.$icon);
		$this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 90, 10))['alpha'], 'padded with transparency above');
		$this->assertSame(array(200, 80, 40, 0), array_values(imagecolorsforindex($image, imagecolorat($image, 90, 90))), 'the image in the middle');
	}

	public function testReplacedImagesAreDeleted(): void{
		$old = $this->png(10, 10);
		$new = $this->png(10, 10);
		PouchStoreImages::replaced($this->files, array('store_logo' => $old, 'store_icon' => ''), array('store_logo' => $new, 'store_icon' => ''));
		$this->assertFileDoesNotExist(ROOT.'/public/'.$old);
		$this->assertFileExists(ROOT.'/public/'.$new);
		PouchStoreImages::delete($this->files, '../config/config.php');
		$this->assertFileExists(ROOT.'/config/config.php', 'only store images are deleted');
	}

	public function testEmailLogoIsScaledToFit(): void{
		$dir = sys_get_temp_dir().'/pouch-logo-'.bin2hex(random_bytes(4));
		mkdir($dir.'/uploads/store', 0777, true);
		imagepng(imagecreatetruecolor(880, 88), $dir.'/uploads/store/wide.png');
		imagepng(imagecreatetruecolor(100, 20), $dir.'/uploads/store/small.png');
		try{
			$logo = PouchStoreImages::emailLogo(array('store_logo' => 'uploads/store/wide.png'), $dir);
			$this->assertStringEndsWith('/uploads/store/wide.png', $logo[0]);
			$this->assertSame(array(220, 22), array($logo[1], $logo[2]), 'limited by width');
			$this->assertSame(array(100, 20), array_slice(PouchStoreImages::emailLogo(array('store_logo' => 'uploads/store/small.png'), $dir), 1), 'never enlarged');
			$this->assertNull(PouchStoreImages::emailLogo(array('store_logo' => ''), $dir));
			$this->assertNull(PouchStoreImages::emailLogo(array('store_logo' => 'uploads/store/missing.png'), $dir));
			$this->assertNull(PouchStoreImages::emailLogo(array('store_logo' => '../config/.env'), $dir), 'only store uploads');
		}finally{
			exec('rm -rf '.escapeshellarg($dir));
		}
	}
}
