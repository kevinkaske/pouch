<?php
//Tax rates by place and tax class, the tax classes themselves, and whether
//shipping is taxed and prices include tax
class AdminTaxesController extends AdminController{
	public $post_only_actions = array('update');

	//GET /admin/taxes
	function index(){
		$rows = array_map(function($rate){
			return array('place' => PouchPlaces::name(PouchTaxes::place($rate)), 'class' => (string)$rate['tax_class_id'], 'name' => $rate['name'], 'rate' => rtrim(PouchTaxes::percent($rate['rate_bps']), '%'));
		}, PouchTaxes::rates($this->db));
		$classes = array();
		foreach(PouchTaxes::classes($this->db) as $id => $name){
			$classes[] = array('id' => (string)$id, 'name' => $name);
		}
		$this->form($rows, $classes, $this->settings['tax_shipping'], $this->settings['prices_include_tax'], array());
	}

	//POST /admin/taxes/update
	function update(){
		$existing = PouchTaxes::classes($this->db);
		$posted_classes = is_array($_POST['classes'] ?? null) ? array_values($_POST['classes']) : array();
		list($classes, $class_errors) = PouchTaxes::validateClasses($posted_classes, $existing);
		//Rates can use the classes that are kept
		$kept = array();
		foreach($classes as $class){
			if($class['id'] !== null){
				$kept[$class['id']] = $class['name'];
			}
		}
		$posted = is_array($_POST['taxes'] ?? null) ? array_values($_POST['taxes']) : array();
		list($rates, $errors) = PouchTaxes::validate($posted, $kept);
		$errors = array_merge($class_errors, $errors);
		$tax_shipping = !empty($_POST['tax_shipping']) ? '1' : '0';
		$included = !empty($_POST['prices_include_tax']) ? '1' : '0';
		if(count($errors) === 0){
			PouchTaxes::saveClasses($this->db, $classes);
			PouchTaxes::save($this->db, $rates);
			PouchSettings::save($this->db, array('tax_shipping' => $tax_shipping, 'prices_include_tax' => $included));
			flash('notice', 'Taxes were saved.');
			$this->redirect('/admin/taxes');
		}
		$rows = array_map(function($row){
			$row = is_array($row) ? $row : array();
			return array('place' => PouchText::input($row['place'] ?? ''), 'class' => PouchText::input($row['class'] ?? ''), 'name' => PouchText::input($row['name'] ?? ''), 'rate' => PouchText::input($row['rate'] ?? ''));
		}, array_slice($posted, 0, PouchTaxes::MAX_RATES));
		$class_rows = array_map(function($row){
			$row = is_array($row) ? $row : array();
			return array('id' => PouchText::input($row['id'] ?? ''), 'name' => PouchText::input($row['name'] ?? ''));
		}, array_slice($posted_classes, 0, PouchTaxes::MAX_CLASSES));
		$this->form($rows, $class_rows, $tax_shipping, $included, $errors);
	}

	//Rows always end with blank ones to add more: three rates and one class
	private function form(array $rows, array $class_rows, $tax_shipping, $included, array $errors){
		$blank = 0;
		foreach($rows as $row){
			$blank = $row['place'].$row['name'].$row['rate'] === '' ? $blank + 1 : 0;
		}
		for($i = $blank; $i < 3 && count($rows) < PouchTaxes::MAX_RATES; $i++){
			$rows[] = array('place' => '', 'class' => '', 'name' => '', 'rate' => '');
		}
		$last = end($class_rows);
		if(($last === false || $last['name'] !== '') && count($class_rows) < PouchTaxes::MAX_CLASSES){
			$class_rows[] = array('id' => '', 'name' => '');
		}
		$this->values['rows'] = $rows;
		$this->values['class_rows'] = $class_rows;
		//The classes rates can use: the saved ones
		$this->values['classes'] = PouchTaxes::classes($this->db);
		$this->values['tax_shipping'] = $tax_shipping;
		$this->values['prices_include_tax'] = $included;
		$this->values['errors'] = $errors;
		$this->title('Taxes');
	}
}
?>
