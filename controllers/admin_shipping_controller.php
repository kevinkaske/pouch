<?php
//Shipping zones: groups of places, each with the rates shoppers choose from
class AdminShippingController extends AdminController{
	public $post_only_actions = array('create', 'update', 'delete');

	//GET /admin/shipping
	function index(){
		$this->values['zones'] = PouchShipping::zones($this->db);
		$this->title('Shipping');
	}

	//GET /admin/shipping/new
	function new(){
		$this->form(array('id' => null, 'name' => ''), '', array(), array(), 'New shipping zone');
	}

	//POST /admin/shipping/create
	function create(){
		list($zone, $rates, $errors) = PouchShipping::validateZone($this->db, $_POST, null, $this->settings['weight_unit']);
		if(count($errors) === 0){
			PouchShipping::saveZone($this->db, $zone, $rates);
			flash('notice', 'The '.$zone['name'].' zone was created.');
			$this->redirect('/admin/shipping');
		}
		$this->form(array('id' => null, 'name' => $zone['name']), PouchText::input($_POST['places'] ?? ''), $this->postedRates(), $errors, 'New shipping zone');
	}

	//GET /admin/shipping/edit/{id}
	function edit(){
		$zone = $this->findZone();
		$unit = $this->settings['weight_unit'];
		$rates = array_map(function($rate) use ($unit){
			return array(
				'id' => (string)$rate['id'], 'name' => $rate['name'], 'price' => PouchMoney::toDecimalString($rate['price_cents']),
				'free_over' => PouchMoney::toDecimalString($rate['free_over_cents']),
				'min_weight' => PouchWeight::toInput($rate['min_weight_grams'], $unit), 'max_weight' => PouchWeight::toInput($rate['max_weight_grams'], $unit),
			);
		}, $zone['rates']);
		$this->form($zone, implode(', ', array_map(array('PouchPlaces', 'name'), $zone['places'])), $rates, array(), $zone['name']);
	}

	//POST /admin/shipping/update/{id}
	function update(){
		$existing = $this->findZone();
		list($zone, $rates, $errors) = PouchShipping::validateZone($this->db, $_POST, $existing['id'], $this->settings['weight_unit']);
		if(count($errors) === 0){
			PouchShipping::saveZone($this->db, $zone, $rates, $existing['id']);
			flash('notice', 'The '.$zone['name'].' zone was saved.');
			$this->redirect('/admin/shipping');
		}
		$this->form($existing, PouchText::input($_POST['places'] ?? ''), $this->postedRates(), $errors, $existing['name']);
	}

	//POST /admin/shipping/delete/{id}. Past orders keep their shipping details.
	function delete(){
		$zone = $this->findZone();
		$this->db->where('id', $zone['id']);
		$this->db->delete('shipping_zones');
		flash('notice', 'The '.$zone['name'].' zone was deleted. Shoppers in its places can\'t check out until another zone covers them.');
		$this->redirect('/admin/shipping');
	}

	private function findZone(){
		$row = $this->findOr404('shipping_zones');
		foreach(PouchShipping::zones($this->db) as $zone){
			if((int)$zone['id'] === (int)$row['id']){
				return $zone;
			}
		}
		$this->notFound();
	}

	//The rate rows as typed, for showing the form again
	private function postedRates(){
		$rows = array();
		foreach(is_array($_POST['rates'] ?? null) ? array_values($_POST['rates']) : array() as $row){
			$row = is_array($row) ? $row : array();
			$rows[] = array(
				'id' => PouchText::input($row['id'] ?? ''), 'name' => PouchText::input($row['name'] ?? ''),
				'price' => PouchText::input($row['price'] ?? ''), 'free_over' => PouchText::input($row['free_over'] ?? ''),
				'min_weight' => PouchText::input($row['min_weight'] ?? ''), 'max_weight' => PouchText::input($row['max_weight'] ?? ''),
			);
		}
		return array_slice($rows, 0, PouchShipping::MAX_RATES);
	}

	//Rate rows always end with blank ones to add more
	private function form(array $zone, $places, array $rates, array $errors, $title){
		$blank = array('id' => '', 'name' => '', 'price' => '', 'free_over' => '', 'min_weight' => '', 'max_weight' => '');
		if(count($rates) === 0){
			$rates[] = array_merge($blank, array('name' => 'Standard'));
		}
		while(count($rates) < PouchShipping::MAX_RATES && count(array_filter($rates, function($r){ return $r['name'] === '' && $r['price'] === ''; })) < 2){
			$rates[] = $blank;
		}
		$this->values['zone'] = $zone;
		$this->values['places'] = $places;
		$this->values['rates'] = $rates;
		$this->values['errors'] = $errors;
		$this->title($title);
	}
}
?>
