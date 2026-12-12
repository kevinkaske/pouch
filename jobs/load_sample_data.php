<?php
//Adds Pouch's sample catalog (marked as sample data). Safe to run more than once.
//  vendor/bin/pooch-job load_sample_data
class LoadSampleDataJob extends ApplicationController{
	function index(){
		$added = $this->transaction(function($db){
			return PouchSampleData::load($db);
		});
		echo 'Added '.$added.' sample '.($added === 1 ? 'product' : 'products').".\n";
	}
}
?>
