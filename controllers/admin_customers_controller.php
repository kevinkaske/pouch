<?php
//Shopper accounts, with what each has ordered. Accounts are made by shoppers
//signing in; the store doesn't create or edit them.
class AdminCustomersController extends AdminController{
	//GET /admin/customers
	function index(){
		$q = PouchText::input($this->query_string['q'] ?? '');
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		list($this->values['customers'], $this->values['total_pages']) = PouchCustomers::forAdmin($this->db, $q, $page);
		$this->values['q'] = $q;
		$this->values['page'] = $page;
		$this->title('Customers');
	}
}
?>
