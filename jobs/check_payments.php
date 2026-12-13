<?php
//Asks PayPal about payments shoppers started more than a day ago that never
//finished: takes the ones they approved, records ones whose webhook was missed,
//and cancels the orders they abandoned, which returns their stock. (Stripe
//tells Pouch about expired checkouts itself.) Run it every hour from cron:
//  30 * * * * cd /var/www/pouch && vendor/bin/pooch-job check_payments
class CheckPaymentsJob extends ApplicationController{
	function index(){
		$paid = PouchPayments::checkStale($this->db, $this->config);
		foreach($paid as $order_id){
			$this->notify('orderPlaced', $order_id);
			$this->notify('giftCardsDue', $order_id);
		}
		echo 'Checked unfinished payments; '.count($paid).' '.(count($paid) === 1 ? 'order was' : 'orders were')." paid.\n";
	}
}
?>
