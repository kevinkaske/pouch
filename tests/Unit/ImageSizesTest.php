<?php
use PHPUnit\Framework\TestCase;

//Resizing itself is tested in kevinkaske/pooch_images; this checks how Pouch uses it
final class ImageSizesTest extends TestCase{
	private array $paths = array();
	private PoochImages\Images $files;

	protected function setUp(): void{
		$this->files = PouchImages::files(array('images' => array('sizes' => array('small' => 400, 'large' => 1000))));
	}

	protected function tearDown(): void{
		foreach($this->paths as $path){
			$this->files->delete($path);
		}
	}

	//A JPEG saved like an upload, in public/uploads/products
	private function jpeg(int $w, int $h): string{
		$image = imagecreatetruecolor($w, $h);
		$source = tempnam(sys_get_temp_dir(), 'pouch');
		imagejpeg($image, $source);
		$path = $this->files->saveFile($source, PouchImages::FOLDER);
		unlink($source);
		$this->paths[] = $path;
		return $path;
	}

	public function testProductImagesGetCopiesAndHelpersUseThem(): void{
		$path = $this->jpeg(1600, 1200);
		$this->assertMatchesRegularExpression('#^uploads/products/[a-f0-9]{32}\.jpg$#', $path, 'the same paths as before');
		$this->assertStringEndsWith('-400.jpg', imageUrl($path, 'small'));
		$this->assertStringEndsWith('-1000.jpg', imageUrl($path, 'large'));
		$this->assertStringEndsWith($path, imageUrl($path));
		$this->assertMatchesRegularExpression('/srcset=".*-400\.jpg 400w, .*-1000\.jpg 1000w" sizes="50vw"/', imageSizesAttrs($path, '50vw'));

		PouchImages::deleteFile($this->files, $path);
		$this->assertFileDoesNotExist(ROOT.'/public/'.$path);
		$this->assertFileDoesNotExist(ROOT.'/public/'.PoochImages\Images::sizedPath($path, 400));
	}

	public function testOtherPathsAreLinkedAsTheyAre(): void{
		$this->assertStringEndsWith('/themes/x/hero.jpg', imageUrl('themes/x/hero.jpg', 'large'));
		$this->assertSame('', imageSizesAttrs('themes/x/hero.jpg', '50vw'));
		PouchImages::deleteFile($this->files, 'uploads/store/0123456789abcdef0123456789abcdef.jpg');
		$this->addToAssertionCount(1);
	}

	public function testStoreImagesKeepTheirSize(): void{
		$store = PouchImages::storeFiles(array('images' => array('sizes' => array('small' => 400))));
		$this->assertSame(array(), $store->settings()['sizes']);
	}

	public function testTheRoomCheckComesFirst(): void{
		$two = array('name' => array('a.png', 'b.png'), 'type' => array('', ''), 'tmp_name' => array('', ''), 'error' => array(0, 0), 'size' => array(1, 1));
		list($paths, $error) = PouchImages::saveUploads($this->files, $two, 1);
		$this->assertSame(array(), $paths);
		$this->assertStringContainsString('1 more image', $error);
		list(, $error) = PouchImages::saveUploads($this->files, $two, 0);
		$this->assertStringContainsString('already has 10 images', $error);
		$this->assertSame(array(array(), null), PouchImages::saveUploads($this->files, null, 3), 'no files chosen');
	}
}
