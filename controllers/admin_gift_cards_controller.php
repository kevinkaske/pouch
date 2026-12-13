<?php
//Gift cards and store credit. A card's code is shown once, right after it's
//issued (and emailed, when there's an address); after that only its last four
//characters are known.
class AdminGiftCardsController extends AdminController{
	public $post_only_actions = array('create', 'adjust', 'disable', 'enable');
	//The code of a card just issued, shown once on its page
	const JUST_ISSUED = 'pouch_gift_card_issued';

	//GET /admin/gift-cards
	function index(){
		$q = PouchText::input($this->query_string['q'] ?? '');
		$page = max(1, (int)($this->query_string['page'] ?? 1));
		list($this->values['cards'], $this->values['total_pages']) = PouchGiftCards::forAdmin($this->db, $q, $page);
		$this->values['q'] = $q;
		$this->values['page'] = $page;
		$this->title('Gift cards');
	}

	//GET /admin/gift-cards/new
	function new(){
		$this->values['fields'] = array('amount' => '', 'email' => '', 'note' => '', 'send' => true);
		$this->values['errors'] = array();
		$this->title('Issue a gift card');
	}

	//POST /admin/gift-cards/create
	function create(){
		list($clean, $errors) = PouchGiftCards::validate($_POST, $this->settings['currency']);
		$send = !empty($_POST['send']);
		if($send && $clean['email'] === '' && !isset($errors['email'])){
			$errors['email'] = 'Enter the email address to send the card to, or turn off sending it.';
		}
		if(count($errors) === 0){
			list($id, $code) = PouchGiftCards::issue($this->db, $clean['amount_cents'], $this->settings['currency'], $clean['email'], $clean['note'], 'admin', $this->admin);
			if($send){
				$this->notify('giftCardIssued', $id, $code);
			}
			$_SESSION[self::JUST_ISSUED] = array('id' => $id, 'code' => $code, 'sent' => $send);
			$this->redirect('/admin/gift-cards/'.$id);
		}
		$this->values['fields'] = array(
			'amount' => PouchText::input($_POST['amount'] ?? ''),
			'email' => $clean['email'],
			'note' => $clean['note'],
			'send' => $send,
		);
		$this->values['errors'] = $errors;
		$this->title('Issue a gift card');
	}

	//GET /admin/gift-cards/{id}
	function show(){
		$card = $this->findOr404('gift_cards');
		$issued = $_SESSION[self::JUST_ISSUED] ?? null;
		if(is_array($issued) && (int)$issued['id'] === (int)$card['id']){
			unset($_SESSION[self::JUST_ISSUED]);
			$this->values['issued'] = $issued;
		}else{
			$this->values['issued'] = null;
		}
		$this->showCard($card, array('adjust' => '', 'note' => ''), array());
	}

	//POST /admin/gift-cards/adjust/{id} with adjust ("10.00" or "-10.00") and note
	function adjust(){
		$card = $this->findOr404('gift_cards');
		list($cents, $note, $errors) = PouchGiftCards::validateAdjustment($card, $_POST);
		if(count($errors) === 0){
			PouchGiftCards::credit($this->db, $card['id'], $cents, 'adjusted', null, $this->admin, $note);
			$card = PouchGiftCards::findById($this->db, $card['id']);
			flash('notice', 'The balance of gift card '.PouchGiftCards::label($card).' is now '.PouchMoney::format($card['balance_cents'], $card['currency']).'.');
			$this->redirect('/admin/gift-cards/'.$card['id']);
		}
		$this->values['issued'] = null;
		$this->showCard($card, array('adjust' => PouchText::input($_POST['adjust'] ?? ''), 'note' => $note), $errors);
	}

	//POST /admin/gift-cards/disable/{id}: it can't be spent until enabled again
	function disable(){
		$card = $this->findOr404('gift_cards');
		PouchGiftCards::setDisabled($this->db, $card, true);
		flash('notice', 'Gift card '.PouchGiftCards::label($card).' was disabled. It can\'t be spent until you enable it again.');
		$this->redirect('/admin/gift-cards/'.$card['id']);
	}

	//POST /admin/gift-cards/enable/{id}
	function enable(){
		$card = $this->findOr404('gift_cards');
		PouchGiftCards::setDisabled($this->db, $card, false);
		flash('notice', 'Gift card '.PouchGiftCards::label($card).' was enabled.');
		$this->redirect('/admin/gift-cards/'.$card['id']);
	}

	private function showCard(array $card, array $fields, array $errors){
		$this->values['card'] = $card;
		$this->values['history'] = PouchGiftCards::history($this->db, $card['id']);
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		if($card['order_id'] !== null){
			$this->db->where('id', $card['order_id']);
			$this->values['order_number'] = $this->db->getValue('orders', 'number');
		}else{
			$this->values['order_number'] = null;
		}
		$this->title('Gift card '.PouchGiftCards::label($card));
	}
}
?>
