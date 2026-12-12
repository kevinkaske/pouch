<?php
//Deletes failed sign-in records older than a day. Run it daily from cron:
//  0 3 * * * cd /var/www/pouch && vendor/bin/pooch-job prune_login_attempts
class PruneLoginAttemptsJob extends ApplicationController{
	function index(){
		$this->db->where('attempted_at', date('Y-m-d H:i:s', strtotime('-1 day')), '<');
		$this->db->delete('login_attempts');
		echo 'Removed '.$this->db->count." old sign-in attempts.\n";
	}
}
?>
