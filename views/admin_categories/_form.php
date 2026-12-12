<?php
$c = $view_data['category'];
$e = $view_data['errors'];
$is_new = $c['id'] === null;
$action = $is_new ? appUrl('/admin/categories/create') : appUrl('/admin/categories/update/'.$c['id']);
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/categories'); ?>">Categories</a></p>
		<h1><?php echo $is_new ? 'New category' : h($c['name']); ?></h1>
	</div>
</div>
<form class="card" method="post" action="<?php echo h($action); ?>" novalidate style="max-width: 640px">
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<div class="field">
		<label for="field-name">Name</label>
		<input id="field-name" type="text" name="name" value="<?php echo h($c['name']); ?>" required<?php echo fieldErrorAttrs($e, 'name'); ?>>
		<?php echo fieldError($e, 'name'); ?>
	</div>
	<div class="field">
		<label for="field-slug">URL handle</label>
		<span class="hint">Leave blank to make one from the name.</span>
		<input id="field-slug" type="text" name="slug" value="<?php echo h($c['slug']); ?>"<?php echo fieldErrorAttrs($e, 'slug'); ?>>
		<?php echo fieldError($e, 'slug'); ?>
	</div>
	<div class="field">
		<label for="field-description">Description <span class="muted">(optional)</span></label>
		<textarea id="field-description" name="description" rows="3"<?php echo fieldErrorAttrs($e, 'description'); ?>><?php echo h($c['description']); ?></textarea>
		<?php echo fieldError($e, 'description'); ?>
	</div>
	<div class="field" style="max-width: 160px">
		<label for="field-position">Position</label>
		<span class="hint">Lower numbers come first.</span>
		<input id="field-position" type="number" name="position" value="<?php echo h($c['position']); ?>"<?php echo fieldErrorAttrs($e, 'position'); ?>>
		<?php echo fieldError($e, 'position'); ?>
	</div>
	<div class="actions">
		<button class="button" type="submit"><?php echo $is_new ? 'Create category' : 'Save category'; ?></button>
		<a href="<?php echo appUrl('/admin/categories'); ?>">Cancel</a>
	</div>
</form>
<?php if(!$is_new){ ?>
	<section class="card danger-zone" style="max-width: 640px; margin-top: 48px" aria-labelledby="delete-heading">
		<h2 id="delete-heading">Delete category</h2>
		<p class="muted">Its products are kept, without a category.</p>
		<form method="post" action="<?php echo appUrl('/admin/categories/delete/'.$c['id']); ?>" data-confirm="Delete <?php echo h($c['name']); ?>?">
			<?php echo csrfField(); ?>
			<button class="button button-danger" type="submit">Delete category</button>
		</form>
	</section>
<?php } ?>
