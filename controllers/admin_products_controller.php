<?php
class AdminProductsController extends AdminController{
	public $post_only_actions = array('create', 'update', 'delete', 'remove_image', 'move_image', 'import_upload', 'remove_file');

	//GET /admin/products, with optional ?status= and ?q=
	function index(){
		$status = PouchText::input($this->query_string['status'] ?? '');
		$q = PouchText::input($this->query_string['q'] ?? '');
		$page = max(1, (int)($this->query_string['page'] ?? 1));

		$this->db->join('categories c', 'c.id = p.category_id', 'LEFT');
		if(isset(PouchCatalog::PRODUCT_STATUSES[$status])){
			$this->db->where('p.status', $status);
		}
		if($q !== ''){
			$like = '%'.addcslashes($q, '%_\\').'%';
			$this->db->where('(p.name LIKE ? OR p.sku LIKE ?)', array($like, $like));
		}
		$this->db->orderBy('p.updated_at', 'desc');
		$this->db->pageLimit = 50;
		$this->values['products'] = $this->db->paginate('products p', $page, array('p.*', 'c.name AS category_name'));
		$this->values['total_pages'] = (int)$this->db->totalPages;
		$this->values['page'] = $page;
		$this->values['status'] = $status;
		$this->values['q'] = $q;
		$this->title('Products');
	}

	//GET /admin/products/new
	function new(){
		$this->form(array(
			'id' => null, 'name' => '', 'slug' => '', 'description' => '', 'price_cents' => '', 'compare_at_cents' => null,
			'sku' => '', 'track_inventory' => 1, 'inventory' => 0, 'status' => 'draft', 'category_id' => null, 'image_path' => null,
			'options_json' => null, 'weight_grams' => null, 'tax_class_id' => null, 'is_digital' => 0, 'is_software' => 0, 'update_months' => null, 'is_gift_card' => 0,
		), array(), 'New product');
	}

	//POST /admin/products/create
	function create(){
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $_POST, null, false, $this->settings['weight_unit']);
		list($options, $option_errors) = PouchVariants::validateOptions($_POST);
		$errors = array_merge($errors, $option_errors);
		list($images, $image_error) = $this->upload(PouchImages::MAX_PER_PRODUCT);
		if($image_error){
			$errors['images'] = $image_error;
		}
		list($files, $file_error) = count($errors) === 0 ? PouchDownloads::saveUploads($this->config, $_FILES['downloads'] ?? null, PouchDownloads::MAX_PER_PRODUCT) : array(array(), null);
		if($file_error){
			$errors['downloads'] = $file_error;
		}
		if(count($errors) === 0){
			$now = date('Y-m-d H:i:s');
			$product['created_at'] = $now;
			$product['updated_at'] = $now;
			$product['options_json'] = count($options) > 0 ? json_encode($options, JSON_UNESCAPED_UNICODE) : null;
			$id = $this->db->insert('products', $product);
			if(count($options) === 0 && $product['inventory'] > 0){
				PouchInventory::record($this->db, $id, null, $product['inventory'], 'created', null, $this->admin);
			}
			PouchImages::attach($this->db, $id, $images);
			PouchDownloads::attach($this->db, $id, $files);
			if(count($options) > 0){
				PouchVariants::sync($this->db, $id, $options, array(), array('price_cents' => $product['price_cents'], 'compare_at_cents' => $product['compare_at_cents'], 'inventory' => 0));
			}
			flash('notice', $product['name'].' was created.'.(count($options) > 0 ? ' Set the price and stock of each variant below.' : ''));
			$this->redirect('/admin/products/edit/'.$id);
		}
		$this->discard($images);
		$this->form(array_merge($product, array('id' => null, 'image_path' => null, 'options_json' => null)), $errors, 'New product', $_POST);
	}

	//GET /admin/products/edit/{id}
	function edit(){
		$product = $this->findOr404('products');
		$this->form($product, array(), $product['name']);
	}

	//POST /admin/products/update/{id}
	function update(){
		$existing = $this->findOr404('products');
		$variants = PouchVariants::forProduct($this->db, $existing['id']);
		$has_variants = count($variants) > 0;
		list($product, $errors) = PouchCatalog::validateProduct($this->db, $_POST, $existing['id'], $has_variants, $this->settings['weight_unit']);
		list($edits, $variant_errors) = PouchVariants::validateVariants($this->db, $variants, $_POST, $existing['id'], $this->settings['weight_unit']);
		list($options, $option_errors) = PouchVariants::validateOptions($_POST);
		$errors = array_merge($errors, $variant_errors, $option_errors);
		list($images, $image_error) = $this->upload(PouchImages::MAX_PER_PRODUCT - PouchImages::count($this->db, $existing['id']));
		if($image_error){
			$errors['images'] = $image_error;
		}
		//Saved only when everything else is fine, so a big file isn't uploaded twice for nothing
		list($files, $file_error) = count($errors) === 0 ? PouchDownloads::saveUploads($this->config, $_FILES['downloads'] ?? null, PouchDownloads::MAX_PER_PRODUCT - PouchDownloads::count($this->db, $existing['id'])) : array(array(), null);
		if($file_error){
			$errors['downloads'] = $file_error;
		}
		if(count($errors) === 0){
			$product['updated_at'] = date('Y-m-d H:i:s');
			$product['options_json'] = count($options) > 0 ? json_encode($options, JSON_UNESCAPED_UNICODE) : null;
			$this->db->where('id', $existing['id']);
			$this->db->update('products', $product);
			if(!$has_variants && (int)$product['inventory'] !== (int)$existing['inventory']){
				PouchInventory::record($this->db, $existing['id'], null, (int)$product['inventory'] - (int)$existing['inventory'], 'adjusted', null, $this->admin);
			}
			PouchImages::saveAltText($this->db, $existing['id'], isset($_POST['image_alt']) && is_array($_POST['image_alt']) ? $_POST['image_alt'] : array());
			PouchImages::attach($this->db, $existing['id'], $images);
			PouchDownloads::attach($this->db, $existing['id'], $files);
			$message = $product['name'].' was saved.';
			if(count($options) > 0 || $has_variants){
				//New variants start at the lowest current price, with no stock
				$prices = array_column($edits, 'price_cents');
				$default_price = count($prices) > 0 ? min($prices) : (int)($product['price_cents'] ?? $existing['price_cents']);
				//Before sync(), which may delete variants whose choice was removed
				foreach($variants as $variant){
					if(isset($edits[$variant['id']]) && $edits[$variant['id']]['inventory'] !== (int)$variant['inventory']){
						PouchInventory::record($this->db, $existing['id'], $variant, $edits[$variant['id']]['inventory'] - (int)$variant['inventory'], 'adjusted', null, $this->admin, $edits[$variant['id']]['inventory']);
					}
				}
				$renamed = PouchVariants::carryOver($this->db, $existing['id'], PouchVariants::options($existing), $options);
				$added = PouchVariants::sync($this->db, $existing['id'], $options, $edits, array('price_cents' => $default_price, 'inventory' => 0));
				if($added > 0){
					$message .= ' '.$added.' new '.($added === 1 ? 'variant was' : 'variants were').' added with no stock. Set '.($added === 1 ? 'its' : 'their').' price and stock below.';
				}elseif(count($options) === 0){
					$message .= ' It no longer has options. Check its price and stock.';
				}
				if($renamed > 0){
					$message .= ' Renamed choices kept their variants\' price, SKU and stock.';
				}
			}
			flash('notice', $message);
			$this->redirect('/admin/products/edit/'.$existing['id']);
		}
		$this->discard($images);
		$this->form(array_merge($existing, $product), $errors, $existing['name'], $_POST);
	}

	//GET /admin/products/export: every product as CSV
	function export(){
		$this->download('products', PouchProductCsv::HEADER, PouchProductCsv::rows($this->db));
	}

	//GET /admin/products/import
	function import(){
		$this->values['errors'] = array();
		$this->title('Import products');
	}

	//POST /admin/products/import/upload with a CSV file
	function import_upload(){
		$file = $_FILES['file'] ?? null;
		$errors = array();
		if(!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE){
			$errors[] = 'Choose a CSV file to import.';
		}elseif($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])){
			$errors[] = $file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE ? 'The file is too large.' : 'The file didn\'t upload. Please try again.';
		}else{
			try{
				list($header, $rows) = PouchCsv::read($file['tmp_name']);
				list($summary, $errors) = PouchProductCsv::import($this->db, $header, $rows, $this->admin);
			}catch(PouchCsvException $e){
				$errors[] = $e->getMessage();
			}
		}
		if(count($errors) === 0){
			$parts = array();
			if($summary['created'] > 0){ $parts[] = $summary['created'].' '.($summary['created'] === 1 ? 'product' : 'products').' added'; }
			if($summary['updated'] > 0){ $parts[] = $summary['updated'].' updated'; }
			flash('notice', 'Import finished: '.implode(', ', $parts).'.');
			$this->redirect('/admin/products');
		}
		http_response_code(422);
		$this->values['errors'] = $errors;
		$this->title('Import products');
	}

	//Sends rows as a CSV download, named like pouch-products-2026-12-13.csv
	private function download($name, array $header, array $rows){
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="pouch-'.$name.'-'.date('Y-m-d').'.csv"');
		$this->halt(200, PouchCsv::build($header, $rows));
	}

	//POST /admin/products/remove-image/{image id}
	function remove_image(){
		$image = $this->findOr404('product_images');
		PouchImages::remove($this->db, $image, PouchImages::files($this->config));
		flash('notice', 'The image was removed.');
		$this->redirect('/admin/products/edit/'.$image['product_id'].'#images');
	}

	//POST /admin/products/remove-file/{file id}
	function remove_file(){
		$file = $this->findOr404('product_files');
		PouchDownloads::remove($this->db, $this->config, $file);
		flash('notice', $file['name'].' was removed.');
		$this->redirect('/admin/products/edit/'.$file['product_id'].'#downloads');
	}

	//POST /admin/products/move-image/{image id} with direction=up or down
	function move_image(){
		$image = $this->findOr404('product_images');
		PouchImages::move($this->db, $image, ($_POST['direction'] ?? '') === 'up' ? -1 : 1);
		$this->redirect('/admin/products/edit/'.$image['product_id'].'#images');
	}

	//POST /admin/products/delete/{id}
	function delete(){
		$product = $this->findOr404('products');
		$this->db->where('product_id', $product['id']);
		if($this->db->has('order_items')){
			//Keep products that appear on orders; archiving hides them from the store
			$this->db->where('id', $product['id']);
			$this->db->update('products', array('status' => 'archived', 'updated_at' => date('Y-m-d H:i:s')));
			flash('notice', $product['name'].' appears on orders, so it was archived instead of deleted.');
		}else{
			PouchImages::deleteFilesFor($this->db, array($product['id']), PouchImages::files($this->config));
			PouchDownloads::deleteFilesFor($this->db, $this->config, array($product['id']));
			PouchReleases::deleteFilesFor($this->db, $this->config, $product['id']);
			$this->db->where('id', $product['id']);
			$this->db->delete('products');
			flash('notice', $product['name'].' was deleted.');
		}
		$this->redirect('/admin/products');
	}

	//$raw is the posted form, so fields show exactly what was typed when there are errors
	private function form(array $product, array $errors, $title, ?array $raw = null){
		$this->values['product'] = $product;
		$this->values['fields'] = array(
			'price' => $raw !== null ? PouchText::input($raw['price'] ?? '') : PouchMoney::toDecimalString($product['price_cents']),
			'compare_at' => $raw !== null ? PouchText::input($raw['compare_at'] ?? '') : PouchMoney::toDecimalString($product['compare_at_cents']),
			'inventory' => $raw !== null ? PouchText::input($raw['inventory'] ?? '') : (string)$product['inventory'],
			'weight' => $raw !== null ? PouchText::input(is_string($raw['weight'] ?? null) ? $raw['weight'] : '') : PouchWeight::toInput($product['weight_grams'] ?? null, $this->settings['weight_unit']),
			'tax_class_id' => $raw !== null ? PouchText::input(is_string($raw['tax_class_id'] ?? null) ? $raw['tax_class_id'] : '') : (string)($product['tax_class_id'] ?? ''),
		);
		$this->values['tax_classes'] = PouchTaxes::classes($this->db);
		$this->values['errors'] = $errors;
		//Options as saved, or as typed when the form has errors
		$options = PouchVariants::options($product);
		$this->values['option_fields'] = array();
		for($i = 0; $i < PouchVariants::MAX_OPTIONS; $i++){
			$this->values['option_fields'][] = $raw !== null
				? array('name' => PouchText::input(is_string($raw['option_name'][$i] ?? null) ? $raw['option_name'][$i] : ''), 'values' => PouchText::input(is_string($raw['option_values'][$i] ?? null) ? $raw['option_values'][$i] : ''))
				: array('name' => $options[$i]['name'] ?? '', 'values' => isset($options[$i]) ? implode(', ', $options[$i]['values']) : '');
		}
		$this->values['variants'] = $product['id'] ? PouchVariants::forProduct($this->db, $product['id']) : array();
		$this->values['variant_fields'] = array();
		foreach($this->values['variants'] as $variant){
			$posted = $raw !== null && isset($raw['variants'][$variant['id']]) && is_array($raw['variants'][$variant['id']]) ? $raw['variants'][$variant['id']] : null;
			$value = function($name, $saved) use ($posted){
				return $posted !== null ? PouchText::input(is_string($posted[$name] ?? null) ? $posted[$name] : '') : $saved;
			};
			$this->values['variant_fields'][$variant['id']] = array(
				'price' => $value('price', PouchMoney::toDecimalString($variant['price_cents'])),
				'compare_at' => $value('compare_at', PouchMoney::toDecimalString($variant['compare_at_cents'])),
				'sku' => $value('sku', (string)$variant['sku']),
				'inventory' => $value('inventory', (string)$variant['inventory']),
				'weight' => $value('weight', PouchWeight::toInput($variant['weight_grams'], $this->settings['weight_unit'])),
				'image_id' => $value('image_id', (string)$variant['image_id']),
			);
		}
		$this->values['categories'] = PouchCatalog::categories($this->db);
		$this->values['history'] = $product['id'] ? PouchInventory::history($this->db, $product['id'], 25) : array();
		$this->values['images'] = $product['id'] ? PouchImages::forProduct($this->db, $product['id']) : array();
		$this->values['files'] = $product['id'] ? PouchDownloads::filesFor($this->db, $product['id']) : array();
		//Alt text as typed, when the form is shown again with errors
		$this->values['image_alt'] = $raw !== null && isset($raw['image_alt']) && is_array($raw['image_alt']) ? $raw['image_alt'] : array();
		$this->title($title);
	}

	//Saves the images chosen in the form, up to $room of them. Returns array($paths, $error).
	private function upload($room){
		return PouchImages::saveUploads(PouchImages::files($this->config), $_FILES['images'] ?? null, $room);
	}

	//Deletes files saved for a form that then had errors
	private function discard(array $paths){
		$files = PouchImages::files($this->config);
		foreach($paths as $path){
			PouchImages::deleteFile($files, $path);
		}
	}
}
?>
