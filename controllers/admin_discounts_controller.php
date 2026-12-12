<?php
class AdminDiscountsController extends AdminController{
	public $post_only_actions = array('create', 'update', 'delete');

	//GET /admin/discounts
	function index(){
		$this->db->orderBy('created_at', 'desc');
		$this->values['discounts'] = $this->db->get('discounts');
		$this->title('Discounts');
	}

	//GET /admin/discounts/new
	function new(){
		$this->form(array(
			'id' => null, 'code' => '', 'kind' => 'percent', 'value' => 0, 'min_subtotal_cents' => null, 'starts_at' => null,
			'ends_at' => null, 'usage_limit' => null, 'used_count' => 0, 'once_per_customer' => 0, 'active' => 1,
		), array(), 'New discount');
	}

	//POST /admin/discounts/create
	function create(){
		list($discount, $errors) = PouchDiscounts::validate($this->db, $_POST);
		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$this->db->insert('discounts', array_merge($discount, array('created_at' => $now, 'updated_at' => $now)));
			flash('notice', 'Discount code '.$discount['code'].' was created.');
			$this->redirect('/admin/discounts');
		}
		$this->form(array_merge($discount, array('id' => null, 'used_count' => 0)), $errors, 'New discount', $_POST);
	}

	//GET /admin/discounts/edit/{id}
	function edit(){
		$discount = $this->findOr404('discounts');
		$this->form($discount, array(), $discount['code']);
	}

	//POST /admin/discounts/update/{id}
	function update(){
		$existing = $this->findOr404('discounts');
		list($discount, $errors) = PouchDiscounts::validate($this->db, $_POST, $existing['id']);
		if(count($errors) === 0){
			$discount['updated_at'] = date('Y-m-d H:i:s');
			$this->db->where('id', $existing['id']);
			$this->db->update('discounts', $discount);
			flash('notice', 'Discount code '.$discount['code'].' was saved.');
			$this->redirect('/admin/discounts');
		}
		$this->form(array_merge($existing, $discount), $errors, $existing['code'], $_POST);
	}

	//POST /admin/discounts/delete/{id}. Orders keep the code they used.
	function delete(){
		$discount = $this->findOr404('discounts');
		$this->db->where('id', $discount['id']);
		$this->db->delete('discounts');
		flash('notice', 'Discount code '.$discount['code'].' was deleted. Orders that used it still show it.');
		$this->redirect('/admin/discounts');
	}

	//$raw is the posted form, so fields show exactly what was typed when there are errors
	private function form(array $discount, array $errors, $title, ?array $raw = null){
		$typed = function($name, $saved) use ($raw){
			return $raw !== null ? PouchText::input(is_string($raw[$name] ?? null) ? $raw[$name] : '') : $saved;
		};
		$this->values['discount'] = $discount;
		$this->values['fields'] = array(
			'percent' => $typed('percent', $discount['kind'] === 'percent' && $discount['value'] ? rtrim(rtrim(PouchSettings::taxRateToString($discount['value']), '0'), '.') : ''),
			'amount' => $typed('amount', $discount['kind'] === 'fixed' ? PouchMoney::toDecimalString($discount['value']) : ''),
			'min_subtotal' => $typed('min_subtotal', PouchMoney::toDecimalString($discount['min_subtotal_cents'])),
			'starts_on' => $typed('starts_on', $discount['starts_at'] ? substr($discount['starts_at'], 0, 10) : ''),
			'ends_on' => $typed('ends_on', $discount['ends_at'] ? substr($discount['ends_at'], 0, 10) : ''),
			'usage_limit' => $typed('usage_limit', $discount['usage_limit'] === null ? '' : (string)$discount['usage_limit']),
		);
		$this->values['errors'] = $errors;
		$this->title($title);
	}
}
?>
