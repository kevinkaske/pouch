<?php
use PHPUnit\Framework\TestCase;

final class ImageSizesTest extends TestCase{
	private array $files = array();

	protected function tearDown(): void{
		foreach($this->files as $file){
			foreach(array_merge(array($file), array_map(function($w) use ($file){ return PouchImages::sizedPath($file, $w); }, PouchImages::SIZES)) as $path){
				if(is_file($path)){
					unlink($path);
				}
			}
		}
	}

	//A file in the real upload folder, named like Pouch names uploads
	private function file(string $ext): string{
		$dir = ROOT.'/public/uploads/products';
		$file = $dir.'/'.bin2hex(random_bytes(16)).'.'.$ext;
		$this->files[] = $file;
		return $file;
	}

	private function jpeg(int $w, int $h, ?int $orientation = null): string{
		$image = imagecreatetruecolor($w, $h);
		imagefilledrectangle($image, 0, 0, $w - 1, $h - 1, imagecolorallocate($image, 200, 120, 40));
		ob_start();
		imagejpeg($image);
		$data = ob_get_clean();
		if($orientation !== null){
			//A minimal EXIF block with just the Orientation tag, right after the JPEG's start marker
			$tiff = 'II*'."\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
			$app1 = "Exif\0\0".$tiff;
			$data = substr($data, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($data, 2);
		}
		$file = $this->file('jpg');
		file_put_contents($file, $data);
		return $file;
	}

	public function testCopiesAreMadeSmallerThanTheOriginal(): void{
		$file = $this->jpeg(1600, 1200);
		$this->assertSame(2, PouchImages::makeSizes($file));
		$this->assertSame(array(400, 300), array_slice(getimagesize(PouchImages::sizedPath($file, 400)), 0, 2));
		$this->assertSame(array(1000, 750), array_slice(getimagesize(PouchImages::sizedPath($file, 1000)), 0, 2));

		$medium = $this->jpeg(800, 800);
		$this->assertSame(1, PouchImages::makeSizes($medium), 'no copy larger than the original');
		$this->assertFileDoesNotExist(PouchImages::sizedPath($medium, 1000));

		$this->assertSame(0, PouchImages::makeSizes($this->jpeg(300, 200)));
	}

	public function testPhonePhotosAreTurnedUpright(): void{
		$file = $this->jpeg(1600, 1200, 6);
		PouchImages::makeSizes($file);
		$this->assertSame(array(400, 533), array_slice(getimagesize(PouchImages::sizedPath($file, 400)), 0, 2), 'rotated a quarter turn');
	}

	public function testTransparencyIsKeptAndGifsAreLeftAlone(): void{
		$png = imagecreatetruecolor(1200, 600);
		imagealphablending($png, false);
		imagesavealpha($png, true);
		imagefilledrectangle($png, 0, 0, 1199, 599, imagecolorallocatealpha($png, 0, 0, 0, 127));
		$file = $this->file('png');
		imagepng($png, $file);
		$this->assertSame(2, PouchImages::makeSizes($file));
		$copy = imagecreatefrompng(PouchImages::sizedPath($file, 400));
		$this->assertSame(127, imagecolorsforindex($copy, imagecolorat($copy, 10, 10))['alpha']);

		$gif = $this->file('gif');
		imagegif(imagecreatetruecolor(1200, 600), $gif);
		$this->assertSame(0, PouchImages::makeSizes($gif));
		$this->assertSame(0, PouchImages::makeSizes($this->file('jpg')), 'a missing file is skipped');
	}

	public function testUrlsAndDeletion(): void{
		$file = $this->jpeg(1600, 1200);
		$relative = 'uploads/products/'.basename($file);
		$this->assertSame('uploads/products/abc-400.jpg', PouchImages::sizedPath('uploads/products/abc.jpg', 400));
		$this->assertStringEndsWith('/'.$relative, imageUrl($relative, 'small'), 'no copies yet: the original');
		$this->assertSame('', imageSrcset($relative));

		PouchImages::makeSizes($file);
		$this->assertStringEndsWith('-400.jpg', imageUrl($relative, 'small'));
		$this->assertStringEndsWith('-1000.jpg', imageUrl($relative, 'large'));
		$this->assertMatchesRegularExpression('/-400\.jpg 400w, .*-1000\.jpg 1000w$/', imageSrcset($relative));

		$medium = $this->jpeg(800, 600);
		PouchImages::makeSizes($medium);
		$this->assertMatchesRegularExpression('/-400\.jpg 400w, .*[a-f0-9]{32}\.jpg 800w$/', imageSrcset('uploads/products/'.basename($medium)), 'the original stands in for the missing large copy');

		PouchImages::delete($relative, ROOT.'/public/uploads/products');
		$this->assertFileDoesNotExist($file);
		$this->assertFileDoesNotExist(PouchImages::sizedPath($file, 400));
		$this->assertFileDoesNotExist(PouchImages::sizedPath($file, 1000));
	}
}
