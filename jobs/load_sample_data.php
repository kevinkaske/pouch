<?php
//Adds Pouch's sample catalog (marked as sample data), with its images. Safe to
//run more than once: products already there are left alone.
//  vendor/bin/pooch-job load_sample_data
class LoadSampleDataJob extends ApplicationController{
	function index(){
		$added = $this->transaction(function($db){
			return PouchSampleData::load($db, PouchImages::files($this->config));
		});
		echo 'Added '.$added.' sample '.($added === 1 ? 'product' : 'products').".\n";
	}
}
?>
