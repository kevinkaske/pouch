<div class="page-header">
	<h1>Products</h1>
	<div class="header-actions">
		<a class="button button-secondary" href="<?php echo appUrl('/admin/products/import'); ?>">Import</a>
		<a class="button button-secondary" href="<?php echo appUrl('/admin/products/export'); ?>">Export</a>
		<a class="button" href="<?php echo appUrl('/admin/products/new'); ?>">Add product</a>
	</div>
</div>
<form class="filters" method="get" action="<?php echo appUrl('/admin/products'); ?>" role="search">
	<div class="field">
		<label for="q">Search</label>
		<input id="q" type="search" name="q" value="<?php echo h($view_data['q']); ?>" placeholder="Name or SKU">
	</div>
	<div class="field">
		<label for="status">Status</label>
		<select id="status" name="status" data-autosubmit>
			<option value="">All</option>
			<?php foreach(PouchCatalog::PRODUCT_STATUSES as $value => $label){ ?>
				<option value="<?php echo h($value); ?>"<?php echo $view_data['status'] === $value ? ' selected' : ''; ?>><?php echo h($label); ?></option>
			<?php } ?>
		</select>
	</div>
	<button class="button button-secondary" type="submit">Filter</button>
</form>

<div class="card card-flush">
	<?php if(count($view_data['products']) === 0){ ?>
		<div class="empty-state">
			<?php echo pouchIcon(); ?>
			<p><?php echo $view_data['q'] !== '' || $view_data['status'] !== '' ? 'No products match these filters.' : 'No products yet.'; ?></p>
			<a class="button" href="<?php echo appUrl('/admin/products/new'); ?>">Add your first product</a>
		</div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead>
					<tr><th scope="col"><span class="visually-hidden">Image</span></th><th scope="col">Product</th><th scope="col">Category</th><th scope="col">Status</th><th scope="col" class="num">Inventory</th><th scope="col" class="num">Price</th></tr>
				</thead>
				<tbody>
					<?php foreach($view_data['products'] as $p){ $image = productImageUrl($p, null, 'small'); ?>
						<tr>
							<td><?php if($image){ ?><img class="thumb" src="<?php echo h($image); ?>" alt=""><?php }else{ ?><div class="thumb thumb-empty"><?php echo bagIcon(); ?></div><?php } ?></td>
							<td>
								<a href="<?php echo appUrl('/admin/products/edit/'.$p['id']); ?>"><?php echo h($p['name']); ?></a>
								<?php if($p['is_sample']){ ?> <span class="badge badge-sample">Sample</span><?php } ?>
								<?php if($p['sku']){ ?><div class="muted"><code><?php echo h($p['sku']); ?></code></div><?php } ?>
							</td>
							<td><?php echo $p['category_name'] !== null ? h($p['category_name']) : '<span class="muted">None</span>'; ?></td>
							<td><?php echo productStatusBadge($p['status']); ?></td>
							<td class="num"><?php echo $p['track_inventory'] ? (int)$p['inventory'] : '<span class="muted">Not tracked</span>'; ?></td>
							<td class="num"><?php echo $p['max_price_cents'] !== null && (int)$p['max_price_cents'] > (int)$p['price_cents'] ? 'From ' : ''; ?><?php echo h(money($p['price_cents'])); ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
<?php includePartial('products/_pagination'); ?>
