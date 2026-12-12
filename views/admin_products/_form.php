<?php
$p = $view_data['product'];
$f = $view_data['fields'];
$e = $view_data['errors'];
$is_new = $p['id'] === null;
$action = $is_new ? appUrl('/admin/products/create') : appUrl('/admin/products/update/'.$p['id']);
$currency = $application_data['settings']['currency'];
$symbol = PouchMoney::CURRENCIES[$currency]['symbol'] ?? $currency;
$image = productImageUrl($p);
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/products'); ?>">Products</a></p>
		<h1><?php echo $is_new ? 'New product' : h($p['name']); ?></h1>
	</div>
	<?php if(!$is_new && $p['status'] === 'active'){ ?><a class="button button-secondary" href="<?php echo appUrl('/products/'.$p['slug']); ?>">View in store</a><?php } ?>
</div>
<?php if(!$is_new && $p['is_sample']){ ?><p class="notice-box">This is a sample product.</p><?php } ?>

<form method="post" action="<?php echo h($action); ?>" enctype="multipart/form-data" novalidate>
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<div class="grid-2">
		<div>
			<section class="card">
				<div class="field">
					<label for="field-name">Name</label>
					<input id="field-name" type="text" name="name" value="<?php echo h($p['name']); ?>" required<?php echo fieldErrorAttrs($e, 'name'); ?>>
					<?php echo fieldError($e, 'name'); ?>
				</div>
				<div class="field">
					<label for="field-description">Description</label>
					<span class="hint">Plain text. Leave a blank line between paragraphs.</span>
					<textarea id="field-description" name="description" rows="8"<?php echo fieldErrorAttrs($e, 'description'); ?>><?php echo h($p['description']); ?></textarea>
					<?php echo fieldError($e, 'description'); ?>
				</div>
			</section>
			<section class="card" aria-labelledby="pricing-heading">
				<h2 id="pricing-heading">Pricing</h2>
				<div class="field-row">
					<div class="field">
						<label for="field-price">Price</label>
						<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-price" type="text" inputmode="decimal" name="price" value="<?php echo h($f['price']); ?>" required<?php echo fieldErrorAttrs($e, 'price'); ?>></div>
						<?php echo fieldError($e, 'price'); ?>
					</div>
					<div class="field">
						<label for="field-compare_at">Compare-at price <span class="muted">(optional)</span></label>
						<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-compare_at" type="text" inputmode="decimal" name="compare_at" value="<?php echo h($f['compare_at']); ?>"<?php echo fieldErrorAttrs($e, 'compare_at'); ?>></div>
						<?php echo fieldError($e, 'compare_at'); ?>
					</div>
				</div>
			</section>
			<section class="card" aria-labelledby="inventory-heading">
				<h2 id="inventory-heading">Inventory</h2>
				<div class="field-row">
					<div class="field">
						<label for="field-sku">SKU <span class="muted">(optional)</span></label>
						<input id="field-sku" type="text" name="sku" value="<?php echo h($p['sku']); ?>"<?php echo fieldErrorAttrs($e, 'sku'); ?>>
						<?php echo fieldError($e, 'sku'); ?>
					</div>
					<div class="field">
						<label for="field-inventory">Quantity in stock</label>
						<input id="field-inventory" type="number" min="0" name="inventory" value="<?php echo h($f['inventory']); ?>" inputmode="numeric"<?php echo fieldErrorAttrs($e, 'inventory'); ?>>
						<?php echo fieldError($e, 'inventory'); ?>
					</div>
				</div>
				<div class="field check">
					<input id="field-track_inventory" type="checkbox" name="track_inventory" value="1"<?php echo $p['track_inventory'] ? ' checked' : ''; ?>>
					<label for="field-track_inventory">Track inventory <span class="hint">When on, customers can't buy more than you have in stock.</span></label>
				</div>
			</section>
		</div>
		<div>
			<section class="card">
				<div class="field">
					<label for="field-status">Status</label>
					<select id="field-status" name="status"<?php echo fieldErrorAttrs($e, 'status'); ?>>
						<?php foreach(PouchCatalog::PRODUCT_STATUSES as $value => $label){ ?>
							<option value="<?php echo h($value); ?>"<?php echo $p['status'] === $value ? ' selected' : ''; ?>><?php echo h($label); ?></option>
						<?php } ?>
					</select>
					<span class="hint">Only active products appear in your store.</span>
					<?php echo fieldError($e, 'status'); ?>
				</div>
				<div class="field">
					<label for="field-category_id">Category</label>
					<select id="field-category_id" name="category_id"<?php echo fieldErrorAttrs($e, 'category_id'); ?>>
						<option value="">None</option>
						<?php foreach($view_data['categories'] as $c){ ?>
							<option value="<?php echo (int)$c['id']; ?>"<?php echo (string)$p['category_id'] === (string)$c['id'] ? ' selected' : ''; ?>><?php echo h($c['name']); ?></option>
						<?php } ?>
					</select>
					<?php echo fieldError($e, 'category_id'); ?>
				</div>
				<div class="field">
					<label for="field-slug">URL handle</label>
					<span class="hint">Leave blank to make one from the name.</span>
					<input id="field-slug" type="text" name="slug" value="<?php echo h($p['slug']); ?>"<?php echo fieldErrorAttrs($e, 'slug'); ?>>
					<?php echo fieldError($e, 'slug'); ?>
				</div>
			</section>
			<section class="card" aria-labelledby="image-heading">
				<h2 id="image-heading">Image</h2>
				<?php if($image){ ?><img class="image-preview" src="<?php echo h($image); ?>" alt="Current image"><?php } ?>
				<div class="field">
					<label for="field-image"><?php echo $image ? 'Replace image' : 'Upload image'; ?></label>
					<span class="hint">JPEG, PNG, WebP or GIF, up to <?php echo (int)round($config['pouch_upload_max_bytes'] / 1048576); ?> MB. Square images look best.</span>
					<input id="field-image" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif"<?php echo fieldErrorAttrs($e, 'image'); ?>>
					<?php echo fieldError($e, 'image'); ?>
				</div>
				<?php if($image){ ?><button class="button-link danger" type="submit" form="remove-image">Remove image</button><?php } ?>
			</section>
		</div>
	</div>
	<div class="actions">
		<button class="button" type="submit"><?php echo $is_new ? 'Create product' : 'Save product'; ?></button>
		<a href="<?php echo appUrl('/admin/products'); ?>">Cancel</a>
	</div>
</form>

<?php if(!$is_new){ ?>
	<?php if($image){ ?>
		<form id="remove-image" method="post" action="<?php echo appUrl('/admin/products/remove-image/'.$p['id']); ?>" data-confirm="Remove this product's image?">
			<?php echo csrfField(); ?>
		</form>
	<?php } ?>
	<section class="card danger-zone" style="margin-top: 48px" aria-labelledby="delete-heading">
		<h2 id="delete-heading">Delete product</h2>
		<p class="muted">Products that appear on orders are archived instead, so your order history stays complete.</p>
		<form method="post" action="<?php echo appUrl('/admin/products/delete/'.$p['id']); ?>" data-confirm="Delete <?php echo h($p['name']); ?>? This can't be undone.">
			<?php echo csrfField(); ?>
			<button class="button button-danger" type="submit">Delete product</button>
		</form>
	</section>
<?php } ?>
