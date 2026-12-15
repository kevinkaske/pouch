<?php
//First-run setup: create the first admin account and name the store. Only
//available while there are no admin accounts.
class SetupController extends ApplicationController{
	public $post_only_actions = array('create');

	function __construct($controller, $action, $id){
		parent::__construct($controller, $action, $id);
		if($this->adminExists()){
			$this->redirect('/admin/login');
		}
		$this->layout = 'auth';
	}

	//GET /setup
	function index(){
		$this->values['form'] = array('store_name' => '', 'name' => '', 'email' => '', 'sample_data' => '1');
		$this->values['errors'] = array();
		$this->title('Set up Pouch');
	}

	//POST /setup/create
	function create(){
		$errors = array();
		$store_name = PouchText::input($_POST['store_name'] ?? '');
		if($store_name === '' || PouchText::length($store_name) > 80){
			$errors['store_name'] = 'Enter a store name of up to 80 characters.';
		}
		list($admin, $admin_errors) = PouchAuth::validateNewAdmin($_POST);
		$errors = array_merge($errors, $admin_errors);
		$key_error = PouchAuth::setupKeyError($_POST['setup_key'] ?? null, $this->config);
		if($key_error !== null){
			$errors['setup_key'] = $key_error;
		}

		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$admin_id = $this->transaction(function($db) use ($admin, $store_name, $now){
				//Checked again inside the transaction so two setup forms can't both win
				if((int)$db->rawQueryOne('SELECT COUNT(*) AS admins FROM admin_users FOR UPDATE')['admins'] > 0){
					return null;
				}
				$id = $db->insert('admin_users', array(
					'name' => $admin['name'],
					'email' => $admin['email'],
					'role' => 'owner',
					'password_hash' => password_hash($admin['password'], PASSWORD_DEFAULT, $this->config['password_options']),
					'created_at' => $now,
					'updated_at' => $now,
				));
				PouchSettings::save($db, array('store_name' => $store_name, 'contact_email' => $admin['email']));
				if(!empty($_POST['sample_data'])){
					PouchSampleData::load($db, PouchImages::files($this->config));
				}
				return $id;
			});
			if($admin_id === null){
				$this->redirect('/admin/login');
			}
			$this->db->where('id', $admin_id);
			PouchAuth::signIn($this->db->getOne('admin_users'));
			flash('notice', 'Welcome to Pouch! Your store is set up.');
			$this->redirect('/admin');
		}

		$this->values['form'] = array(
			'store_name' => $store_name, 'name' => $admin['name'], 'email' => $admin['email'],
			'sample_data' => !empty($_POST['sample_data']) ? '1' : '',
		);
		$this->values['errors'] = $errors;
		$this->title('Set up Pouch');
	}
}
?>
