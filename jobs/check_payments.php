<?php
//Asks PayPal about payments shoppers started more than a day ago that never
//finished: takes the ones they approved, records ones whose webhook was missed,
//and cancels the orders they abandoned, which returns their stock. (Stripe
//tells Pouch about expired checkouts itself.) Also sends again any refund that
//was saved but never reached the provider, and any order confirmation a
//stopped request didn't send. Run it every hour from cron:
//  30 * * * * cd /var/www/pouch && vendor/bin/pooch-job check_payments
class CheckPaymentsJob extends ApplicationController{
	function index(){
		$paid = PouchPayments::checkStale($this->db, $this->config);
		foreach($paid as $order_id){
			$this->notify('orderPlaced', $order_id);
			$this->notify('giftCardsDue', $order_id);
		}
		$resent = PouchRefunds::resendStale($this->db, $this->config, $this->settings);
		$confirmed = PouchNotifications::sendMissedConfirmations($this->db, $this->settings, $this->config);
		echo 'Checked unfinished payments; '.count($paid).' '.(count($paid) === 1 ? 'order was' : 'orders were').' paid, and '.$resent.' unsent '.($resent === 1 ? 'refund was' : 'refunds were').' sent, and '.$confirmed.' missed order '.($confirmed === 1 ? 'confirmation was' : 'confirmations were')." sent.\n";
	}
}
?>
