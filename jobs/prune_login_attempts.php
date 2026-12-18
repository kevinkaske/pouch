<?php
//Deletes failed sign-in records, and used or expired sign-in and password reset
//links, older than a day. Run it daily from cron:
//  0 3 * * * cd /var/www/pouch && vendor/bin/pooch-job prune_login_attempts
class PruneLoginAttemptsJob extends ApplicationController{
	function index(){
		$day_ago = date('Y-m-d H:i:s', strtotime('-1 day'));
		$this->db->where('attempted_at', $day_ago, '<');
		$this->db->delete('login_attempts');
		$attempts = $this->db->count;
		//Links last an hour at most, so a day-old one is no use to anyone
		$links = PouchCustomers::links($this->db)->prune();
		$this->db->where('created_at', $day_ago, '<');
		$this->db->delete('password_resets');
		$links += $this->db->count;
		//Plugins' rate limits last a day at most
		$this->db->where('window_start', time() - 2 * 86400, '<');
		$this->db->delete('plugin_rate_limits');
		echo 'Removed '.$attempts.' old sign-in attempts and '.$links." old sign-in and reset links.\n";
	}
}
?>
