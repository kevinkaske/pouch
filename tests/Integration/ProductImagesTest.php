<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class ProductImagesTest extends DatabaseTestCase{
	private function cover(int $product_id){
		$this->db->where('id', $product_id);
		return $this->db->getValue('products', 'image_path');
	}

	private function paths(int $product_id): array{
		return array_column(PouchImages::forProduct($this->db, $product_id), 'path');
	}

	public function testAttachMoveRemoveKeepsCoverInStep(): void{
		$p = $this->product();
		PouchImages::attach($this->db, $p, array('uploads/products/a.png', 'uploads/products/b.png'));
		PouchImages::attach($this->db, $p, array('uploads/products/c.png'));
		$this->assertSame(array('uploads/products/a.png', 'uploads/products/b.png', 'uploads/products/c.png'), $this->paths($p));
		$this->assertSame('uploads/products/a.png', $this->cover($p));

		$images = PouchImages::forProduct($this->db, $p);
		PouchImages::move($this->db, $images[2], -1);
		PouchImages::move($this->db, $images[2], -1);
		$this->assertSame(array('uploads/products/c.png', 'uploads/products/a.png', 'uploads/products/b.png'), $this->paths($p));
		$this->assertSame('uploads/products/c.png', $this->cover($p), 'the first image becomes the cover');

		$images = PouchImages::forProduct($this->db, $p);
		PouchImages::move($this->db, $images[0], -1);
		$this->assertSame('uploads/products/c.png', $this->paths($p)[0], 'the first image can\'t move further up');

		PouchImages::remove($this->db, $images[0], sys_get_temp_dir());
		$this->assertSame('uploads/products/a.png', $this->cover($p));
		foreach(PouchImages::forProduct($this->db, $p) as $image){
			PouchImages::remove($this->db, $image, sys_get_temp_dir());
		}
		$this->assertNull($this->cover($p));
	}

	public function testAltTextIsSavedOnlyForThisProductsImages(): void{
		$p = $this->product();
		$other = $this->product();
		PouchImages::attach($this->db, $p, array('uploads/products/a.png'));
		PouchImages::attach($this->db, $other, array('uploads/products/b.png'));
		$mine = PouchImages::forProduct($this->db, $p)[0];
		$theirs = PouchImages::forProduct($this->db, $other)[0];

		PouchImages::saveAltText($this->db, $p, array($mine['id'] => ' Front view ', $theirs['id'] => 'Hijacked'));
		$this->assertSame('Front view', PouchImages::forProduct($this->db, $p)[0]['alt_text']);
		$this->assertNull(PouchImages::forProduct($this->db, $other)[0]['alt_text']);
	}

	public function testUploadsAreLimitedPerProduct(): void{
		list($paths, $error) = PouchImages::saveUploads(array(array(), array()), sys_get_temp_dir(), 1000, 1);
		$this->assertSame(array(), $paths);
		$this->assertStringContainsString('1 more image', $error);
		list(, $error) = PouchImages::saveUploads(array(array()), sys_get_temp_dir(), 1000, 0);
		$this->assertStringContainsString('already has 10 images', $error);
	}

	public function testDeletingAProductDeletesItsImageRows(): void{
		$p = $this->product();
		PouchImages::attach($this->db, $p, array('uploads/products/a.png'));
		$this->db->where('id', $p);
		$this->db->delete('products');
		$this->assertSame(0, $this->db->getValue('product_images', 'COUNT(*)'));
	}
}
