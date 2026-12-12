<?php
class AdminSettingsController extends AdminController{
	public $post_only_actions = array('update', 'test_email');

	//GET /admin/settings
	function index(){
		$s = $this->settings;
		$this->form(array(
			'store_name' => $s['store_name'],
			'store_tagline' => $s['store_tagline'],
			'store_description' => $s['store_description'],
			'contact_email' => $s['contact_email'],
			'currency' => $s['currency'],
			'shipping_flat' => PouchMoney::toDecimalString($s['shipping_flat_cents']),
			'free_shipping_over' => PouchMoney::toDecimalString($s['free_shipping_over_cents']),
			'tax_rate' => PouchSettings::taxRateToString($s['tax_rate_bps']),
			'payment_provider' => $s['payment_provider'],
			'payment_instructions' => $s['payment_instructions'],
			'low_stock_threshold' => $s['low_stock_threshold'],
			'low_stock_alerts' => $s['low_stock_alerts'],
			'store_accent' => $s['store_accent'],
			'show_powered_by' => $s['show_powered_by'],
		), array());
	}

	//POST /admin/settings/update
	function update(){
		list($clean, $errors) = PouchSettings::validate($_POST, PouchPayments::available($this->config));
		if(count($errors) === 0){
			PouchSettings::save($this->db, $clean);
			flash('notice', 'Settings were saved.');
			$this->redirect('/admin/settings');
		}
		$fields = array();
		foreach(array('store_name', 'store_tagline', 'store_description', 'contact_email', 'currency', 'shipping_flat', 'free_shipping_over', 'tax_rate', 'payment_provider', 'payment_instructions', 'low_stock_threshold', 'store_accent') as $name){
			$fields[$name] = PouchText::input($_POST[$name] ?? '');
		}
		$fields['show_powered_by'] = !empty($_POST['show_powered_by']) ? '1' : '0';
		$fields['low_stock_alerts'] = !empty($_POST['low_stock_alerts']) ? '1' : '0';
		$this->form($fields, $errors);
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
		$this->values['payment_providers'] = PouchPayments::available($this->config);
		$this->values['mail_configured'] = PouchMail::isConfigured($this->config);
		$this->values['mail_from'] = $this->config['mail_from'];
		$this->db->where('status', array('pending', 'failed'), 'IN');
		$this->values['unsent_emails'] = (int)$this->db->getValue('email_messages', 'COUNT(*)');
		$this->title('Settings');
	}
}
?>
