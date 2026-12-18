<?php
//Buyers' download links: /downloads/{order access token}-{file id}. Every
//check is in PouchDownloads::find(); the file is always sent as an attachment,
//through Pooch's sendFile(). Set $config['send_file_header'] to let the web
//server send it instead of PHP (see Pooch's README, Sending Files).
class DownloadsController extends ApplicationController{
	//GET /downloads/{link}
	function file(){
		list($order, $file, $problem) = PouchDownloads::find($this->db, (string)$this->id, $this->settings);
		if($file === null){
			if($order === null){
				$this->notFound();
			}
			flash('error', $problem);
			$this->redirect('/orders/'.$order['access_token']);
		}
		$path = PouchDownloads::path($this->config, $file);
		if(!is_file($path)){
			error_log('Pouch: download file missing: '.$path);
			flash('error', 'Sorry, '.$file['name'].' isn\'t available right now. Please contact us.');
			$this->redirect('/orders/'.$order['access_token']);
		}
		//HEAD requests (link checkers) don't use up a download
		if($_SERVER['REQUEST_METHOD'] !== 'HEAD'){
			PouchDownloads::record($this->db, $order, $file);
		}
		//Streamed as an attachment, without rendering a view (Pooch 1.8)
		$this->sendFile($path, $file['name']);
	}

	//GET /downloads/release/{order access token}-{order item id}-{release id}
	function release(){
		list($order, $item_id, $release, $problem) = PouchReleases::find($this->db, (string)$this->id);
		if($order === null){
			$this->notFound();
		}
		if($release !== null && !is_file(PouchDownloads::path($this->config, $release))){
			error_log('Pouch: release file missing: '.PouchDownloads::path($this->config, $release));
			$problem = 'Sorry, '.$release['name'].' isn\'t available right now. Please contact us.';
		}
		if($problem !== null){
			flash('error', $problem);
			$this->redirect('/orders/'.$order['access_token']);
		}
		if($_SERVER['REQUEST_METHOD'] !== 'HEAD'){
			PouchReleases::record($this->db, $item_id, $release);
		}
		$this->sendFile(PouchDownloads::path($this->config, $release), $release['name']);
	}

	//GET /downloads/signed/{order item id}-{release id}-{expires}-{signature}:
	//a short-lived link from PouchReleases::signedUrl(), for programs such as an
	//updater, so it answers in plain text instead of sending anyone to a page.
	//Every check is made again here.
	function signed(){
		header('Content-Type: text/plain; charset=utf-8');
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		list($item_id, $release_id, $problem) = PouchReleases::readSigned($this->config, (string)$this->id);
		if($problem !== null){
			$this->halt(403, $problem);
		}
		$found = PouchReleases::forItem($this->db, $item_id);
		if($found === null){
			$this->halt(403, 'That download link isn\'t right.');
		}
		list($order, $entry) = $found;
		if($entry['problem'] !== null){
			$this->halt(403, $entry['problem']);
		}
		foreach($entry['releases'] as $release){
			if((int)$release['id'] !== $release_id){
				continue;
			}
			$path = PouchDownloads::path($this->config, $release);
			if(!is_file($path)){
				error_log('Pouch: release file missing: '.$path);
				$this->halt(503, 'Sorry, '.$release['name'].' isn\'t available right now.');
			}
			if($_SERVER['REQUEST_METHOD'] !== 'HEAD'){
				PouchReleases::record($this->db, $item_id, $release);
			}
			$this->sendFile($path, $release['name']);
		}
		$this->halt(403, 'That version isn\'t part of this purchase, or is no longer available.');
	}
}
?>
