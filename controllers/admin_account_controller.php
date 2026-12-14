<?php
//The signed-in admin's own name, email, password and appearance
class AdminAccountController extends AdminController{
	public $post_only_actions = array('update', 'password', 'appearance');

	//How the admin looks: color_mode => label
	const APPEARANCES = array('light' => 'Light', 'dark' => 'Dark', 'auto' => 'Match your device');

	//GET /admin/account
	function index(){
		$this->form(array('name' => $this->admin['name'], 'email' => $this->admin['email']), array(), array());
	}

	//POST /admin/account/update
	function update(){
		list($profile, $errors) = PouchAuth::validateProfile($this->db, $_POST, $this->admin['id']);
		$email_changed = $profile['email'] !== $this->admin['email'];
		//The email is how the account is recovered, so changing it takes the
		//password: someone using a browser left signed in can't take it over
		if($email_changed && !isset($errors['email'])){
			$current = is_string($_POST['email_password'] ?? null) ? $_POST['email_password'] : '';
			if(!password_verify($current, $this->admin['password_hash'])){
				$errors['email_password'] = $current === '' ? 'Enter your current password to change your email.' : 'That isn\'t your current password.';
			}
		}
		if(count($errors) === 0){
			$this->db->where('id', $this->admin['id']);
			$this->db->update('admin_users', array_merge($profile, array('updated_at' => date('Y-m-d H:i:s'))));
			if($email_changed){
				$this->notify('adminEmailChanged', $this->admin, $profile['email']);
			}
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

	//POST /admin/account/appearance, from Your account or the sidebar's
	//light/dark switch. The switch sends return_to (the admin page it's on) and,
	//from its script, X-Requested-With: fetch, which gets an empty reply.
	function appearance(){
		$mode = is_string($_POST['color_mode'] ?? null) && isset(self::APPEARANCES[$_POST['color_mode']]) ? $_POST['color_mode'] : 'light';
		$this->db->where('id', $this->admin['id']);
		$this->db->update('admin_users', array('color_mode' => $mode, 'updated_at' => date('Y-m-d H:i:s')));
		if(($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'){
			header('Cache-Control: no-store');
			$this->halt(204, '');
		}
		$return_to = is_string($_POST['return_to'] ?? null) ? $_POST['return_to'] : '';
		if(PouchAuth::isAdminPath($return_to)){
			$this->redirect($return_to);
		}
		flash('notice', 'Your appearance was saved.');
		$this->redirect('/admin/account#appearance-heading');
	}

	private function form(array $profile, array $profile_errors, array $password_errors){
		$this->values['profile'] = $profile;
		$this->values['profile_errors'] = $profile_errors;
		$this->values['password_errors'] = $password_errors;
		$this->values['color_mode'] = $this->admin['color_mode'] ?? 'light';
		$this->title('Your account');
	}
}
?>
