<?php
//Retries emails that couldn't be sent straight away (each gets 5 attempts).
//Run it every few minutes from cron:
//  */5 * * * * cd /var/www/pouch && vendor/bin/pooch-job send_email
class SendEmailJob extends ApplicationController{
	function index(){
		list($sent, $failed) = PouchMail::retry($this->db, $this->settings, $this->config);
		echo 'Sent '.$sent.', still failing '.$failed.".\n";
	}
}
?>
