<?php
//Digital products' files and the buyers' downloads. Files are saved outside
//public/ under random names, so they're only reachable through a download link:
///downloads/{order access token}-{file id}, which works once the order is paid,
//for the store's number of downloads and days, until it's cancelled or refunded.
final class PouchDownloads{
	const MAX_PER_PRODUCT = 10;

	//Where files are kept, from $config['downloads']['dir']
	public static function dir(array $config){
		return rtrim($config['downloads']['dir'] ?? ROOT.'/storage/downloads', '/');
	}

	//The largest file that can be uploaded: Pouch's limit, or PHP's if lower
	public static function maxBytes(array $config){
		$limits = array((int)($config['downloads']['max_bytes'] ?? 200 * 1048576));
		foreach(array('upload_max_filesize', 'post_max_size') as $setting){
			$bytes = self::iniBytes(ini_get($setting));
			if($bytes > 0){
				$limits[] = $bytes;
			}
		}
		return min($limits);
	}

	private static function iniBytes($value){
		$value = trim((string)$value);
		if($value === '' || !preg_match('/^(\d+)\s*([KMG]?)$/i', $value, $m)){
			return 0;
		}
		return (int)$m[1] * array('' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824)[strtoupper($m[2])];
	}

	//"12.4 MB"
	public static function size($bytes){
		$bytes = (int)$bytes;
		if($bytes < 1024){
			return $bytes.' bytes';
		}
		foreach(array('KB' => 1024, 'MB' => 1048576, 'GB' => 1073741824) as $unit => $size){
			if($bytes < $size * 1024 || $unit === 'GB'){
				return rtrim(rtrim(number_format($bytes / $size, 1), '0'), '.').' '.$unit;
			}
		}
	}

	public static function filesFor($db, $product_id){
		$db->where('product_id', (int)$product_id);
		$db->orderBy('id', 'asc');
		return $db->get('product_files');
	}

	public static function count($db, $product_id){
		$db->where('product_id', (int)$product_id);
		return (int)$db->getValue('product_files', 'COUNT(*)');
	}

	//A file's name made safe to save and to send: no folders or control characters
	public static function cleanName($name){
		$name = basename(str_replace('\\', '/', (string)$name));
		$name = trim(preg_replace('/[\x00-\x1F\x7F"]+/u', '', $name));
		return $name === '' || $name === '.' || $name === '..' ? 'download' : mb_substr($name, 0, 255);
	}

	//Saves uploaded files ($_FILES['downloads'], several) for a product, up to
	//$room of them. Nothing is saved if any is refused. Returns array($saved
	//rows to attach, $error or null).
	public static function saveUploads(array $config, $uploaded, $room){
		$files = array();
		if(is_array($uploaded) && is_array($uploaded['name'] ?? null)){
			foreach($uploaded['name'] as $i => $name){
				if(($uploaded['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE){
					continue;
				}
				$files[] = array('name' => $name, 'tmp_name' => $uploaded['tmp_name'][$i], 'error' => $uploaded['error'][$i], 'size' => $uploaded['size'][$i]);
			}
		}
		if(count($files) === 0){
			return array(array(), null);
		}
		if(count($files) > $room){
			return array(array(), $room > 0 ? 'Add up to '.$room.' more '.($room === 1 ? 'file' : 'files').': a product can have '.self::MAX_PER_PRODUCT.'.' : 'This product has the most files it can have ('.self::MAX_PER_PRODUCT.').');
		}
		$max = self::maxBytes($config);
		foreach($files as $file){
			$name = self::cleanName($file['name']);
			if($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || (int)$file['size'] > $max){
				return array(array(), $name.' is too large. Files can be up to '.self::size($max).'.');
			}
			if($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])){
				return array(array(), $name.' didn\'t upload. Please try again.');
			}
			if((int)$file['size'] === 0){
				return array(array(), $name.' is empty.');
			}
		}
		$dir = self::dir($config);
		if(!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)){
			return array(array(), 'Pouch couldn\'t create the folder for downloads ('.$dir.'). Check that it can write there.');
		}
		$saved = array();
		foreach($files as $file){
			$stored = bin2hex(random_bytes(32));
			if(!move_uploaded_file($file['tmp_name'], $dir.'/'.$stored)){
				self::discard($config, $saved);
				return array(array(), self::cleanName($file['name']).' couldn\'t be saved. Please try again.');
			}
			$saved[] = array('name' => self::cleanName($file['name']), 'stored_name' => $stored, 'size_bytes' => (int)$file['size']);
		}
		return array($saved, null);
	}

	//Records saved files for a product
	public static function attach($db, $product_id, array $saved){
		foreach($saved as $file){
			$db->insert('product_files', $file + array('product_id' => (int)$product_id, 'created_at' => date('Y-m-d H:i:s')));
		}
	}

	//Deletes files that were saved for a form that then had errors
	public static function discard(array $config, array $saved){
		foreach($saved as $file){
			@unlink(self::dir($config).'/'.$file['stored_name']);
		}
	}

	public static function remove($db, array $config, array $file){
		$db->where('id', (int)$file['id']);
		$db->delete('product_files');
		@unlink(self::dir($config).'/'.$file['stored_name']);
	}

	public static function deleteFilesFor($db, array $config, array $product_ids){
		foreach($product_ids as $product_id){
			foreach(self::filesFor($db, $product_id) as $file){
				self::remove($db, $config, $file);
			}
		}
	}

	public static function path(array $config, array $file){
		return self::dir($config).'/'.$file['stored_name'];
	}

	//When downloads stop working, as Y-m-d H:i:s, or null for never
	public static function expiresAt(array $order, array $settings){
		$days = (int)($settings['download_days'] ?? 30);
		return $days > 0 && $order['paid_at'] !== null ? date('Y-m-d H:i:s', strtotime($order['paid_at'].' +'.$days.' days')) : null;
	}

	//Why an order doesn't give access to what was bought, or null when it does.
	//The store's limit on days is separate, and not for software.
	public static function accessProblem(array $order){
		if($order['status'] === 'cancelled'){
			return 'This order was cancelled, so its downloads aren\'t available.';
		}
		if($order['paid_at'] === null || $order['status'] === 'pending'){
			return 'Your downloads will be here once your payment is confirmed.';
		}
		if((int)$order['refunded_cents'] > 0 && (int)$order['refunded_cents'] >= (int)$order['total_cents']){
			return 'This order was refunded, so its downloads aren\'t available.';
		}
		if(($order['dispute_status'] ?? null) === 'open'){
			return 'This order\'s payment is being disputed with your bank, so its downloads are paused until that\'s settled.';
		}
		if(($order['dispute_status'] ?? null) === 'lost'){
			return 'This order\'s payment was returned by your bank, so its downloads aren\'t available.';
		}
		return null;
	}

	//Why the order's downloads don't work now, or null when they do
	public static function orderProblem(array $order, array $settings, $now = null){
		$problem = self::accessProblem($order);
		if($problem !== null){
			return $problem;
		}
		$expires = self::expiresAt($order, $settings);
		if($expires !== null && ($now ?? date('Y-m-d H:i:s')) > $expires){
			return 'Your download links expired on '.formatDate($expires, false).'. Contact us if you need the files again.';
		}
		return null;
	}

	//The order's files: each product_files row with the item's name,
	//download_count, remaining (null for no limit) and url
	public static function forOrder($db, array $order, array $settings){
		//Once each, though several variants of a product may be on the order
		$files = $db->rawQuery('SELECT f.*, COALESCE(MAX(d.download_count), 0) AS download_count
			FROM order_items i JOIN product_files f ON f.product_id = i.product_id
			LEFT JOIN order_downloads d ON d.order_id = i.order_id AND d.product_file_id = f.id
			WHERE i.order_id = ? AND i.is_digital = 1 GROUP BY f.id ORDER BY MIN(i.id), f.id', array((int)$order['id']));
		$limit = (int)($settings['download_limit'] ?? 5);
		foreach($files as &$file){
			$file['remaining'] = $limit > 0 ? max(0, $limit - (int)$file['download_count']) : null;
			$file['url'] = appUrl('/downloads/'.$order['access_token'].'-'.(int)$file['id']);
		}
		return $files;
	}

	//Software has its releases instead, which PouchReleases lists
	public static function expectsFiles($db, $order_id){
		$db->where('is_software', 0);
		return self::hasDigitalItems($db, $order_id);
	}

	public static function hasDigitalItems($db, $order_id){
		$db->where('order_id', (int)$order_id);
		$db->where('is_digital', 1);
		return $db->has('order_items');
	}

	//The file for a download link, after every check: array($order, $file, null)
	//or array(null, null, $message)
	public static function find($db, $link, array $settings, $now = null){
		if(!is_string($link) || preg_match('/^([a-f0-9]{64})-([1-9]\d{0,9})$/', $link, $m) !== 1){
			return array(null, null, 'That download link isn\'t right.');
		}
		$db->where('access_token', $m[1]);
		$order = $db->getOne('orders');
		if(!$order){
			return array(null, null, 'That download link isn\'t right.');
		}
		$problem = self::orderProblem($order, $settings, $now);
		if($problem !== null){
			return array($order, null, $problem);
		}
		foreach(self::forOrder($db, $order, $settings) as $file){
			if((int)$file['id'] === (int)$m[2]){
				if($file['remaining'] === 0){
					return array($order, null, 'You\'ve downloaded '.$file['name'].' the most times allowed. Contact us if you need it again.');
				}
				return array($order, $file, null);
			}
		}
		return array($order, null, 'That file isn\'t part of this order.');
	}

	//Counts a download
	public static function record($db, array $order, array $file){
		$db->rawQuery('INSERT INTO order_downloads (order_id, product_file_id, download_count, last_downloaded_at) VALUES (?, ?, 1, ?)
			ON DUPLICATE KEY UPDATE download_count = download_count + 1, last_downloaded_at = VALUES(last_downloaded_at)',
			array((int)$order['id'], (int)$file['id'], date('Y-m-d H:i:s')));
	}
}
?>
