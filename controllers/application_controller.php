<?php
class ApplicationController extends Controller{
	protected $settings;
	//The signed-in shopper's account, or null
	protected $customer = null;

	function __construct($controller, $action, $id) {
		parent::__construct($controller, $action, $id);

		//Store settings for every page (currency, store name, colors)
		$this->settings = PouchSettings::all($this->db);
		//So payment providers from plugins are known everywhere
		PouchPayments::$db = $this->db;
		$this->addToApplicationData('settings', $this->settings);
		$this->addToApplicationData('cart_count', isset($_SESSION['pouch_cart']) && is_array($_SESSION['pouch_cart']) ? array_sum($_SESSION['pouch_cart']) : 0);
		$this->layout = 'store';

		if(!empty($_SESSION[PouchCustomers::SESSION_KEY])){
			$this->customer = PouchCustomers::find($this->db, $_SESSION[PouchCustomers::SESSION_KEY]);
			if($this->customer === null){
				//The account was deleted
				unset($_SESSION[PouchCustomers::SESSION_KEY]);
			}
		}
		$this->addToApplicationData('customer', $this->customer);
	}

	protected function adminExists(){
		return (int)$this->db->getValue('admin_users', 'COUNT(*)') > 0;
	}

	//The admin user's row when signed in, otherwise null
	protected function currentAdmin(){
		if(empty($_SESSION['pouch_admin_id'])){
			return null;
		}
		$this->db->where('id', (int)$_SESSION['pouch_admin_id']);
		$admin = $this->db->getOne('admin_users');
		//Deleted, or the password changed since this browser signed in
		if(!$admin || !PouchAuth::sessionIsCurrent($admin)){
			return null;
		}
		return $admin;
	}

	//The discount code in the shopper's session, checked against this subtotal.
	//Returns array($discount or null, $reason it was dropped or null). A code
	//that no longer applies is taken out of the session.
	protected function cartDiscount($subtotal_cents){
		$code = $_SESSION[PouchDiscounts::SESSION_KEY] ?? null;
		if(!is_string($code) || $code === ''){
			return array(null, null);
		}
		list($discount, $reason) = PouchDiscounts::check($this->db, $code, $subtotal_cents, $this->settings['currency']);
		if($discount === null){
			unset($_SESSION[PouchDiscounts::SESSION_KEY]);
		}
		return array($discount, $reason);
	}

	//The gift card applied to the cart: array($card, $reason it was just removed)
	protected function cartGiftCard(){
		$id = $_SESSION[PouchGiftCards::SESSION_KEY] ?? null;
		if(!is_int($id)){
			return array(null, null);
		}
		$card = PouchGiftCards::findById($this->db, $id);
		$reason = $card === null ? 'That gift card no longer exists.' : PouchGiftCards::problem($card, $this->settings['currency']);
		if($reason === null && PouchCart::fromSession()->hasGiftCards()){
			$reason = PouchGiftCardSales::NO_GIFT_CARD_PAYMENT;
		}
		if($reason !== null){
			unset($_SESSION[PouchGiftCards::SESSION_KEY]);
			return array(null, $reason);
		}
		return array($card, null);
	}

	//Sends an email notification without ever breaking the request: problems are
	//logged, and unsent messages are retried by the send_email job
	protected function notify($method, ...$args){
		try{
			PouchNotifications::$method($this->db, ...array_merge($args, array($this->settings, $this->config)));
		}catch(Throwable $e){
			error_log('Pouch: '.$method.' email failed: '.$e->getMessage());
		}
	}

	//Pages for the browser's title bar
	protected function title($title){
		$this->values['page_title'] = $title;
	}

	//Search engine and link-sharing details for storefront pages. Keys:
	//description, canonical (a path), image (a full URL), type (og:type), noindex (bool)
	protected function seo(array $seo){
		$this->values['seo'] = array_merge($this->values['seo'] ?? array(), $seo);
	}
}

//Base class for every admin controller: requires a signed-in admin and uses the
//admin layout. It declares no public methods, so nothing here is reachable by URL.
class AdminController extends ApplicationController{
	protected $admin;

	function __construct($controller, $action, $id) {
		parent::__construct($controller, $action, $id);
		$this->layout = 'admin';

		//No admin account yet: finish setup first
		if(!$this->adminExists()){
			$this->redirect('/setup');
		}

		$this->admin = $this->currentAdmin();
		if($this->admin === null){
			unset($_SESSION['pouch_admin_id'], $_SESSION['pouch_admin_session_version']);
			//Only remember plain GET pages to come back to
			if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'){
				$_SESSION['pouch_return_to'] = currentPath();
			}
			$this->redirect('/admin/login');
		}
		$this->addToApplicationData('admin', $this->admin);
		header('Cache-Control: no-store');

		if(!PouchRoles::can($this->admin['role'], $controller, $action)){
			flash('error', 'Your role ('.PouchRoles::label($this->admin['role']).') doesn\'t include that page. Ask a store owner if you need it.');
			$this->redirect('/admin');
		}
	}

	//A whole number id from the URL, or a 404
	protected function findOr404($table, $id = null){
		$id = $id === null ? $this->id : $id;
		if(!ctype_digit((string)$id)){
			$this->notFound();
		}
		$this->db->where('id', (int)$id);
		$row = $this->db->getOne($table);
		if(!$row){
			$this->notFound();
		}
		return $row;
	}
}
?>
