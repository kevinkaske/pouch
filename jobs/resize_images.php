<?php
//Makes the resized copies of product images that don't have them yet, such as
//ones uploaded before Pouch resized images. Safe to run more than once:
//  vendor/bin/pooch-job resize_images
class ResizeImagesJob extends ApplicationController{
	function index(){
		$dir = $this->config['pouch_upload_dir'];
		$made = 0;
		$checked = 0;
		foreach($this->db->get('product_images', null, array('path')) as $image){
			$file = $dir.'/'.basename($image['path']);
			$missing = false;
			foreach(PouchImages::SIZES as $width){
				$missing = $missing || !is_file(PouchImages::sizedPath($file, $width));
			}
			$checked++;
			if($missing){
				$made += PouchImages::makeSizes($file);
			}
		}
		echo 'Checked '.$checked.' '.($checked === 1 ? 'image' : 'images').', made '.$made.' resized '.($made === 1 ? 'copy' : 'copies').".\n";
	}
}
?>
