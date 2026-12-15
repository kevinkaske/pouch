<?php
//Admin accounts and their roles. Only owners reach this page (PouchRoles).
class AdminUsersController extends AdminController{
	public $post_only_actions = array('create', 'delete', 'role', 'disable_codes');

	//GET /admin/admins
	function index(){
		$this->db->orderBy('name', 'asc');
		$this->values['admins'] = $this->db->get('admin_users', null, array('id', 'name', 'email', 'role', 'last_login_at', 'created_at', 'totp_secret'));
		$this->title('Admins');
	}

	//GET /admin/admins/new
	function new(){
		$this->form(array('name' => '', 'email' => '', 'role' => PouchRoles::DEFAULT_ROLE), array());
	}

	//POST /admin/admins/create
	function create(){
		list($admin, $errors) = PouchAuth::validateProfile($this->db, $_POST);
		$admin['role'] = PouchText::input($_POST['role'] ?? '');
		if(!isset(PouchRoles::ROLES[$admin['role']])){
			$errors['role'] = 'Choose a role.';
			$admin['role'] = PouchRoles::DEFAULT_ROLE;
		}
		$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
		if(($error = PouchAuth::passwordError($password)) !== null){
			$errors['password'] = $error;
		}
		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$this->db->insert('admin_users', array_merge($admin, array(
				'password_hash' => password_hash($password, PASSWORD_DEFAULT, $this->config['password_options']),
				'created_at' => $now,
				'updated_at' => $now,
			)));
			flash('notice', $admin['name'].' ('.PouchRoles::label($admin['role']).') can now sign in at '.appUrl('/admin').'. Share their password with them privately, and ask them to change it under Your account.');
			$this->redirect('/admin/admins');
		}
		$this->form($admin, $errors);
	}

	//POST /admin/admins/delete/{id}
	function delete(){
		$admin = $this->findOr404('admin_users');
		if((int)$admin['id'] === (int)$this->admin['id']){
			flash('error', 'You can\'t remove your own account. Ask another admin to do it.');
			$this->redirect('/admin/admins');
		}
		if($admin['role'] === 'owner' && PouchRoles::owners($this->db) <= 1){
			flash('error', 'A store needs at least one owner.');
			$this->redirect('/admin/admins');
		}
		$this->db->where('id', $admin['id']);
		$this->db->delete('admin_users');
		flash('notice', $admin['name'].' was removed and can no longer sign in.');
		$this->redirect('/admin/admins');
	}

	//POST /admin/admins/role/{id} with role. Takes effect on their next page.
	function role(){
		$target = $this->findOr404('admin_users');
		$role = PouchText::input($_POST['role'] ?? '');
		$error = PouchRoles::changeError($this->db, $this->admin, $target, $role);
		if($error !== null){
			flash('error', $error);
		}elseif($role !== $target['role']){
			$this->db->where('id', $target['id']);
			$this->db->update('admin_users', array('role' => $role, 'updated_at' => date('Y-m-d H:i:s')));
			flash('notice', $target['name'].' is now '.(PouchRoles::label($role) === 'Owner' ? 'an' : 'a').' '.PouchRoles::label($role).'.');
		}
		$this->redirect('/admin/admins');
	}

	//POST /admin/admins/disable-codes/{id}: for someone who lost their
	//authenticator app and recovery codes. Their password still works.
	function disable_codes(){
		$target = $this->findOr404('admin_users');
		if((int)$target['id'] === (int)$this->admin['id']){
			$this->redirect('/admin/account/codes');
		}
		PouchAdminCodes::turnOff($this->db, $target);
		flash('notice', $target['name'].' can sign in with just their password now. Ask them to turn codes on again under Your account.');
		$this->redirect('/admin/admins');
	}

	private function form(array $admin, array $errors){
		$this->values['admin_form'] = $admin;
		$this->values['errors'] = $errors;
		$this->title('Add an admin');
	}
}
?>
