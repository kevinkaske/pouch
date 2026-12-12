<?php $errors = $view_data['errors']; ?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/products'); ?>">Products</a></p>
		<h1>Import products</h1>
	</div>
</div>
<?php if(count($errors) > 0){ ?>
	<div class="error-summary" role="alert" tabindex="-1">
		<p><strong>Nothing was imported. Fix <?php echo count($errors) === 1 ? 'this problem' : 'these problems'; ?> in the file and try again:</strong></p>
		<ul class="plain-errors">
			<?php foreach($errors as $message){ ?><li><?php echo h($message); ?></li><?php } ?>
		</ul>
	</div>
<?php } ?>
<div class="grid-2">
	<form class="card" method="post" action="<?php echo appUrl('/admin/products/import/upload'); ?>" enctype="multipart/form-data">
		<?php echo csrfField(); ?>
		<div class="field">
			<label for="field-file">CSV file</label>
			<span class="hint">Up to 5 MB and <?php echo number_format(PouchCsv::MAX_ROWS); ?> rows.</span>
			<input id="field-file" type="file" name="file" accept=".csv,text/csv" required>
		</div>
		<div class="actions">
			<button class="button" type="submit">Import</button>
			<a href="<?php echo appUrl('/admin/products'); ?>">Cancel</a>
		</div>
	</form>
	<section class="card" aria-labelledby="format-heading">
		<h2 id="format-heading">How it works</h2>
		<ul class="hint-list">
			<li>The easiest start is to <a href="<?php echo appUrl('/admin/products/export'); ?>">export your products</a>, edit the file, and import it again.</li>
			<li>Products are matched by <strong>Handle</strong> (the URL handle). A new handle adds a product; an existing one updates it.</li>
			<li>For a product with options, use one row per variant with the same handle. Put the product's name, description and option names on its first row.</li>
			<li>Leave out a column to keep its current values. New products without a Status are added as drafts.</li>
			<li>Categories that don't exist yet are created. Images aren't imported: add them on each product's page.</li>
			<li>Every row is checked first. If any row has a problem, nothing changes.</li>
		</ul>
		<p class="muted">Columns: <?php echo h(implode(', ', PouchProductCsv::HEADER)); ?>.</p>
	</section>
</div>
