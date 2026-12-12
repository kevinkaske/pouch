<?php
//Admin accounts: everyone listed here can manage the whole store
class AdminUsersController extends AdminController{
	public $post_only_actions = array('create', 'delete');

	//GET /admin/admins
	function index(){
		$this->db->orderBy('name', 'asc');
		$this->values['admins'] = $this->db->get('admin_users', null, array('id', 'name', 'email', 'last_login_at', 'created_at'));
		$this->title('Admins');
	}

	//GET /admin/admins/new
	function new(){
		$this->form(array('name' => '', 'email' => ''), array());
	}

	//POST /admin/admins/create
	function create(){
		list($admin, $errors) = PouchAuth::validateProfile($this->db, $_POST);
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
			flash('notice', $admin['name'].' can now sign in at '.appUrl('/admin').'. Share their password with them privately, and ask them to change it under Your account.');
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
		$this->db->where('id', $admin['id']);
		$this->db->delete('admin_users');
		flash('notice', $admin['name'].' was removed and can no longer sign in.');
		$this->redirect('/admin/admins');
	}

	private function form(array $admin, array $errors){
		$this->values['admin_form'] = $admin;
		$this->values['errors'] = $errors;
		$this->title('Add an admin');
	}
}
?>
