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
	public static function saveUpload($file, $upload_dir, $max_bytes){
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
		return array('uploads/products/'.$name, null);
	}

	//Deletes a stored image. Only plain file names in uploads/products are accepted.
	public static function delete($relative_path, $upload_dir){
		if(!is_string($relative_path) || preg_match('#^uploads/products/([a-f0-9]{32}\.(?:jpg|png|webp|gif))$#', $relative_path, $m) !== 1){
			return;
		}
		$file = $upload_dir.'/'.$m[1];
		if(is_file($file)){
			unlink($file);
		}
	}
}
?>
