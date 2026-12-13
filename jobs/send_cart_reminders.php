<?php
//Emails shoppers who started checking out but didn't finish (when Cart
//reminders are on in Settings), and deletes saved checkouts older than 30
//days. Run it every 15 minutes from cron:
//  */15 * * * * cd /var/www/pouch && vendor/bin/pooch-job send_cart_reminders
class SendCartRemindersJob extends ApplicationController{
	function index(){
		list($sent, $skipped) = PouchCartReminders::sendDue($this->db, $this->settings, $this->config);
		$deleted = PouchCartReminders::prune($this->db);
		echo 'Sent '.$sent.' cart '.($sent === 1 ? 'reminder' : 'reminders').', skipped '.$skipped.', deleted '.$deleted." old checkouts.\n";
	}
}
?>
