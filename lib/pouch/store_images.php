<?php
//The store's own images, kept in public/uploads/store/ and named in settings:
//the logo and tab icon (Settings page) and the homepage banner (Theme page).
final class PouchStoreImages{
	const FOLDER = 'store';
	//Tab icons are made square at this size, which also suits phone home screens
	const ICON_SIZE = 180;

	//Saves the images uploaded for $fields (setting => file field). A setting
	//whose remove_<setting> box is ticked is cleared. Returns array($saved, $errors):
	//$saved is setting => new path ('' for removed). Nothing is saved after an error.
	public static function upload(PoochImages\Images $files, array $fields, $public_dir){
		$saved = array();
		foreach($fields as $setting => $field){
			try{
				$path = $files->save($_FILES[$field] ?? null, self::FOLDER);
				if($path !== null && $setting === 'store_icon'){
					$path = self::square($files, $path, $public_dir);
				}
			}catch(PoochImages\Refused $e){
				self::discard($files, $saved);
				return array(array(), array($field => $e->getMessage()));
			}
			if($path !== null){
				$saved[$setting] = $path;
			}elseif(!empty($_POST['remove_'.$setting])){
				$saved[$setting] = '';
			}
		}
		return array($saved, array());
	}

	//After $saved was saved to settings: deletes the images it replaced
	public static function replaced(PoochImages\Images $files, array $before, array $saved){
		foreach($saved as $setting => $path){
			if(($before[$setting] ?? '') !== $path){
				self::delete($files, $before[$setting] ?? '');
			}
		}
	}

	//Deletes images uploaded for a form that wasn't saved
	public static function discard(PoochImages\Images $files, array $saved){
		foreach($saved as $path){
			self::delete($files, $path);
		}
	}

	//Deletes a stored image. Only paths in the store folder are accepted.
	public static function delete(PoochImages\Images $files, $path){
		if(is_string($path) && strpos($path, 'uploads/'.self::FOLDER.'/') === 0){
			$files->delete($path);
		}
	}

	//The logo's size in emails, where it can't be sized with CSS: scaled to fit
	//$max_width by $max_height. array(url, width, height), or null without a logo
	//or when the file can't be read.
	public static function emailLogo(array $settings, $public_dir, $max_width = 220, $max_height = 44){
		$path = $settings['store_logo'] ?? '';
		if(!is_string($path) || strpos($path, 'uploads/store/') !== 0){
			return null;
		}
		$size = @getimagesize($public_dir.'/'.$path);
		if($size === false || $size[0] < 1 || $size[1] < 1){
			return null;
		}
		$scale = min(1, $max_width / $size[0], $max_height / $size[1]);
		return array(appUrl('/'.$path), max(1, (int)round($size[0] * $scale)), max(1, (int)round($size[1] * $scale)));
	}

	//Turns an uploaded image into a square PNG, fitted inside a transparent
	//square so nothing is cropped. Returns the new path; the upload is deleted.
	public static function square(PoochImages\Images $files, $path, $public_dir){
		$source = @imagecreatefromstring((string)@file_get_contents($public_dir.'/'.$path));
		if($source === false){
			self::delete($files, $path);
			throw new PoochImages\Refused('That image couldn\'t be read. Try a PNG or JPG.');
		}
		$width = imagesx($source);
		$height = imagesy($source);
		$size = self::ICON_SIZE;
		$scale = min($size / $width, $size / $height);
		$w = max(1, (int)round($width * $scale));
		$h = max(1, (int)round($height * $scale));
		$icon = imagecreatetruecolor($size, $size);
		imagealphablending($icon, false);
		imagesavealpha($icon, true);
		imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
		imagealphablending($icon, true);
		imagecopyresampled($icon, $source, (int)(($size - $w) / 2), (int)(($size - $h) / 2), 0, 0, $w, $h, $width, $height);
		$temp = tempnam(sys_get_temp_dir(), 'pouch-icon');
		imagepng($icon, $temp);
		try{
			return $files->saveFile($temp, self::FOLDER);
		}finally{
			@unlink($temp);
			self::delete($files, $path);
		}
	}
}
?>
