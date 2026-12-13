<?php
//Checkouts shoppers started but didn't finish, and how cart reminders did
class AdminAbandonedCheckoutsController extends AdminController{
	//GET /admin/abandoned-checkouts, with optional ?status=
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? '');
		if(!isset(PouchCartReminders::STATUSES[$status])){
			$status = '';
		}
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		list($checkouts, $this->values['total_pages']) = PouchCartReminders::forAdmin($this->db, $status, $page);
		foreach($checkouts as &$checkout){
			$checkout['cart_text'] = PouchCartReminders::describe($this->db, $checkout);
		}
		$this->values['checkouts'] = $checkouts;
		$this->values['status'] = $status;
		$this->values['page'] = $page;
		$this->values['stats'] = PouchCartReminders::stats($this->db);
		$this->values['enabled'] = PouchCartReminders::enabled($this->settings);
		$this->title('Abandoned checkouts');
	}
}
?>
