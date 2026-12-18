<?php
//A plugin for Pouch's tests (tests/Integration/PluginPurchasesTest.php): a
//license key for each software purchase, shown to the buyer, and an update
//check that answers with a signed download link
final class PouchTestLicensesPlugin extends PouchPlugin{
	public static $fail = false;

	//The key for an order item: made once, saved by its hash
	private function key(PouchPluginContext $context, int $item_id): string{
		$records = $context->records('keys');
		$found = $records->forItem($item_id);
		if(count($found) > 0){
			return $found[0]['data']['key'];
		}
		$key = 'KEY-'.bin2hex(random_bytes(8));
		$records->add('item:'.$item_id, array('key' => $key), $item_id);
		return $records->forItem($item_id)[0]['data']['key'];
	}

	public function purchaseDetails(array $purchase, PouchPluginContext $context){
		if(self::$fail){
			throw new RuntimeException('Broken.');
		}
		if($purchase['product_slug'] !== 'pagerelic'){
			return array();
		}
		return array(
			array('label' => 'License key', 'value' => $this->key($context, $purchase['item_id']), 'hint' => 'Paste it into <PageRelic>\'s settings.'),
			array('label' => 'No value', 'value' => ''),
			'not a row',
		);
	}

	public function handleRequest(PouchPluginRequest $request, PouchPluginContext $context){
		if($context->tooMany('ip:'.$request->ip, 3, 60)){
			return PouchPluginResponse::json(array('error' => 'busy'), 429);
		}
		if($request->path !== 'check'){
			return PouchPluginResponse::text(404, 'Not found');
		}
		foreach($context->records('keys')->latest(500) as $record){
			if(hash_equals($record['data']['key'], (string)$request->query('key'))){
				$found = PouchReleases::forItem($context->db, $record['order_item_id']);
				list(, $entry) = $found;
				$latest = $entry['releases'][0] ?? null;
				return PouchPluginResponse::json(array(
					'access' => $entry['access'],
					'version' => $latest['version'] ?? null,
					'package' => $latest === null ? null : PouchReleases::signedUrl($context->config, $entry['item_id'], $latest['id'], 600),
				));
			}
		}
		return PouchPluginResponse::json(array('access' => 'invalid'));
	}
}
