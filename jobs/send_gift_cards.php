<?php
//Issues and emails gift cards bought in the store whose send date has come
//(cards due right away are sent when the order is paid; this also catches any
//that weren't). Run it every hour from cron:
//  0 * * * * cd /var/www/pouch && vendor/bin/pooch-job send_gift_cards
class SendGiftCardsJob extends ApplicationController{
	function index(){
		$sent = PouchGiftCardSales::deliver($this->db, $this->settings, $this->config);
		echo 'Sent '.$sent.' gift card '.($sent === 1 ? 'order' : 'orders').".\n";
	}
}
?>
