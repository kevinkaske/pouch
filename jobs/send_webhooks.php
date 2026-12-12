<?php
//Sends webhook events that couldn't be delivered straight away. Each is tried
//6 times over about 14 hours before it's marked failed. Run it every minute:
//  * * * * * cd /var/www/pouch && vendor/bin/pooch-job send_webhooks
class SendWebhooksJob extends ApplicationController{
	function index(){
		list($delivered, $failed) = PouchWebhooks::retry($this->db, $this->config);
		echo 'Delivered '.$delivered.', still failing '.$failed.".\n";
	}
}
?>
