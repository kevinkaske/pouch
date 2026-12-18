<?php
//My library: the software a signed-in customer has bought, and its releases
class LibraryController extends ApplicationController{
	//GET /library
	function index(){
		$this->values['library'] = $this->library('library');
		$this->title('Your library');
	}

	//GET /library/{product slug}
	function show(){
		$slug = PouchText::isSlug((string)$this->id) ? (string)$this->id : '';
		foreach($this->library($slug === '' ? 'library' : 'library/'.$slug) as $entry){
			if(($entry['slug'] ?? null) === $slug){
				$this->values['software'] = $entry;
				$this->title($entry['name']);
				return;
			}
		}
		$this->notFound();
	}

	private function library($return){
		if($this->customer === null){
			$this->redirect('/account/sign-in?return='.rawurlencode($return));
		}
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		$this->seo(array('noindex' => true));
		return PouchReleases::library($this->db, $this->customer, $this->settings, $this->config);
	}
}
?>
