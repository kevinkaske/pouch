<?php
class AdminSettingsController extends AdminController{
	public $post_only_actions = array('update', 'test_email');

	//The settings this form edits: every one the validator checks
	const CHECKBOXES = array('low_stock_alerts', 'cart_reminders');

	//GET /admin/settings
	function index(){
		$this->form(array_intersect_key($this->settings, array_flip(self::fieldNames())), array());
	}

	//The logo and tab icon: setting => file field
	const IMAGES = array('store_logo' => 'logo', 'store_logo_dark' => 'logo_dark', 'store_icon' => 'icon');

	//POST /admin/settings/update, multipart with optional logo and icon files
	function update(){
		list($clean, $errors) = PouchSettings::validate($_POST, PouchPayments::available($this->config));
		$files = PouchImages::storeFiles($this->config);
		$saved = array();
		if(count($errors) === 0){
			list($saved, $errors) = PouchStoreImages::upload($files, self::IMAGES, ROOT.'/public');
		}
		if(count($errors) === 0){
			PouchSettings::save($this->db, array_merge($clean, $saved));
			PouchStoreImages::replaced($files, $this->settings, $saved);
			flash('notice', 'Settings were saved.');
			$this->redirect('/admin/settings');
		}
		//Show the form again with what was typed
		$fields = array();
		foreach(self::fieldNames() as $name){
			$fields[$name] = in_array($name, self::CHECKBOXES, true) ? (!empty($_POST[$name]) ? '1' : '0') : PouchText::input($_POST[$name] ?? '');
		}
		$this->form($fields, $errors);
	}

	private static function fieldNames(){
		return array_keys(PouchSettings::validate(array())[0]);
	}

	//POST /admin/settings/test-email: send a test to the signed-in admin
	function test_email(){
		$id = PouchMail::send($this->db, $this->admin['email'], 'Test email from '.$this->settings['store_name'], 'test',
			array('admin' => $this->admin), $this->settings, $this->config);
		$this->db->where('id', $id);
		$message = $this->db->getOne('email_messages');
		if($message['status'] === 'sent'){
			flash('notice', PouchMail::isConfigured($this->config)
				? 'A test email was sent to '.$this->admin['email'].'.'
				: 'Email isn\'t set up, so the test email was saved in storage/mail/ instead of being sent.');
		}else{
			flash('error', 'The test email couldn\'t be sent: '.($message['last_error'] ?? 'unknown error'));
		}
		$this->redirect('/admin/settings#email');
	}

	private function form(array $fields, array $errors){
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		$this->values['images'] = array_intersect_key($this->settings, self::IMAGES);
		$this->values['payment_providers'] = PouchPayments::available($this->config);
		$this->values['mail_configured'] = PouchMail::isConfigured($this->config);
		$this->values['mail_from'] = $this->config['mail']['from'];
		$this->db->where('status', array('pending', 'sending', 'failed'), 'IN');
		$this->values['unsent_emails'] = (int)$this->db->getValue('email_messages', 'COUNT(*)');
		$this->title('Settings');
	}
}
?>
