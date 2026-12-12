<div class="page-header">
	<h1>Categories</h1>
	<a class="button" href="<?php echo appUrl('/admin/categories/new'); ?>">Add category</a>
</div>
<div class="card card-flush">
	<?php if(count($view_data['categories']) === 0){ ?>
		<div class="empty-state">
			<?php echo pouchIcon(); ?>
			<p>No categories yet. Categories group products in your store's navigation.</p>
			<a class="button" href="<?php echo appUrl('/admin/categories/new'); ?>">Add a category</a>
		</div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Category</th><th scope="col">URL handle</th><th scope="col" class="num">Position</th><th scope="col" class="num">Products</th></tr></thead>
				<tbody>
					<?php foreach($view_data['categories'] as $c){ ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/categories/edit/'.$c['id']); ?>"><?php echo h($c['name']); ?></a><?php if($c['is_sample']){ ?> <span class="badge badge-sample">Sample</span><?php } ?></td>
							<td><code><?php echo h($c['slug']); ?></code></td>
							<td class="num"><?php echo (int)$c['position']; ?></td>
							<td class="num"><?php echo (int)$c['product_count']; ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
