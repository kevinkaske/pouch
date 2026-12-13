<?php
//Buyers' download links: /downloads/{order access token}-{file id}. Every
//check is in PouchDownloads::find(); the file is always sent as an attachment.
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
		while(ob_get_level() > 0){
			ob_end_clean();
		}
		$ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $file['name']);
		header('Content-Type: application/octet-stream');
		header('Content-Disposition: attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($file['name']));
		header('Content-Length: '.filesize($path));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, no-store');
		header('Referrer-Policy: no-referrer');
		if($_SERVER['REQUEST_METHOD'] !== 'HEAD'){
			readfile($path);
		}
		//The response is the file: don't render a view after it
		poochRenderingStopped(true);
		exit;
	}
}
?>
