<?php
class AdminSessionsController extends ApplicationController{
	public $post_only_actions = array('create', 'check_code', 'logout');

	function __construct($controller, $action, $id){
		parent::__construct($controller, $action, $id);
		$this->layout = 'auth';
		header('Cache-Control: no-store');
	}

	//GET /admin/login
	function login(){
		if(!$this->adminExists()){
			$this->redirect('/setup');
		}
		if($this->currentAdmin()){
			$this->redirect('/admin');
		}
		$this->values['email'] = '';
		$this->values['error'] = null;
		$this->title('Sign in');
	}

	//POST /admin/session
	function create(){
		$email = PouchText::input($_POST['email'] ?? '');
		$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
		list($admin, $error) = PouchAuth::attempt($this->db, $email, $password, $_SERVER['REMOTE_ADDR'] ?? '', $this->config);

		if($admin){
			if(PouchAdminCodes::isOn($admin)){
				PouchAdminCodes::ask($admin);
				$this->redirect('/admin/login/code');
			}
			$this->enter($admin);
		}

		http_response_code(422);
		$this->values['email'] = $email;
		$this->values['error'] = $error;
		$this->title('Sign in');
	}

	//GET /admin/login/code: after the password, for admins who use codes
	function code(){
		$this->pendingAdmin();
		$this->values['error'] = null;
		$this->title('Enter your code');
	}

	//POST /admin/session/code with code
	function check_code(){
		$admin = $this->pendingAdmin();
		$error = PouchAdminCodes::check($this->db, $admin, $_POST['code'] ?? '', $_SERVER['REMOTE_ADDR'] ?? '', $this->config);
		if($error === null){
			$this->enter($admin);
		}
		http_response_code(422);
		$this->values['error'] = $error;
		$this->title('Enter your code');
	}

	private function pendingAdmin(){
		$admin = PouchAdminCodes::pending($this->db);
		if($admin === null){
			flash('error', 'Please sign in again.');
			$this->redirect('/admin/login');
		}
		return $admin;
	}

	private function enter(array $admin){
		PouchAuth::signIn($admin);
		$this->db->where('id', $admin['id']);
		$this->db->update('admin_users', array('last_login_at' => date('Y-m-d H:i:s')));
		$return_to = $_SESSION['pouch_return_to'] ?? '/admin';
		unset($_SESSION['pouch_return_to']);
		//Only ever return to an admin page in this app
		if(!is_string($return_to) || preg_match('#^/admin(?:[/?]|$)#', $return_to) !== 1){
			$return_to = '/admin';
		}
		$this->redirect($return_to);
	}

	//POST /admin/logout
	function logout(){
		unset($_SESSION['pouch_admin_id'], $_SESSION['pouch_admin_session_version'], $_SESSION['pouch_return_to']);
		regenerateSession();
		flash('notice', 'You have signed out.');
		$this->redirect('/admin/login');
	}
}
?>
