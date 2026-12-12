<?php
class AdminSettingsController extends AdminController{
	public $post_only_actions = array('update');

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
			'payment_instructions' => $s['payment_instructions'],
			'store_accent' => $s['store_accent'],
			'show_powered_by' => $s['show_powered_by'],
		), array());
	}

	//POST /admin/settings/update
	function update(){
		list($clean, $errors) = PouchSettings::validate($_POST);
		if(count($errors) === 0){
			PouchSettings::save($this->db, $clean);
			flash('notice', 'Settings were saved.');
			$this->redirect('/admin/settings');
		}
		$fields = array();
		foreach(array('store_name', 'store_tagline', 'store_description', 'contact_email', 'currency', 'shipping_flat', 'free_shipping_over', 'tax_rate', 'payment_instructions', 'store_accent') as $name){
			$fields[$name] = PouchText::input($_POST[$name] ?? '');
		}
		$fields['show_powered_by'] = !empty($_POST['show_powered_by']) ? '1' : '0';
		$this->form($fields, $errors);
	}

	private function form(array $fields, array $errors){
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		$this->title('Settings');
	}
}
?>
