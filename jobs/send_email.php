<?php
//Sends emails that couldn't be sent straight away (each gets 5 attempts), and
//deletes emails sent or given up on more than 30 days ago. prune() also clears the
//text of emails given up on more than 2 days ago, as it can hold sign-in links and
//gift card codes. Run it every few minutes from cron:
//  */5 * * * * cd /var/www/pouch && vendor/bin/pooch-job send_email
class SendEmailJob extends ApplicationController{
	function index(){
		$mailer = PouchMail::mailer($this->db, $this->settings, $this->config);
		list($sent, $failed) = $mailer->retry();
		$deleted = $mailer->prune(30);
		echo 'Sent '.$sent.', still failing '.$failed.', deleted '.$deleted." older than 30 days.\n";
	}
}
?>
