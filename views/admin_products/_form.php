<?php
$p = $view_data['product'];
$f = $view_data['fields'];
$e = $view_data['errors'];
$is_new = $p['id'] === null;
$action = $is_new ? appUrl('/admin/products/create') : appUrl('/admin/products/update/'.$p['id']);
$currency = $application_data['settings']['currency'];
$symbol = PouchMoney::CURRENCIES[$currency]['symbol'] ?? $currency;
$unit = PouchWeight::unit($application_data['settings']['weight_unit']);
$images = $view_data['images'];
$variants = $view_data['variants'];
$has_variants = count($variants) > 0;
$track_inventory_field = function() use ($p){ ?>
	<div class="field check">
		<input id="field-track_inventory" type="checkbox" name="track_inventory" value="1"<?php echo $p['track_inventory'] ? ' checked' : ''; ?>>
		<label for="field-track_inventory">Track inventory <span class="hint">When on, customers can't buy more than you have in stock.</span></label>
	</div>
<?php };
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
	<?php //Pressing Enter in a field uses the form's first submit button, so make that Save rather than an image button ?>
	<button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true">Save</button>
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
			<?php if(!$has_variants){ ?>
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
				<?php $track_inventory_field(); ?>
			</section>
			<?php } ?>
			<?php $open = $has_variants || count(array_filter(array_column($view_data['option_fields'], 'name'))) > 0 || count(array_filter(array_keys($e), function($k){ return strpos($k, 'option_') === 0; })) > 0; ?>
			<section class="card" id="options" aria-labelledby="options-heading">
				<h2 id="options-heading">Options</h2>
				<details<?php echo $open ? ' open' : ''; ?>>
					<summary><?php echo $open ? 'Options such as size or color' : 'Add options such as size or color'; ?></summary>
					<p class="hint">If this product comes in different versions, list them here. Each combination becomes a variant with its own price, SKU, stock and image. To rename a choice, edit it in place: its variants keep their price, SKU and stock. Removing a choice removes its variants.<?php if($is_new){ ?> New variants start with this product's price and no stock.<?php } ?></p>
					<?php foreach($view_data['option_fields'] as $i => $option){ $key = 'option_'.$i; ?>
						<div class="field-row option-row">
							<div class="field">
								<label for="field-<?php echo h($key); ?>">Option <?php echo $i + 1; ?> name</label>
								<input id="field-<?php echo h($key); ?>" type="text" name="option_name[<?php echo (int)$i; ?>]" value="<?php echo h($option['name']); ?>" placeholder="<?php echo h(array('Size', 'Color', 'Material')[$i]); ?>" maxlength="40"<?php echo fieldErrorAttrs($e, $key); ?>>
							</div>
							<div class="field">
								<label for="field-<?php echo h($key); ?>-values">Choices <span class="muted">(separated by commas)</span></label>
								<input id="field-<?php echo h($key); ?>-values" type="text" name="option_values[<?php echo (int)$i; ?>]" value="<?php echo h($option['values']); ?>" placeholder="<?php echo h(array('Small, Medium, Large', 'Natural, Black', 'Cotton, Linen')[$i]); ?>">
							</div>
						</div>
						<?php echo fieldError($e, $key); ?>
					<?php } ?>
				</details>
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
			<section class="card" aria-labelledby="shipping-tax-heading">
				<h2 id="shipping-tax-heading">Shipping and tax</h2>
				<input type="hidden" name="has_digital_field" value="1">
				<div class="field check">
					<input id="field-is_digital" type="checkbox" name="is_digital" value="1"<?php echo !empty($p['is_digital']) ? ' checked' : ''; ?>>
					<label for="field-is_digital">Digital product <span class="hint">A download, such as an ebook or a pattern: no shipping. Buyers get the files below once they've paid.</span></label>
				</div>
				<div class="field check">
					<input id="field-is_software" type="checkbox" name="is_software" value="1"<?php echo !empty($p['is_software']) ? ' checked' : ''; ?>>
					<label for="field-is_software">Software <span class="hint">A digital product with versions. Buyers can download each release you publish while their updates last, and keep the versions they have. Sold one at a time.</span></label>
				</div>
				<div class="field" style="max-width: 360px">
					<label for="field-update_months">Months of updates <span class="muted">(software only)</span></label>
					<span class="hint">From the day it's bought. Leave it blank for all future updates.<?php if($p['id']){ ?> Changes apply to new orders.<?php } ?></span>
					<input id="field-update_months" type="number" name="update_months" min="1" max="<?php echo PouchReleases::MAX_MONTHS; ?>" inputmode="numeric" value="<?php echo h((string)($p['update_months'] ?? '')); ?>"<?php echo fieldErrorAttrs($e, 'update_months'); ?>>
					<?php echo fieldError($e, 'update_months'); ?>
				</div>
				<div class="field check">
					<input id="field-is_gift_card" type="checkbox" name="is_gift_card" value="1"<?php echo !empty($p['is_gift_card']) ? ' checked' : ''; ?><?php echo fieldErrorAttrs($e, 'is_gift_card'); ?>>
					<label for="field-is_gift_card">Gift card <span class="hint">Shoppers choose who it's for, and the price is the card's value. For several values, add an option such as Amount ($25, $50, $100). The code is emailed to the recipient once the order is paid. No shipping, tax, discounts or stock.</span></label>
					<?php echo fieldError($e, 'is_gift_card'); ?>
				</div>
				<div class="field">
					<label for="field-weight">Weight <span class="muted">(optional)</span></label>
					<span class="hint">With its packaging, for shipping rates by weight.<?php echo $has_variants ? ' Variants can have their own.' : ''; ?></span>
					<div class="input-suffix" style="max-width: 200px"><input id="field-weight" type="text" inputmode="decimal" name="weight" value="<?php echo h($f['weight']); ?>"<?php echo fieldErrorAttrs($e, 'weight'); ?>><span><?php echo h($unit); ?></span></div>
					<?php echo fieldError($e, 'weight'); ?>
				</div>
				<?php if(count($view_data['tax_classes']) > 0){ ?>
					<div class="field">
						<label for="field-tax_class_id">Tax class</label>
						<select id="field-tax_class_id" name="tax_class_id"<?php echo fieldErrorAttrs($e, 'tax_class_id'); ?>>
							<option value="">Standard</option>
							<?php foreach($view_data['tax_classes'] as $class_id => $class_name){ ?>
								<option value="<?php echo (int)$class_id; ?>"<?php echo $f['tax_class_id'] === (string)$class_id ? ' selected' : ''; ?>><?php echo h($class_name); ?></option>
							<?php } ?>
						</select>
						<span class="hint">Rates for each class are set in <a href="<?php echo appUrl('/admin/taxes'); ?>">Taxes</a>.</span>
						<?php echo fieldError($e, 'tax_class_id'); ?>
					</div>
				<?php }else{ ?>
					<p class="hint">Taxed at your standard rates. To tax some products differently, such as reduced-rate or exempt items, add a tax class in <a href="<?php echo appUrl('/admin/taxes'); ?>">Taxes</a>.</p>
				<?php } ?>
			</section>
			<section class="card" id="downloads" aria-labelledby="downloads-heading">
				<h2 id="downloads-heading">Downloads</h2>
				<?php $files = $view_data['files']; ?>
				<?php if($p['id'] && !empty($p['is_software'])){ ?><p>Versions are kept under <a href="<?php echo appUrl('/admin/releases/product/'.$p['id']); ?>">Releases</a>. Files here, such as a manual, go to every buyer too, within the store's download limits.</p><?php } ?>
				<?php if(count($files) > 0){ ?>
					<ul class="file-list">
						<?php foreach($files as $file){ ?>
							<li>
								<span><?php echo h($file['name']); ?> <span class="muted"><?php echo h(PouchDownloads::size($file['size_bytes'])); ?></span></span>
								<button class="button-link danger" type="submit" formaction="<?php echo appUrl('/admin/products/remove-file/'.(int)$file['id']); ?>" formnovalidate data-confirm="Remove <?php echo h($file['name']); ?>? Buyers who haven't downloaded it yet won't be able to.">Remove<span class="visually-hidden"> <?php echo h($file['name']); ?></span></button>
							</li>
						<?php } ?>
					</ul>
					<?php if(empty($p['is_digital'])){ ?><p class="notice-inline">These files are only sent when <strong>Digital product</strong> is ticked.</p><?php } ?>
				<?php } ?>
				<?php if(count($files) < PouchDownloads::MAX_PER_PRODUCT){ ?>
					<div class="field">
						<label for="field-downloads"><?php echo count($files) > 0 ? 'Add files' : 'Upload files'; ?></label>
						<span class="hint">For digital products: what buyers download. Any type, up to <?php echo h(PouchDownloads::size(PouchDownloads::maxBytes($config))); ?> each, <?php echo PouchDownloads::MAX_PER_PRODUCT; ?> per product. Every variant gets the same files.</span>
						<input id="field-downloads" type="file" name="downloads[]" multiple<?php echo fieldErrorAttrs($e, 'downloads'); ?>>
						<?php echo fieldError($e, 'downloads'); ?>
					</div>
				<?php } ?>
			</section>
			<section class="card" id="images" aria-labelledby="image-heading">
				<h2 id="image-heading">Images</h2>
				<?php if(count($images) > 0){ ?>
					<p class="hint">The first image is the one shown in listings. Alt text describes an image for people who can't see it.</p>
					<ol class="image-list">
						<?php foreach($images as $i => $img){ ?>
							<li>
								<img class="thumb thumb-lg" src="<?php echo h(imageUrl($img['path'], 'small')); ?>" alt="">
								<div class="image-list-body">
									<label class="visually-hidden" for="alt-<?php echo (int)$img['id']; ?>">Alt text for image <?php echo $i + 1; ?></label>
									<input id="alt-<?php echo (int)$img['id']; ?>" type="text" name="image_alt[<?php echo (int)$img['id']; ?>]" value="<?php echo h($view_data['image_alt'][$img['id']] ?? $img['alt_text']); ?>" placeholder="Alt text" maxlength="255">
									<div class="image-list-actions">
										<?php if($i > 0){ ?><button class="button-link" type="submit" formaction="<?php echo appUrl('/admin/products/move-image/'.$img['id']); ?>" formnovalidate name="direction" value="up">Move up<span class="visually-hidden"> image <?php echo $i + 1; ?></span></button><?php } ?>
										<?php if($i < count($images) - 1){ ?><button class="button-link" type="submit" formaction="<?php echo appUrl('/admin/products/move-image/'.$img['id']); ?>" formnovalidate name="direction" value="down">Move down<span class="visually-hidden"> image <?php echo $i + 1; ?></span></button><?php } ?>
										<button class="button-link danger" type="submit" formaction="<?php echo appUrl('/admin/products/remove-image/'.$img['id']); ?>" formnovalidate data-confirm="Remove this image?">Remove<span class="visually-hidden"> image <?php echo $i + 1; ?></span></button>
									</div>
								</div>
							</li>
						<?php } ?>
					</ol>
				<?php } ?>
				<?php if(count($images) < PouchImages::MAX_PER_PRODUCT){ ?>
					<div class="field">
						<label for="field-images"><?php echo count($images) > 0 ? 'Add images' : 'Upload images'; ?></label>
						<span class="hint">JPEG, PNG, WebP or GIF, up to <?php echo (int)round($config['images']['max_bytes'] / 1048576); ?> MB each, <?php echo PouchImages::MAX_PER_PRODUCT; ?> per product. Square images look best.<?php if(count($images) > 0){ ?> Moving or removing an image doesn't save your other changes.<?php } ?></span>
						<input id="field-images" type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp,image/gif"<?php echo fieldErrorAttrs($e, 'images'); ?>>
						<?php echo fieldError($e, 'images'); ?>
					</div>
				<?php }else{ ?>
					<p class="muted">This product has the most images it can have (<?php echo PouchImages::MAX_PER_PRODUCT; ?>).</p>
				<?php } ?>
			</section>
		</div>
	</div>
	<?php if($has_variants){ ?>
		<section class="card" id="variants" aria-labelledby="variants-heading">
			<h2 id="variants-heading">Variants</h2>
			<p class="hint">Listings show the lowest price. Stock is per variant. A blank weight uses the product's.</p>
			<div class="table-wrap">
				<table class="data variant-table">
					<thead><tr><th scope="col">Variant</th><th scope="col">Price</th><th scope="col">Compare-at</th><th scope="col">SKU</th><th scope="col">Stock</th><th scope="col">Weight <span class="muted">(<?php echo h($unit); ?>)</span></th><?php if(count($images) > 0){ ?><th scope="col">Image</th><?php } ?></tr></thead>
					<tbody>
						<?php foreach($variants as $variant){ $id = (int)$variant['id']; $vf = $view_data['variant_fields'][$id]; $label = PouchVariants::label($variant); $k = 'variant_'.$id.'_'; ?>
							<tr>
								<th scope="row"><?php echo h($label); ?></th>
								<td>
									<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-<?php echo $k; ?>price" type="text" inputmode="decimal" name="variants[<?php echo $id; ?>][price]" value="<?php echo h($vf['price']); ?>" aria-label="Price of <?php echo h($label); ?>"<?php echo fieldErrorAttrs($e, $k.'price'); ?>></div>
									<?php echo fieldError($e, $k.'price'); ?>
								</td>
								<td>
									<div class="input-prefix"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-<?php echo $k; ?>compare_at" type="text" inputmode="decimal" name="variants[<?php echo $id; ?>][compare_at]" value="<?php echo h($vf['compare_at']); ?>" aria-label="Compare-at price of <?php echo h($label); ?>"<?php echo fieldErrorAttrs($e, $k.'compare_at'); ?>></div>
									<?php echo fieldError($e, $k.'compare_at'); ?>
								</td>
								<td>
									<input id="field-<?php echo $k; ?>sku" type="text" name="variants[<?php echo $id; ?>][sku]" value="<?php echo h($vf['sku']); ?>" aria-label="SKU of <?php echo h($label); ?>"<?php echo fieldErrorAttrs($e, $k.'sku'); ?>>
									<?php echo fieldError($e, $k.'sku'); ?>
								</td>
								<td>
									<input id="field-<?php echo $k; ?>inventory" type="number" min="0" inputmode="numeric" name="variants[<?php echo $id; ?>][inventory]" value="<?php echo h($vf['inventory']); ?>" aria-label="Stock of <?php echo h($label); ?>"<?php echo fieldErrorAttrs($e, $k.'inventory'); ?>>
									<?php echo fieldError($e, $k.'inventory'); ?>
								</td>
								<td>
									<input id="field-<?php echo $k; ?>weight" type="text" inputmode="decimal" class="input-weight" name="variants[<?php echo $id; ?>][weight]" value="<?php echo h($vf['weight']); ?>" placeholder="<?php echo h($f['weight']); ?>" aria-label="Weight of <?php echo h($label); ?>, in <?php echo h($unit); ?>. Leave blank for the product's weight"<?php echo fieldErrorAttrs($e, $k.'weight'); ?>>
									<?php echo fieldError($e, $k.'weight'); ?>
								</td>
								<?php if(count($images) > 0){ ?>
									<td>
										<select name="variants[<?php echo $id; ?>][image_id]" aria-label="Image for <?php echo h($label); ?>">
											<option value="">Product image</option>
											<?php foreach($images as $i => $img){ ?>
												<option value="<?php echo (int)$img['id']; ?>"<?php echo $vf['image_id'] === (string)$img['id'] ? ' selected' : ''; ?>>Image <?php echo $i + 1; ?><?php echo $img['alt_text'] ? ': '.h(PouchText::excerpt($img['alt_text'], 30)) : ''; ?></option>
											<?php } ?>
										</select>
									</td>
								<?php } ?>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
			<?php $track_inventory_field(); ?>
		</section>
	<?php } ?>
	<div class="actions">
		<button class="button" type="submit"><?php echo $is_new ? 'Create product' : 'Save product'; ?></button>
		<a href="<?php echo appUrl('/admin/products'); ?>">Cancel</a>
	</div>
</form>

<?php if(!$is_new){ ?>
	<section class="card card-flush" id="stock-history" style="margin-top: 48px" aria-labelledby="history-heading">
		<h2 id="history-heading" style="padding: 20px 24px 0">Stock history</h2>
		<?php if(count($view_data['history']) === 0){ ?>
			<p class="muted" style="padding: 0 24px 20px">No stock changes yet. Orders, cancellations and edits to stock will show here.</p>
		<?php }else{ ?>
			<div class="table-wrap">
				<table class="data">
					<thead><tr><th scope="col">Date</th><?php if($has_variants || count(array_filter(array_column($view_data['history'], 'variant_name'))) > 0){ ?><th scope="col">Variant</th><?php $show_variant = true; } ?><th scope="col">Reason</th><th scope="col" class="num">Change</th><th scope="col" class="num">Stock after</th></tr></thead>
					<tbody>
						<?php foreach($view_data['history'] as $m){ ?>
							<tr>
								<td class="muted"><?php echo h(formatDate($m['created_at'])); ?></td>
								<?php if(!empty($show_variant)){ ?><td><?php echo h((string)$m['variant_name']); ?></td><?php } ?>
								<td>
									<?php echo h(PouchInventory::REASONS[$m['reason']] ?? $m['reason']); ?>
									<?php if($m['order_number'] !== null){ ?> · <a href="<?php echo appUrl('/admin/orders/'.$m['order_number']); ?>">Order <?php echo h($m['order_number']); ?></a><?php } ?>
									<?php if($m['admin_name'] !== null){ ?> <span class="muted">by <?php echo h($m['admin_name']); ?></span><?php } ?>
								</td>
								<td class="num"><?php echo (int)$m['change'] > 0 ? '+'.(int)$m['change'] : '−'.abs((int)$m['change']); ?></td>
								<td class="num"><?php echo (int)$m['quantity_after']; ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
			<?php if(count($view_data['history']) === 25){ ?><p class="muted" style="padding: 12px 24px">Showing the latest 25 changes.</p><?php } ?>
		<?php } ?>
	</section>
	<section class="card danger-zone" style="margin-top: 24px" aria-labelledby="delete-heading">
		<h2 id="delete-heading">Delete product</h2>
		<p class="muted">Products that appear on orders are archived instead, so your order history stays complete.</p>
		<form method="post" action="<?php echo appUrl('/admin/products/delete/'.$p['id']); ?>" data-confirm="Delete <?php echo h($p['name']); ?>? This can't be undone.">
			<?php echo csrfField(); ?>
			<button class="button button-danger" type="submit">Delete product</button>
		</form>
	</section>
<?php } ?>
