<?php
//Software products' releases: a file for each version, with notes. A buyer gets
//every release published before their purchase's updates end (or all of them,
//when updates don't end), for as long as the order isn't refunded or cancelled.
//Access is worked out each time from the order, so nothing has to be kept in step.
//Files are kept with the other downloads, outside public/ (PouchDownloads::dir()).
final class PouchReleases{
	const MAX_MONTHS = 120;
	//The longest a signed download link lasts
	const MAX_SIGNED_SECONDS = 86400;
	const STATUSES = array('draft' => 'Draft', 'published' => 'Published', 'withdrawn' => 'Withdrawn');

	//A product's releases, newest first, drafts on top
	public static function forProduct($db, $product_id){
		return $db->rawQuery('SELECT r.*, (SELECT COUNT(*) FROM release_downloads d WHERE d.release_id = r.id) AS download_count
			FROM product_releases r WHERE r.product_id = ? ORDER BY r.status = \'draft\' DESC, r.published_at DESC, r.id DESC', array((int)$product_id));
	}

	//Adds a draft. $uploaded is one file from $_FILES. Returns array($id, $errors).
	public static function create($db, array $config, array $product, array $input, $uploaded, $admin = null){
		list($clean, $errors) = self::validate($input);
		$version = PouchText::input(is_string($input['version'] ?? null) ? $input['version'] : '');
		if(preg_match('/^[0-9A-Za-z][0-9A-Za-z._+\-]{0,49}$/', $version) !== 1){
			$errors['version'] = 'Enter a version, such as 1.2.0: letters, numbers, dots and dashes.';
		}else{
			$db->where('product_id', (int)$product['id']);
			$db->where('version', $version);
			if($db->has('product_releases')){
				$errors['version'] = 'There\'s already a version '.$version.'. Use a new number, so buyers can tell them apart.';
			}
		}
		if(!is_array($uploaded) || !is_string($uploaded['name'] ?? null) || ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE){
			$errors['file'] = 'Choose the file buyers will download.';
		}
		if(count($errors) > 0){
			return array(null, $errors);
		}
		list($saved, $error) = PouchDownloads::saveUploads($config, array_map(function($value){ return array($value); }, $uploaded), 1);
		if($error !== null){
			return array(null, array('file' => $error));
		}
		return self::add($db, $config, $product, $version, $clean['notes'], $saved[0], $admin);
	}

	//Checks and records a file that's already in the downloads folder, as
	//array(name, stored_name, size_bytes). Returns array($id, $errors).
	public static function add($db, array $config, array $product, $version, $notes, array $file, $admin = null){
		$path = PouchDownloads::path($config, $file);
		$problem = self::zipProblem($path, $file['name'], $version);
		if($problem !== null){
			PouchDownloads::discard($config, array($file));
			return array(null, array('file' => $problem));
		}
		try{
			$id = $db->insert('product_releases', array(
				'product_id' => (int)$product['id'],
				'version' => $version,
				'notes' => $notes,
				'name' => $file['name'],
				'stored_name' => $file['stored_name'],
				'size_bytes' => (int)$file['size_bytes'],
				'sha256' => hash_file('sha256', $path),
				'admin_user_id' => $admin['id'] ?? null,
				'created_at' => date('Y-m-d H:i:s'),
			));
		}catch(Throwable $e){
			PouchDownloads::discard($config, array($file));
			throw $e;
		}
		return array($id, array());
	}

	//The parts that can be changed later. Returns array($clean, $errors).
	public static function validate(array $input){
		$notes = PouchText::input(is_string($input['notes'] ?? null) ? $input['notes'] : '');
		return array(array('notes' => $notes === '' ? null : $notes), PouchText::length($notes) > 10000 ? array('notes' => 'Keep the notes under 10,000 characters.') : array());
	}

	//What's wrong with a ZIP, or null: one that can't be opened, has paths that
	//would unpack outside their folder, or is a WordPress plugin or theme whose
	//own version isn't the one entered (WordPress would offer the wrong update)
	public static function zipProblem($path, $name, $version){
		if(strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip' || !class_exists('ZipArchive')){
			return null;
		}
		$zip = new ZipArchive();
		if($zip->open($path, ZipArchive::RDONLY) !== true){
			return $name.' can\'t be opened as a ZIP file. Make it again and upload the new one.';
		}
		try{
			for($i = 0; $i < $zip->numFiles; $i++){
				$entry = (string)$zip->getNameIndex($i);
				if($entry === '' || $entry[0] === '/' || strpos($entry, '\\') !== false || preg_match('/^[A-Za-z]:/', $entry) === 1 || in_array('..', explode('/', $entry), true)){
					return $name.' has a file with an unsafe path ('.$entry.').';
				}
				if(preg_match('#^[^/]+/([^/]+\.php|style\.css)$#i', $entry, $m) !== 1){
					continue;
				}
				$head = (string)$zip->getFromIndex($i, 8192);
				$kind = strtolower($m[1]) === 'style.css' ? 'Theme' : 'Plugin';
				if(preg_match('/^[ \t\/*#@]*'.$kind.' Name:\s*\S/mi', $head) !== 1){
					continue;
				}
				$found = preg_match('/^[ \t\/*#@]*Version:[ \t]*(\S+)/mi', $head, $v) === 1 ? $v[1] : null;
				if($found !== $version){
					return $entry.' says '.($found === null ? 'no version' : 'version '.$found).', but you entered '.$version.'.';
				}
			}
			return $zip->numFiles === 0 ? $name.' is empty.' : null;
		}finally{
			$zip->close();
		}
	}

	//Makes a draft available to buyers. The date decides who gets it, so it's set
	//once, here. False when it isn't a draft any more.
	public static function publish($db, array $release, $now = null){
		return self::move($db, $release, 'draft', array('status' => 'published', 'published_at' => $now ?? date('Y-m-d H:i:s')));
	}

	//Stops downloads of a published release, such as one with a serious fault
	public static function withdraw($db, array $release){
		return self::move($db, $release, 'published', array('status' => 'withdrawn', 'withdrawn_at' => date('Y-m-d H:i:s')));
	}

	private static function move($db, array $release, $from, array $changes){
		$db->where('id', (int)$release['id']);
		$db->where('status', $from);
		$db->update('product_releases', $changes);
		return $db->count === 1;
	}

	//Deletes a draft and its file. Others stay: buyers may have them.
	public static function deleteDraft($db, array $config, array $release){
		$db->where('id', (int)$release['id']);
		$db->where('status', 'draft');
		$db->delete('product_releases');
		if($db->count !== 1){
			return false;
		}
		PouchDownloads::discard($config, array($release));
		return true;
	}

	//Before a product that was never sold is deleted
	public static function deleteFilesFor($db, array $config, $product_id){
		$db->where('product_id', (int)$product_id);
		$releases = $db->get('product_releases');
		$db->where('product_id', (int)$product_id);
		$db->delete('product_releases');
		PouchDownloads::discard($config, $releases);
	}

	//"Updates for 12 months"
	public static function updatesLabel($months){
		if($months === null){
			return 'All future updates included';
		}
		$months = (int)$months;
		$years = $months % 12 === 0 ? $months / 12 : 0;
		return 'Updates included for '.($years > 0 ? $years.' '.($years === 1 ? 'year' : 'years') : $months.' '.($months === 1 ? 'month' : 'months'));
	}

	//When a purchase's updates end, as Y-m-d H:i:s, or null when they don't. A
	//purchase on the 31st ends on a shorter month's last day.
	public static function updatesUntil(array $order, array $item){
		if($item['update_months'] === null || $order['paid_at'] === null){
			return null;
		}
		$paid = new DateTimeImmutable($order['paid_at']);
		$month = $paid->modify('first day of +'.(int)$item['update_months'].' month');
		return $month->setDate((int)$month->format('Y'), (int)$month->format('n'), min((int)$paid->format('j'), (int)$month->format('t')))->format('Y-m-d H:i:s');
	}

	//Why an item's releases can't be downloaded, for programs: null when they can,
	//or unpaid, cancelled, refunded, disputed (the payment is being disputed, or
	//the dispute was lost) or revoked (the store turned its downloads off)
	public static function accessCode(array $order, array $item, $left){
		if($order['status'] === 'cancelled'){
			return 'cancelled';
		}
		if($order['paid_at'] === null || $order['status'] === 'pending'){
			return 'unpaid';
		}
		if(PouchDownloads::accessProblem($order) !== null){
			return in_array($order['dispute_status'] ?? null, array('open', 'lost'), true) && !((int)$order['refunded_cents'] > 0 && (int)$order['refunded_cents'] >= (int)$order['total_cents']) ? 'disputed' : 'refunded';
		}
		if($item['access_revoked_at'] !== null){
			return 'revoked';
		}
		return (int)$left <= 0 ? 'refunded' : null;
	}

	//Why an item's releases can't be downloaded, or null when they can. $left is
	//how many of it haven't been returned (PouchRefunds::returnable()).
	public static function itemProblem(array $order, array $item, $left){
		$problem = PouchDownloads::accessProblem($order);
		if($problem !== null){
			return $problem;
		}
		if($item['access_revoked_at'] !== null){
			return 'Downloads for this purchase were turned off. Contact us if you think that\'s a mistake.';
		}
		return (int)$left <= 0 ? 'This was refunded, so its downloads aren\'t available.' : null;
	}

	//An order's software: for each item its name, variant_name, problem (or null),
	//updates_until (or null) and releases it can have, newest first, each with a url.
	//With the store's settings and config, each also has details: what plugins
	//show its buyer (PouchPlugins::purchaseDetails).
	public static function forOrder($db, array $order, ?array $settings = null, ?array $config = null){
		$db->where('order_id', (int)$order['id']);
		$db->where('is_software', 1);
		$db->orderBy('id', 'asc');
		$items = $db->get('order_items');
		if(count($items) === 0){
			return array();
		}
		$left = PouchRefunds::returnable($db, $order['id']);
		$software = array();
		foreach($items as $item){
			$entry = array(
				'item_id' => (int)$item['id'],
				'product_id' => $item['product_id'] === null ? null : (int)$item['product_id'],
				'name' => $item['name'],
				'variant_name' => $item['variant_name'],
				'revoked' => $item['access_revoked_at'] !== null,
				'problem' => self::itemProblem($order, $item, $left[(int)$item['id']] ?? 0),
				//The same, for programs (accessCode())
				'access' => self::accessCode($order, $item, $left[(int)$item['id']] ?? 0),
				'updates_until' => self::updatesUntil($order, $item),
				'releases' => array(),
			);
			if($entry['problem'] === null && $entry['product_id'] !== null){
				$db->where('product_id', $entry['product_id']);
				$db->where('status', 'published');
				if($entry['updates_until'] !== null){
					$db->where('published_at', $entry['updates_until'], '<');
				}
				$db->orderBy('published_at', 'desc');
				$db->orderBy('id', 'desc');
				foreach($db->get('product_releases') as $release){
					$entry['releases'][] = $release + array('url' => appUrl('/downloads/release/'.$order['access_token'].'-'.$entry['item_id'].'-'.(int)$release['id']));
				}
			}
			if($settings !== null && $config !== null){
				$entry['details'] = PouchPlugins::purchaseDetails($db, array('order_id' => (int)$order['id'], 'order_number' => $order['number'],
					'item_id' => $entry['item_id'], 'product_id' => $entry['product_id'], 'product_slug' => self::slugOf($db, $entry['product_id']),
					'name' => $entry['name'], 'variant_name' => $entry['variant_name'], 'problem' => $entry['problem'], 'access' => $entry['access'], 'updates_until' => $entry['updates_until']), $settings, $config);
			}
			$software[] = $entry;
		}
		return $software;
	}

	private static function slugOf($db, $product_id){
		if($product_id === null){
			return null;
		}
		$db->where('id', (int)$product_id);
		$slug = $db->getValue('products', 'slug');
		return $slug === null ? null : (string)$slug;
	}

	//One software purchase, with every check: array($order, $entry), where
	//$entry is as in forOrder(), or null when there's no such software item. For
	//plugins: what an order item may download right now, newest first, taking
	//in its update window, withdrawn releases, refunds, disputes, cancelled
	//orders and downloads turned off. An unpaid order's entry has a problem.
	public static function forItem($db, $order_item_id){
		$db->where('id', (int)$order_item_id);
		$db->where('is_software', 1);
		$order_id = $db->getValue('order_items', 'order_id');
		if($order_id === null){
			return null;
		}
		$db->where('id', (int)$order_id);
		$order = $db->getOne('orders');
		if(!$order){
			return null;
		}
		foreach(self::forOrder($db, $order) as $entry){
			if($entry['item_id'] === (int)$order_item_id){
				return array($order, $entry);
			}
		}
		return null;
	}

	//A product's newest published release, or null: what's out, whoever is asking
	public static function latest($db, $product_id){
		$db->where('product_id', (int)$product_id);
		$db->where('status', 'published');
		$db->orderBy('published_at', 'desc');
		$db->orderBy('id', 'desc');
		return $db->getOne('product_releases') ?: null;
	}

	//A download link for one release of one purchase that works without signing
	//in, for $seconds (at most a day), such as for software that updates itself.
	//Every check is made again when it's used. Signed with a key made from the
	//server's JOB_KEY, so changing that key ends every link. Null when the
	//server has no JOB_KEY of at least 16 characters.
	public static function signedUrl(array $config, $order_item_id, $release_id, $seconds = 3600, $now = null){
		$key = self::signingKey($config);
		if($key === null){
			return null;
		}
		$expires = ($now ?? time()) + max(1, min(self::MAX_SIGNED_SECONDS, (int)$seconds));
		$base = (int)$order_item_id.'-'.(int)$release_id.'-'.$expires;
		return appUrl('/downloads/signed/'.$base.'-'.hash_hmac('sha256', $base, $key));
	}

	//The order item and release ids in a signed link, or a reason it can't be
	//used: array($item_id, $release_id, null) or array(null, null, $message)
	public static function readSigned(array $config, $link, $now = null){
		$key = self::signingKey($config);
		if($key === null || !is_string($link) || preg_match('/^([1-9]\d{0,9})-([1-9]\d{0,9})-([1-9]\d{0,10})-([a-f0-9]{64})$/', $link, $m) !== 1
			|| !hash_equals(hash_hmac('sha256', $m[1].'-'.$m[2].'-'.$m[3], $key), $m[4])){
			return array(null, null, 'That download link isn\'t right.');
		}
		if((int)$m[3] < ($now ?? time())){
			return array(null, null, 'That download link has expired.');
		}
		return array((int)$m[1], (int)$m[2], null);
	}

	private static function signingKey(array $config){
		$job_key = (string)($config['job_key'] ?? '');
		return strlen($job_key) < 16 ? null : hash_hmac('sha256', 'pouch signed downloads', $job_key);
	}

	//Everything a customer has bought, once per product and by name, in the same
	//form as forOrder() with the product's slug. Several purchases of one product
	//add up: a release is there if any of them includes it.
	public static function library($db, array $customer, ?array $settings = null, ?array $config = null){
		$library = array();
		foreach(PouchCustomers::orders($db, $customer) as $order){
			if($order['paid_at'] === null){
				continue;
			}
			foreach(self::forOrder($db, $order, $settings, $config) as $entry){
				$id = $entry['product_id'];
				if($id === null){
					continue;
				}
				if(!isset($library[$id])){
					$library[$id] = $entry;
					continue;
				}
				//Each purchase's details (such as its own license key) are kept
				if(isset($entry['details'])){
					$library[$id]['details'] = array_merge($library[$id]['details'] ?? array(), $entry['details']);
				}
				if($entry['problem'] !== null){
					continue;
				}
				if($library[$id]['problem'] !== null){
					$library[$id] = array('details' => $library[$id]['details'] ?? null) + $entry;
					if($library[$id]['details'] === null){
						unset($library[$id]['details']);
					}
					continue;
				}
				$until = $library[$id]['updates_until'];
				$library[$id]['updates_until'] = $until === null || $entry['updates_until'] === null ? null : max($until, $entry['updates_until']);
				$have = array_column($library[$id]['releases'], null, 'id') + array_column($entry['releases'], null, 'id');
				usort($have, function($a, $b){
					return array($b['published_at'], (int)$b['id']) <=> array($a['published_at'], (int)$a['id']);
				});
				$library[$id]['releases'] = $have;
			}
		}
		if(count($library) === 0){
			return array();
		}
		$db->where('id', array_keys($library), 'IN');
		foreach($db->get('products', null, array('id', 'name', 'slug', 'image_path', 'status')) as $product){
			//The order's name for it may be an old one
			$library[(int)$product['id']] = array('name' => $product['name'], 'slug' => $product['slug'], 'image_path' => $product['image_path'], 'for_sale' => $product['status'] === 'active') + $library[(int)$product['id']];
		}
		uasort($library, function($a, $b){ return strcasecmp($a['name'], $b['name']); });
		return $library;
	}

	//The release for a download link, after every check: array($order, $item_id,
	//$release, null) or array($order or null, null, null, $message)
	public static function find($db, $link){
		if(!is_string($link) || preg_match('/^([a-f0-9]{64})-([1-9]\d{0,9})-([1-9]\d{0,9})$/', $link, $m) !== 1){
			return array(null, null, null, 'That download link isn\'t right.');
		}
		$db->where('access_token', $m[1]);
		$order = $db->getOne('orders');
		if(!$order){
			return array(null, null, null, 'That download link isn\'t right.');
		}
		foreach(self::forOrder($db, $order) as $entry){
			if($entry['item_id'] !== (int)$m[2]){
				continue;
			}
			if($entry['problem'] !== null){
				return array($order, null, null, $entry['problem']);
			}
			foreach($entry['releases'] as $release){
				if((int)$release['id'] === (int)$m[3]){
					return array($order, $entry['item_id'], $release, null);
				}
			}
		}
		return array($order, null, null, 'That version isn\'t part of this purchase, or is no longer available.');
	}

	public static function record($db, $item_id, array $release){
		$db->insert('release_downloads', array('order_item_id' => (int)$item_id, 'release_id' => (int)$release['id'], 'created_at' => date('Y-m-d H:i:s')));
	}

	//Downloads per order item: item id => array(count, last time)
	public static function downloadsFor($db, $order_id){
		$counts = array();
		foreach($db->rawQuery('SELECT d.order_item_id, COUNT(*) AS n, MAX(d.created_at) AS last FROM release_downloads d
			JOIN order_items i ON i.id = d.order_item_id WHERE i.order_id = ? GROUP BY d.order_item_id', array((int)$order_id)) as $row){
			$counts[(int)$row['order_item_id']] = array((int)$row['n'], $row['last']);
		}
		return $counts;
	}

	//Turns a purchase's downloads off or back on, with a note on the order's timeline
	public static function setRevoked($db, array $item, $revoked, $admin = null){
		$db->startTransaction();
		try{
			$db->where('id', (int)$item['id']);
			$db->where('is_software', 1);
			$db->where('access_revoked_at', null, $revoked ? 'IS' : 'IS NOT');
			$db->update('order_items', array('access_revoked_at' => $revoked ? date('Y-m-d H:i:s') : null));
			$changed = $db->count === 1;
			if($changed){
				PouchOrders::addEvent($db, $item['order_id'], 'access', 'Downloads of '.$item['name'].' were turned '.($revoked ? 'off.' : 'back on.'), $admin);
			}
			$db->commit();
			return $changed;
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
	}
}
?>
