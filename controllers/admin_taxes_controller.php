<?php
//Tax rates by place, and whether shipping is taxed and prices include tax
class AdminTaxesController extends AdminController{
	public $post_only_actions = array('update');

	//GET /admin/taxes
	function index(){
		$rows = array_map(function($rate){
			return array('place' => PouchPlaces::name(PouchTaxes::place($rate)), 'name' => $rate['name'], 'rate' => rtrim(PouchTaxes::percent($rate['rate_bps']), '%'));
		}, PouchTaxes::rates($this->db));
		$this->form($rows, $this->settings['tax_shipping'], $this->settings['prices_include_tax'], array());
	}

	//POST /admin/taxes/update
	function update(){
		$posted = is_array($_POST['taxes'] ?? null) ? array_values($_POST['taxes']) : array();
		list($rates, $errors) = PouchTaxes::validate($posted);
		$tax_shipping = !empty($_POST['tax_shipping']) ? '1' : '0';
		$included = !empty($_POST['prices_include_tax']) ? '1' : '0';
		if(count($errors) === 0){
			PouchTaxes::save($this->db, $rates);
			PouchSettings::save($this->db, array('tax_shipping' => $tax_shipping, 'prices_include_tax' => $included));
			flash('notice', 'Taxes were saved.');
			$this->redirect('/admin/taxes');
		}
		$rows = array_map(function($row){
			$row = is_array($row) ? $row : array();
			return array('place' => PouchText::input($row['place'] ?? ''), 'name' => PouchText::input($row['name'] ?? ''), 'rate' => PouchText::input($row['rate'] ?? ''));
		}, array_slice($posted, 0, PouchTaxes::MAX_RATES));
		$this->form($rows, $tax_shipping, $included, $errors);
	}

	//Rows always end with three blank ones to add more
	private function form(array $rows, $tax_shipping, $included, array $errors){
		$blank = 0;
		foreach($rows as $row){
			$blank = implode('', $row) === '' ? $blank + 1 : 0;
		}
		for($i = $blank; $i < 3 && count($rows) < PouchTaxes::MAX_RATES; $i++){
			$rows[] = array('place' => '', 'name' => '', 'rate' => '');
		}
		$this->values['rows'] = $rows;
		$this->values['tax_shipping'] = $tax_shipping;
		$this->values['prices_include_tax'] = $included;
		$this->values['errors'] = $errors;
		$this->title('Taxes');
	}
}
?>
