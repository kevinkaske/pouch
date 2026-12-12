<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/api'); ?>">API</a></p>
		<h1>Add an endpoint</h1>
	</div>
</div>
<form class="card" method="post" action="<?php echo appUrl('/admin/api/webhooks/create'); ?>" novalidate style="max-width: 720px">
	<?php echo csrfField(); ?>
	<?php includePartial('admin_api/_webhook_fields'); ?>
	<button class="button" type="submit">Add endpoint</button>
</form>
