<?php
//sitemap.xml and robots.txt for search engines
class SeoController extends ApplicationController{
	function __construct($controller, $action, $id){
		parent::__construct($controller, $action, $id);
		$this->layout = 'none';
		header('Cache-Control: public, max-age=3600');
	}

	//GET /sitemap.xml
	function sitemap(){
		header('Content-Type: application/xml; charset=utf-8');
		$this->db->orderBy('position', 'asc');
		$this->values['categories'] = $this->db->get('categories', null, array('slug', 'updated_at'));
		$this->db->where('status', 'active');
		$this->db->orderBy('updated_at', 'desc');
		$this->values['products'] = $this->db->get('products', null, array('slug', 'updated_at'));
	}

	//GET /robots.txt
	function robots(){
		header('Content-Type: text/plain; charset=utf-8');
	}
}
?>
