<?php
//The signed-in admin's own name, email, password and appearance
class AdminAccountController extends AdminController{
	public $post_only_actions = array('update', 'password', 'appearance', 'enable_codes', 'disable_codes', 'recovery_codes');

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

	//GET /admin/account/codes: turn sign-in codes on or off
	function codes(){
		$this->codesPage(array());
	}

	//POST /admin/account/codes/enable with code (from the app) and password
	function enable_codes(){
		$secret = $_SESSION['pouch_new_totp_secret'] ?? null;
		if(PouchAdminCodes::isOn($this->admin) || !is_string($secret)){
			$this->redirect('/admin/account/codes');
		}
		$errors = $this->passwordErrors();
		if(count($errors) === 0){
			$codes = PouchAdminCodes::turnOn($this->db, $this->admin, $secret, $_POST['code'] ?? '');
			if($codes !== null){
				unset($_SESSION['pouch_new_totp_secret']);
				//Keep this browser signed in; every other session is signed out
				PouchAuth::signIn(array_merge($this->admin, array('session_version' => (int)$this->admin['session_version'] + 1)));
				$_SESSION['pouch_recovery_codes'] = $codes;
				flash('notice', 'Codes are on. You were signed out everywhere else.');
				$this->redirect('/admin/account/codes');
			}
			$errors['code'] = 'That code isn\'t right. Enter the one your app shows now, and check that your phone\'s time is set automatically.';
		}
		http_response_code(422);
		$this->codesPage($errors);
	}

	//POST /admin/account/codes/recovery with password: new recovery codes
	function recovery_codes(){
		$errors = $this->passwordErrors();
		if(count($errors) === 0 && PouchAdminCodes::isOn($this->admin)){
			$_SESSION['pouch_recovery_codes'] = PouchAdminCodes::replaceRecoveryCodes($this->db, $this->admin['id']);
			$this->redirect('/admin/account/codes');
		}
		http_response_code(422);
		$this->codesPage($errors);
	}

	//POST /admin/account/codes/disable with password
	function disable_codes(){
		$errors = $this->passwordErrors();
		if(count($errors) === 0){
			PouchAdminCodes::turnOff($this->db, $this->admin);
			flash('notice', 'Codes are off. Your password alone signs you in.');
			$this->redirect('/admin/account');
		}
		http_response_code(422);
		$this->codesPage($errors);
	}

	private function passwordErrors(){
		$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
		return password_verify($password, $this->admin['password_hash']) ? array() : array('password' => $password === '' ? 'Enter your password.' : 'That isn\'t your password.');
	}

	private function codesPage(array $errors){
		$on = PouchAdminCodes::isOn($this->admin);
		if(!$on && !is_string($_SESSION['pouch_new_totp_secret'] ?? null)){
			$_SESSION['pouch_new_totp_secret'] = PouchAdminCodes::newSecret();
		}
		$secret = $on ? null : $_SESSION['pouch_new_totp_secret'];
		$this->values['secret'] = $secret;
		$this->values['qr_code'] = $secret === null ? null : PouchAdminCodes::qrCode(PouchAdminCodes::uri($secret, $this->admin['email'], $this->settings['store_name']));
		$this->values['codes_left'] = $on ? PouchAdminCodes::recoveryCodesLeft($this->db, $this->admin['id']) : 0;
		//Shown once
		$this->values['recovery_codes'] = $_SESSION['pouch_recovery_codes'] ?? null;
		unset($_SESSION['pouch_recovery_codes']);
		$this->values['errors'] = $errors;
		$this->title('Sign-in codes');
	}

	private function form(array $profile, array $profile_errors, array $password_errors){
		$this->values['profile'] = $profile;
		$this->values['profile_errors'] = $profile_errors;
		$this->values['password_errors'] = $password_errors;
		$this->values['codes_on'] = PouchAdminCodes::isOn($this->admin);
		$this->values['color_mode'] = $this->admin['color_mode'] ?? 'light';
		$this->title('Your account');
	}
}
?>
