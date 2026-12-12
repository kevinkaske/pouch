<?php
//Makes the resized copies of product images that don't have them yet, such as
//ones uploaded before Pouch resized images, or after changing
//$config['images']['sizes']. Safe to run more than once:
//  vendor/bin/pooch-job resize_images
class ResizeImagesJob extends ApplicationController{
	function index(){
		$made = PouchImages::files($this->config)->regenerate(PouchImages::FOLDER);
		echo 'Made '.$made.' resized '.($made === 1 ? 'copy' : 'copies').".\n";
	}
}
?>
