<?php
//Product images. The files are handled by kevinkaske/pooch_images: uploads are
//checked by their contents, saved under random names in public/uploads/products/
//without their metadata, and given resized copies ($config['images']['sizes']).
//This class keeps the product_images table: order, alt text and the cover image.
final class PouchImages{
	const FOLDER = 'products';
	const MAX_PER_PRODUCT = 10;

	//Product image files, with resized copies
	public static function files(array $config){
		return new PoochImages\Images($config);
	}

	//The store's logo and banner (public/uploads/store/), kept at their own size
	public static function storeFiles(array $config){
		$config['images'] = array_merge(is_array($config['images'] ?? null) ? $config['images'] : array(), array('sizes' => array()));
		return new PoochImages\Images($config);
	}

	//Saves the images uploaded in $_FILES['images'] (an <input multiple>), when the
	//product has room for them. All or nothing. Returns array($paths, $error).
	public static function saveUploads(PoochImages\Images $files, $uploaded, $room){
		$count = count(PoochImages\Images::files($uploaded));
		if($count > $room){
			return array(array(), $room <= 0
				? 'This product already has '.self::MAX_PER_PRODUCT.' images, the most it can have. Remove one first.'
				: 'You can add '.$room.' more '.($room === 1 ? 'image' : 'images').' to this product (up to '.self::MAX_PER_PRODUCT.' in all).');
		}
		try{
			return array($files->saveAll($uploaded, self::FOLDER), null);
		}catch(PoochImages\Refused $e){
			return array(array(), $e->getMessage());
		}
	}

	//Deletes an image file and its copies. Paths pooch_images didn't make are ignored.
	public static function deleteFile(PoochImages\Images $files, $path){
		if(is_string($path) && strpos($path, 'uploads/'.self::FOLDER.'/') === 0){
			$files->delete($path);
		}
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

	//Moves an image to $position (0 is first), shifting the others
	public static function moveTo($db, array $image, $position){
		$ids = array_map('intval', array_column(self::forProduct($db, $image['product_id']), 'id'));
		$ids = array_values(array_diff($ids, array((int)$image['id'])));
		array_splice($ids, max(0, min((int)$position, count($ids))), 0, array((int)$image['id']));
		foreach($ids as $at => $id){
			$db->where('id', $id);
			$db->update('product_images', array('position' => $at));
		}
		self::syncCover($db, $image['product_id']);
	}

	//Saves an image file that isn't an upload, such as an API request's body,
	//to the end of a product's images. Returns array($image_id, $error).
	public static function addFile($db, PoochImages\Images $files, $product_id, $path, $alt = null){
		if(self::count($db, $product_id) >= self::MAX_PER_PRODUCT){
			return array(null, 'This product already has '.self::MAX_PER_PRODUCT.' images, the most it can have. Remove one first.');
		}
		try{
			$saved = $files->saveFile($path, self::FOLDER);
		}catch(PoochImages\Refused $e){
			return array(null, $e->getMessage());
		}
		self::attach($db, $product_id, array($saved));
		$db->where('product_id', (int)$product_id);
		$db->where('path', $saved);
		$id = (int)$db->getValue('product_images', 'id');
		if($alt !== null && $alt !== ''){
			self::saveAltText($db, $product_id, array($id => $alt));
		}
		return array($id, null);
	}

	public static function remove($db, array $image, PoochImages\Images $files){
		$db->where('id', $image['id']);
		$db->delete('product_images');
		self::deleteFile($files, $image['path']);
		self::syncCover($db, $image['product_id']);
	}

	//Deletes the files of every image of these products (call before deleting the products)
	public static function deleteFilesFor($db, array $product_ids, PoochImages\Images $files){
		if(count($product_ids) === 0){
			return;
		}
		$db->where('product_id', array_map('intval', $product_ids), 'IN');
		foreach($db->get('product_images', null, array('path')) as $image){
			self::deleteFile($files, $image['path']);
		}
	}

	//products.image_path is the first image, for listings
	public static function syncCover($db, $product_id){
		$images = self::forProduct($db, $product_id);
		$db->where('id', (int)$product_id);
		$db->update('products', array('image_path' => count($images) > 0 ? $images[0]['path'] : null));
	}
}
?>
