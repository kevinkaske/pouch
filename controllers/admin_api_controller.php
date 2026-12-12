<?php
//API keys and webhook endpoints. Owners only (PouchRoles): a key or an
//endpoint can read every order and customer.
class AdminApiController extends AdminController{
	public $post_only_actions = array('create_key', 'delete_key', 'create_webhook', 'update_webhook', 'delete_webhook', 'test_webhook', 'resend');
	//A new key is shown once, on the next page, then forgotten
	const NEW_KEY = 'pouch_new_api_key';

	//GET /admin/api
	function index(){
		$this->page(array('name' => '', 'access' => 'read'), array());
	}

	//POST /admin/api/keys/create
	function create_key(){
		list($clean, $errors) = PouchApiKeys::validate($_POST);
		if(count($errors) > 0){
			$this->page($clean, $errors);
			return;
		}
		list($id, $token) = PouchApiKeys::create($this->db, $clean, $this->admin);
		$_SESSION[self::NEW_KEY] = array('id' => $id, 'token' => $token);
		$this->redirect('/admin/api');
	}

	//POST /admin/api/keys/delete/{id}
	function delete_key(){
		$key = $this->findOr404('api_keys');
		PouchApiKeys::delete($this->db, $key['id']);
		flash('notice', 'The key “'.$key['name'].'” was deleted. Anything using it can no longer reach the API.');
		$this->redirect('/admin/api');
	}

	//GET /admin/api/webhooks/new
	function new_webhook(){
		$this->webhookForm(array('url' => '', 'events' => array('order.paid')), array());
	}

	//POST /admin/api/webhooks/create
	function create_webhook(){
		list($clean, $errors) = PouchWebhooks::validate($_POST, $this->allowLocal());
		if(count($errors) === 0 && count(PouchWebhooks::all($this->db)) >= PouchWebhooks::MAX_ENDPOINTS){
			$errors['url'] = 'A store can have up to '.PouchWebhooks::MAX_ENDPOINTS.' endpoints. Remove one first.';
		}
		if(count($errors) > 0){
			$this->webhookForm($clean, $errors);
			return;
		}
		$id = PouchWebhooks::create($this->db, $clean, $this->admin);
		flash('notice', 'The endpoint was added. Use its signing secret below to check that events come from your store.');
		$this->redirect('/admin/api/webhooks/'.$id);
	}

	//GET /admin/api/webhooks/{id}
	function webhook(){
		$webhook = $this->findWebhook();
		$this->webhookPage($webhook, array('url' => $webhook['url'], 'events' => PouchWebhooks::events($webhook)), array());
	}

	//POST /admin/api/webhooks/update/{id}
	function update_webhook(){
		$webhook = $this->findWebhook();
		list($clean, $errors) = PouchWebhooks::validate($_POST, $this->allowLocal());
		if(count($errors) > 0){
			$this->webhookPage($webhook, $clean, $errors);
			return;
		}
		PouchWebhooks::update($this->db, $webhook['id'], $clean);
		flash('notice', 'The endpoint was saved.');
		$this->redirect('/admin/api/webhooks/'.$webhook['id']);
	}

	//POST /admin/api/webhooks/delete/{id}
	function delete_webhook(){
		$webhook = $this->findWebhook();
		PouchWebhooks::delete($this->db, $webhook['id']);
		flash('notice', 'The endpoint was removed. No more events will be sent to it.');
		$this->redirect('/admin/api');
	}

	//POST /admin/api/webhooks/test/{id}
	function test_webhook(){
		$webhook = $this->findWebhook();
		PouchWebhooks::queueTest($this->db, $webhook);
		flash('notice', 'A test event was sent. Reload this page in a moment to see how your endpoint answered.');
		$this->redirect('/admin/api/webhooks/'.$webhook['id']);
	}

	//POST /admin/api/deliveries/resend/{id}
	function resend(){
		$delivery = $this->findOr404('webhook_deliveries');
		if(PouchWebhooks::redeliver($this->db, $delivery)){
			flash('notice', 'The event will be sent again now.');
		}else{
			flash('error', 'Only failed events can be sent again.');
		}
		$this->redirect('/admin/api/webhooks/'.$delivery['webhook_id']);
	}

	private function page(array $key_fields, array $errors){
		$new_key = $_SESSION[self::NEW_KEY] ?? null;
		unset($_SESSION[self::NEW_KEY]);
		$this->values['keys'] = PouchApiKeys::all($this->db);
		$this->values['new_key'] = is_array($new_key) ? $new_key : null;
		$this->values['key_fields'] = $key_fields;
		$this->values['errors'] = $errors;
		$this->values['webhooks'] = PouchWebhooks::all($this->db);
		$this->values['counts'] = PouchWebhooks::recentCounts($this->db);
		$this->values['api_url'] = rtrim(appUrl('/api/'.PouchApi::VERSION), '/');
		$this->title('API');
	}

	private function webhookForm(array $fields, array $errors){
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		$this->title('Add an endpoint');
	}

	private function webhookPage(array $webhook, array $fields, array $errors){
		$this->values['webhook'] = $webhook;
		$this->values['deliveries'] = PouchWebhooks::deliveries($this->db, $webhook['id']);
		$this->values['fields'] = $fields;
		$this->values['errors'] = $errors;
		$this->title('Webhook endpoint');
	}

	private function findWebhook(){
		$webhook = PouchWebhooks::find($this->db, $this->id);
		if($webhook === null){
			$this->notFound();
		}
		return $webhook;
	}

	private function allowLocal(){
		return !empty($this->config['pouch_webhooks_allow_local']);
	}
}
?>
