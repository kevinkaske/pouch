<?php
//Emails customers asking them to review what they bought, once per order, a
//few days after it's fulfilled (when review emails are on in Settings). Run it
//every hour from cron:
//  0 * * * * cd /var/www/pouch && vendor/bin/pooch-job send_review_requests
class SendReviewRequestsJob extends ApplicationController{
	function index(){
		$sent = PouchReviews::sendRequests($this->db, $this->settings, $this->config);
		echo 'Sent '.$sent.' review '.($sent === 1 ? 'request' : 'requests').".\n";
	}
}
?>
