<?php
//"Forgot your password?" for admins: a one-time link by email
class AdminPasswordsController extends ApplicationController{
	public $post_only_actions = array('send', 'update');

	function __construct($controller, $action, $id){
		parent::__construct($controller, $action, $id);
		$this->layout = 'auth';
		header('Cache-Control: no-store');
		//Keep the token in reset links out of other sites' logs
		header('Referrer-Policy: no-referrer');
	}

	//GET /admin/forgot-password
	function forgot(){
		$this->values['email'] = '';
		$this->values['email_ready'] = PouchMail::isConfigured($this->config) || $this->config['env'] === 'dev';
		$this->title('Forgot your password?');
	}

	//POST /admin/forgot-password/send
	function send(){
		$email = PouchText::input($_POST['email'] ?? '');
		list($admin, $token) = PouchPasswordResets::create($this->db, $email);
		if($admin && $token){
			$this->notify('passwordReset', $admin, appUrl('/admin/reset-password/'.$token));
		}
		//The same answer either way, so this page can't be used to find admin emails
		flash('notice', 'If '.$email.' belongs to an admin, we\'ve emailed a link to reset the password. It works for '.PouchPasswordResets::LIFETIME_MINUTES.' minutes.');
		$this->redirect('/admin/login');
	}

	//GET /admin/reset-password/{token}
	function reset(){
		$this->findAdmin();
		$this->values['token'] = (string)$this->id;
		$this->values['errors'] = array();
		$this->title('Choose a new password');
	}

	//POST /admin/reset-password/update/{token}
	function update(){
		$admin = $this->findAdmin();
		$password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
		$errors = array();
		if(($error = PouchAuth::passwordError($password)) !== null){
			$errors['new_password'] = $error;
		}elseif($password !== ($_POST['confirm_password'] ?? null)){
			$errors['confirm_password'] = 'The passwords don\'t match.';
		}
		if(count($errors) === 0){
			PouchPasswordResets::complete($this->db, $admin, $password, $this->config);
			flash('notice', 'Your password was changed. Sign in with your new password.');
			$this->redirect('/admin/login');
		}
		http_response_code(422);
		$this->values['token'] = (string)$this->id;
		$this->values['errors'] = $errors;
		$this->title('Choose a new password');
	}

	private function findAdmin(){
		$admin = PouchPasswordResets::find($this->db, (string)$this->id);
		if(!$admin){
			flash('error', 'That reset link has expired or was already used. Ask for a new one.');
			$this->redirect('/admin/forgot-password');
		}
		return $admin;
	}
}
?>
