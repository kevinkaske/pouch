<?php
//The signed-in admin's own name, email and password
class AdminAccountController extends AdminController{
	public $post_only_actions = array('update', 'password');

	//GET /admin/account
	function index(){
		$this->form(array('name' => $this->admin['name'], 'email' => $this->admin['email']), array(), array());
	}

	//POST /admin/account/update
	function update(){
		list($profile, $errors) = PouchAuth::validateProfile($this->db, $_POST, $this->admin['id']);
		if(count($errors) === 0){
			$this->db->where('id', $this->admin['id']);
			$this->db->update('admin_users', array_merge($profile, array('updated_at' => date('Y-m-d H:i:s'))));
			flash('notice', 'Your details were saved.');
			$this->redirect('/admin/account');
		}
		$this->form($profile, $errors, array());
	}

	//POST /admin/account/password
	function password(){
		$current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
		$new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
		$errors = array();
		if(!password_verify($current, $this->admin['password_hash'])){
			$errors['current_password'] = 'That isn\'t your current password.';
		}
		if(($error = PouchAuth::passwordError($new)) !== null){
			$errors['new_password'] = $error;
		}elseif($new !== ($_POST['confirm_password'] ?? null)){
			$errors['confirm_password'] = 'The new passwords don\'t match.';
		}
		if(count($errors) === 0){
			$version = PouchAuth::changePassword($this->db, $this->admin, $new, $this->config);
			//Keep this browser signed in; every other session is signed out
			PouchAuth::signIn(array_merge($this->admin, array('session_version' => $version)));
			flash('notice', 'Your password was changed. You were signed out everywhere else.');
			$this->redirect('/admin/account');
		}
		http_response_code(422);
		$this->form(array('name' => $this->admin['name'], 'email' => $this->admin['email']), array(), $errors);
	}

	private function form(array $profile, array $profile_errors, array $password_errors){
		$this->values['profile'] = $profile;
		$this->values['profile_errors'] = $profile_errors;
		$this->values['password_errors'] = $password_errors;
		$this->title('Your account');
	}
}
?>
