<?php
//Shopper accounts: sign in by email link, see past orders, keep an address.
//Accounts are optional; guest checkout works without one.
class AccountController extends ApplicationController{
	public $post_only_actions = array('send_link', 'confirm', 'update', 'sign_out', 'delete');

	//Where to go after signing in, from ?return=
	const RETURNS = array('checkout' => '/checkout', 'library' => '/library');

	//GET /account
	function index(){
		$this->requireCustomer();
		$this->showAccount(PouchCustomers::address($this->customer), array());
	}

	//GET /account/sign-in
	function sign_in(){
		if($this->customer !== null){
			$this->redirect('/account');
		}
		$return = PouchText::input($this->query_string['return'] ?? '');
		if(self::returnPath($return) !== null){
			$_SESSION['pouch_after_sign_in'] = $return;
		}
		$this->showSignIn('', null);
	}

	//POST /account/sign-in/send with email
	function send_link(){
		list($email, $error) = PouchCustomers::validateEmail($_POST['email'] ?? '');
		if($error === null){
			$token = PouchCustomers::createLink($this->db, $email, $_SERVER['REMOTE_ADDR'] ?? '');
			if($token === null){
				flash('error', 'We\'ve already sent a few sign-in links in the last hour. Check your inbox and spam folder, or try again later.');
			}else{
				$this->notify('signInLink', $email, appUrl('/account/verify/'.$token));
				flash('notice', 'We sent a sign-in link to '.$email.'. It works once, for '.PouchCustomers::LINK_MINUTES.' minutes.');
			}
			$this->redirect('/account/sign-in?sent=1');
		}
		$this->showSignIn($email, $error);
	}

	//GET /account/verify/{token}: asks the shopper to confirm, because some email
	//services open links to scan them, which would use the link up
	function verify(){
		$this->privatePage();
		$this->values['token'] = $this->id;
		$this->values['email'] = PouchCustomers::linkEmail($this->db, $this->id);
		$this->title('Sign in');
	}

	//POST /account/confirm/{token}
	function confirm(){
		$this->privatePage();
		$customer = PouchCustomers::useLink($this->db, $this->id);
		if($customer === null){
			flash('error', 'That sign-in link has expired or was already used. Enter your email for a new one.');
			$this->redirect('/account/sign-in');
		}
		$after = self::returnPath($_SESSION['pouch_after_sign_in'] ?? '') ?? '/account';
		regenerateSession();
		unset($_SESSION['pouch_after_sign_in']);
		$_SESSION[PouchCustomers::SESSION_KEY] = (int)$customer['id'];
		flash('notice', 'You\'re signed in as '.$customer['email'].'.');
		$this->redirect($after);
	}

	//POST /account/update: the saved address
	function update(){
		$this->requireCustomer();
		list($clean, $errors) = PouchOrders::validateCustomer(array_merge($_POST, array('email' => $this->customer['email'])));
		unset($errors['notes']);
		if(count($errors) === 0){
			PouchCustomers::saveAddress($this->db, $this->customer, $clean);
			flash('notice', 'Your address was saved.');
			$this->redirect('/account');
		}
		$this->showAccount(array_intersect_key($clean, array_flip(PouchCustomers::ADDRESS_FIELDS)), $errors);
	}

	//POST /account/sign-out
	function sign_out(){
		unset($_SESSION[PouchCustomers::SESSION_KEY]);
		regenerateSession();
		flash('notice', 'You\'re signed out.');
		$this->redirect('/');
	}

	//POST /account/delete: the store keeps the orders, without the account
	function delete(){
		$this->requireCustomer();
		PouchCustomers::delete($this->db, $this->customer);
		unset($_SESSION[PouchCustomers::SESSION_KEY]);
		regenerateSession();
		flash('notice', 'Your account was deleted. The store keeps records of your past orders.');
		$this->redirect('/');
	}

	//Only pages listed here, or a product's in the library, so a link can't send
	//someone to another site after they sign in
	private static function returnPath($return){
		if(strpos((string)$return, 'library/') === 0 && PouchText::isSlug(substr($return, 8))){
			return '/'.$return;
		}
		return self::RETURNS[$return] ?? null;
	}

	private function requireCustomer(){
		if($this->customer === null){
			$this->redirect('/account/sign-in');
		}
	}

	private function privatePage(){
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		$this->seo(array('noindex' => true));
	}

	private function showSignIn($email, $error){
		$this->values['email'] = $email;
		$this->values['errors'] = $error === null ? array() : array('email' => $error);
		$this->values['sent'] = isset($this->query_string['sent']);
		$this->values['returning_to_checkout'] = ($_SESSION['pouch_after_sign_in'] ?? '') === 'checkout';
		$this->title('Sign in');
		$this->seo(array('noindex' => true));
	}

	private function showAccount(array $address, array $errors){
		header('Cache-Control: no-store');
		$this->values['orders'] = PouchCustomers::orders($this->db, $this->customer);
		$this->values['address'] = $address;
		$this->values['has_software'] = count(PouchReleases::library($this->db, $this->customer)) > 0;
		$this->values['errors'] = $errors;
		$this->title('Your account');
		$this->seo(array('noindex' => true));
	}
}
?>
