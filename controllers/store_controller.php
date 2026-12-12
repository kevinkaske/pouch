<?php
//The storefront home page
class StoreController extends ApplicationController{
	function index(){
		//A brand-new install has no admin yet, so start with setup
		if(!$this->adminExists()){
			$this->redirect('/setup');
		}

		$this->db->where('status', 'active');
		$this->db->orderBy('created_at', 'desc');
		$this->values['products'] = $this->db->get('products', 8);
		$this->values['categories'] = PouchCatalog::categories($this->db);
		$this->seo(array(
			'description' => $this->settings['store_description'] !== '' ? $this->settings['store_description'] : $this->settings['store_tagline'],
			'canonical' => '/',
		));
	}
}
?>
