<?php global $software; $s = $software = $view_data['software']; ?>
<p><a href="<?php echo appUrl('/library'); ?>">Your library</a></p>
<h1><?php echo h($s['name']); ?></h1>
<?php storePartial('library/_software'); ?>
<?php if($s['problem'] === null && $s['updates_until'] !== null && $s['updates_until'] <= date('Y-m-d H:i:s') && $s['for_sale']){ ?>
	<p><a class="button button-secondary" href="<?php echo appUrl('/products/'.$s['slug']); ?>">Buy again for new updates</a></p>
<?php } ?>
