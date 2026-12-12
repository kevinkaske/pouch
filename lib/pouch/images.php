<?php
//Saves uploaded product images. Files are checked by their contents (not their
//name or the browser's claimed type), given random names, and only JPEG, PNG,
//WebP and GIF are kept.
final class PouchImages{
	const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/webp' => 'webp',
		'image/gif' => 'gif',
	);

	//Returns array($relative_path_or_null, $error_or_null). No file chosen is not an error.
	//$public_prefix is $upload_dir's path under public/, for the returned path.
	public static function saveUpload($file, $upload_dir, $max_bytes, $public_prefix = 'uploads/products'){
		if(!is_array($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE){
			return array(null, null);
		}
		if($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || (int)$file['size'] > $max_bytes){
			return array(null, 'The image is too large. The limit is '.round($max_bytes / 1048576).' MB.');
		}
		if($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])){
			return array(null, 'The image could not be uploaded. Please try again.');
		}

		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
		$size = @getimagesize($file['tmp_name']);
		if(!isset(self::TYPES[$mime]) || $size === false || $size['mime'] !== $mime){
			return array(null, 'Upload a JPEG, PNG, WebP or GIF image.');
		}

		if(!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)){
			return array(null, 'The upload folder could not be created. Check its permissions.');
		}
		$name = bin2hex(random_bytes(16)).'.'.self::TYPES[$mime];
		if(!move_uploaded_file($file['tmp_name'], $upload_dir.'/'.$name)){
			return array(null, 'The image could not be saved. Check the upload folder\'s permissions.');
		}
		if($public_prefix === 'uploads/products'){
			self::makeSizes($upload_dir.'/'.$name);
		}
		return array($public_prefix.'/'.$name, null);
	}

	const MAX_PER_PRODUCT = 10;

	//Widths of the resized copies made of each product image: listings and
	//thumbnails use the small one, product pages the large one
	const SIZES = array('small' => 400, 'large' => 1000);
	//Larger images are left at their original size: resizing them would need
	//more memory than PHP usually has
	const MAX_RESIZE_PIXELS = 40000000;

	//"uploads/products/abc.jpg" at 400 wide is "uploads/products/abc-400.jpg"
	public static function sizedPath($relative_path, $width){
		return preg_replace('/\.(jpg|png|webp|gif)$/', '-'.(int)$width.'.$1', (string)$relative_path);
	}

	//Makes the resized copies of a saved image (JPEG, PNG or WebP; GIFs keep
	//their animation by staying as they are). Copies are only made smaller than
	//the original, and phone photos are turned upright. Returns how many were
	//made. Never throws: without a copy, the original is shown instead.
	public static function makeSizes($file){
		try{
			if(!function_exists('imagecreatetruecolor') || !is_file($file)){
				return 0;
			}
			$info = @getimagesize($file);
			if($info === false || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP), true) || $info[0] * $info[1] > self::MAX_RESIZE_PIXELS){
				return 0;
			}
			$source = match($info[2]){
				IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
				IMAGETYPE_PNG => @imagecreatefrompng($file),
				IMAGETYPE_WEBP => @imagecreatefromwebp($file),
			};
			if($source === false){
				return 0;
			}
			$source = self::upright($source, $file, $info[2]);
			$width = imagesx($source);
			$height = imagesy($source);
			$made = 0;
			foreach(self::SIZES as $target){
				if($width <= $target){
					continue;
				}
				$new_height = max(1, (int)round($height * $target / $width));
				$copy = imagecreatetruecolor($target, $new_height);
				imagealphablending($copy, false);
				imagesavealpha($copy, true);
				imagecopyresampled($copy, $source, 0, 0, 0, 0, $target, $new_height, $width, $height);
				$out = self::sizedPath($file, $target);
				$saved = match($info[2]){
					IMAGETYPE_JPEG => imagejpeg($copy, $out, 82),
					IMAGETYPE_PNG => imagepng($copy, $out, 6),
					IMAGETYPE_WEBP => imagewebp($copy, $out, 80),
				};
				$made += $saved ? 1 : 0;
			}
			return $made;
		}catch(Throwable $e){
			error_log('Pouch: couldn\'t resize '.basename((string)$file).': '.$e->getMessage());
			return 0;
		}
	}

	//Applies a JPEG's EXIF orientation, which resized copies would otherwise lose
	private static function upright($image, $file, $type){
		if($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')){
			return $image;
		}
		$exif = @exif_read_data($file);
		$angle = array(3 => 180, 6 => -90, 8 => 90)[(int)($exif['Orientation'] ?? 1)] ?? 0;
		return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
	}

	//$_FILES['images'] from <input type="file" name="images[]" multiple> as a list of
	//single-file arrays, leaving out empty slots
	public static function normalizeFiles($files){
		if(!is_array($files) || !isset($files['name'])){
			return array();
		}
		if(!is_array($files['name'])){
			return array($files);
		}
		$list = array();
		foreach(array_keys($files['name']) as $i){
			$file = array();
			foreach(array('name', 'type', 'tmp_name', 'error', 'size') as $key){
				$file[$key] = $files[$key][$i] ?? null;
			}
			if($file['error'] !== UPLOAD_ERR_NO_FILE){
				$list[] = $file;
			}
		}
		return $list;
	}

	//Saves several uploads. Stops at the first bad file and deletes what it had
	//saved, so a form with errors leaves nothing behind. Returns array($paths, $error).
	public static function saveUploads(array $files, $upload_dir, $max_bytes, $room){
		if(count($files) > $room){
			return array(array(), $room <= 0
				? 'This product already has '.self::MAX_PER_PRODUCT.' images, the most it can have. Remove one first.'
				: 'You can add '.$room.' more '.($room === 1 ? 'image' : 'images').' to this product (up to '.self::MAX_PER_PRODUCT.' in all).');
		}
		$paths = array();
		foreach($files as $file){
			list($path, $error) = self::saveUpload($file, $upload_dir, $max_bytes);
			if($error !== null){
				foreach($paths as $saved){
					self::delete($saved, $upload_dir);
				}
				return array(array(), (isset($file['name']) && is_string($file['name']) && count($files) > 1 ? $file['name'].': ' : '').$error);
			}
			if($path !== null){
				$paths[] = $path;
			}
		}
		return array($paths, null);
	}

	//A product's images in display order
	public static function forProduct($db, $product_id){
		$db->where('product_id', (int)$product_id);
		$db->orderBy('position', 'asc');
		$db->orderBy('id', 'asc');
		return $db->get('product_images');
	}

	public static function count($db, $product_id){
		$db->where('product_id', (int)$product_id);
		return (int)$db->getValue('product_images', 'COUNT(*)');
	}

	//Adds saved files to the end of a product's images
	public static function attach($db, $product_id, array $paths){
		$db->where('product_id', (int)$product_id);
		$position = (int)$db->getValue('product_images', 'COALESCE(MAX(position), -1)') + 1;
		foreach($paths as $path){
			$db->insert('product_images', array('product_id' => (int)$product_id, 'path' => $path, 'position' => $position++, 'created_at' => date('Y-m-d H:i:s')));
		}
		self::syncCover($db, $product_id);
	}

	//Saves alt text for a product's images: $alts is image id => text
	public static function saveAltText($db, $product_id, array $alts){
		foreach(self::forProduct($db, $product_id) as $image){
			if(!array_key_exists($image['id'], $alts)){
				continue;
			}
			$alt = PouchText::input($alts[$image['id']]);
			if(function_exists('mb_substr')){
				$alt = mb_substr($alt, 0, 255, 'UTF-8');
			}
			$db->where('id', $image['id']);
			$db->update('product_images', array('alt_text' => $alt === '' ? null : $alt));
		}
	}

	//Moves an image one place earlier (-1) or later (1)
	public static function move($db, array $image, $direction){
		$images = self::forProduct($db, $image['product_id']);
		$ids = array_map('intval', array_column($images, 'id'));
		$from = array_search((int)$image['id'], $ids, true);
		$to = $from + ($direction < 0 ? -1 : 1);
		if($from === false || $to < 0 || $to >= count($ids)){
			return;
		}
		list($ids[$from], $ids[$to]) = array($ids[$to], $ids[$from]);
		foreach($ids as $position => $id){
			$db->where('id', $id);
			$db->update('product_images', array('position' => $position));
		}
		self::syncCover($db, $image['product_id']);
	}

	public static function remove($db, array $image, $upload_dir){
		$db->where('id', $image['id']);
		$db->delete('product_images');
		self::delete($image['path'], $upload_dir);
		self::syncCover($db, $image['product_id']);
	}

	//Deletes the files of every image of these products (call before deleting the products)
	public static function deleteFilesFor($db, array $product_ids, $upload_dir){
		if(count($product_ids) === 0){
			return;
		}
		$db->where('product_id', array_map('intval', $product_ids), 'IN');
		foreach($db->get('product_images', null, array('path')) as $image){
			self::delete($image['path'], $upload_dir);
		}
	}

	//products.image_path is the first image, for listings
	public static function syncCover($db, $product_id){
		$images = self::forProduct($db, $product_id);
		$db->where('id', (int)$product_id);
		$db->update('products', array('image_path' => count($images) > 0 ? $images[0]['path'] : null));
	}

	//Deletes a stored image. Only plain file names in uploads/products are accepted.
	public static function delete($relative_path, $upload_dir){
		if(!is_string($relative_path) || preg_match('#^uploads/products/([a-f0-9]{32}\.(?:jpg|png|webp|gif))$#', $relative_path, $m) !== 1){
			return;
		}
		$file = $upload_dir.'/'.$m[1];
		foreach(array_merge(array($file), array_map(function($width) use ($file){ return self::sizedPath($file, $width); }, self::SIZES)) as $path){
			if(is_file($path)){
				unlink($path);
			}
		}
	}
}
?>
