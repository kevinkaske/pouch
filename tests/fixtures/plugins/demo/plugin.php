<?php
//A plugin for Pouch's tests (tests/Integration/PluginsTest.php)
final class PouchTestDemoPlugin extends PouchPlugin{
	public static $heard = array();
	public static $fail = false;
	//Called while handling an event, with its context: lets tests act mid-run
	public static $during = null;
	public static $event_ids = array();

	public function settingsFields(){
		return array(
			'api_key' => array('label' => 'API key', 'type' => 'secret', 'required' => true, 'min' => 8),
			'region' => array('label' => 'Region', 'type' => 'select', 'options' => array('us' => 'United States', 'eu' => 'Europe'), 'default' => 'us'),
			'note' => array('label' => 'Note', 'max' => 5),
			'loud' => array('label' => 'Loud', 'type' => 'checkbox'),
			'Bad name' => array('label' => 'Ignored'),
			'no_label' => array('type' => 'text'),
		);
	}

	public function validateSettings(array $settings){
		return $settings['api_key'] === 'revoked-key' ? array('api_key' => 'That key was revoked.', 'unknown' => 'Ignored') : array();
	}

	public function events(){
		return array('order.paid' => 'orderPaid', 'order.created' => 'noSuchMethod', 'made.up' => 'orderPaid');
	}

	public function orderPaid(array $order, PouchPluginContext $context){
		self::$event_ids[] = $context->event_id;
		if(self::$during !== null){
			(self::$during)($context);
		}
		if(self::$fail){
			throw new RuntimeException('The service is down.');
		}
		self::$heard[] = $order['number'];
		$context->saveState(array('last_paid' => $order['number']));
	}

	public function handleRequest(PouchPluginRequest $request, PouchPluginContext $context){
		return PouchPluginResponse::json(array('hello' => $request->query('name'), 'region' => $this->setting('region')));
	}
}
