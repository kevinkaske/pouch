<?php
$p = $view_data['product'];
$e = $view_data['errors'];
$f = $view_data['fields'];
$badges = array('draft' => 'badge-pending', 'published' => 'badge-fulfilled', 'withdrawn' => 'badge-cancelled');
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/products'); ?>">Products</a> / <a href="<?php echo appUrl('/admin/products/edit/'.$p['id']); ?>"><?php echo h($p['name']); ?></a></p>
		<h1>Releases</h1>
	</div>
</div>
<?php if(!$p['is_software']){ ?><p class="notice-inline">Buyers only get these once <strong>Software</strong> is ticked on <a href="<?php echo appUrl('/admin/products/edit/'.$p['id']); ?>">the product</a>.</p><?php } ?>
<section class="card" aria-labelledby="new-release-heading" style="max-width: 720px">
	<h2 id="new-release-heading">Add a version</h2>
	<form method="post" enctype="multipart/form-data" action="<?php echo appUrl('/admin/releases/create/'.$p['id']); ?>" novalidate>
		<?php echo csrfField(); ?>
		<?php echo errorSummary($e); ?>
		<div class="field" style="max-width: 200px">
			<label for="field-version">Version</label>
			<input id="field-version" type="text" name="version" value="<?php echo h($f['version']); ?>" placeholder="1.0.0" maxlength="50" required<?php echo fieldErrorAttrs($e, 'version'); ?>>
			<?php echo fieldError($e, 'version'); ?>
		</div>
		<div class="field">
			<label for="field-file">File</label>
			<span class="hint">Up to <?php echo h(PouchDownloads::size(PouchDownloads::maxBytes($config))); ?>. A WordPress plugin or theme ZIP must have the same version in its header.</span>
			<input id="field-file" type="file" name="file" required<?php echo fieldErrorAttrs($e, 'file'); ?>>
			<?php echo fieldError($e, 'file'); ?>
		</div>
		<div class="field">
			<label for="field-notes">What's new <span class="muted">(optional)</span></label>
			<textarea id="field-notes" name="notes" rows="5"<?php echo fieldErrorAttrs($e, 'notes'); ?>><?php echo h($f['notes']); ?></textarea>
			<?php echo fieldError($e, 'notes'); ?>
		</div>
		<button class="button" type="submit">Save draft</button>
	</form>
</section>
<?php if(count($view_data['releases']) > 0){ ?>
	<?php foreach($view_data['releases'] as $r){ $id = (int)$r['id']; ?>
		<section class="card" aria-labelledby="release-<?php echo $id; ?>" style="max-width: 720px">
			<h2 id="release-<?php echo $id; ?>"><?php echo h($r['version']); ?> <span class="badge <?php echo $badges[$r['status']]; ?>"><?php echo h(PouchReleases::STATUSES[$r['status']]); ?></span></h2>
			<dl class="details">
				<dt>File</dt><dd><a href="<?php echo appUrl('/admin/releases/file/'.$id); ?>"><?php echo h($r['name']); ?></a> (<?php echo h(PouchDownloads::size($r['size_bytes'])); ?>)</dd>
				<dt>SHA-256</dt><dd><code><?php echo h($r['sha256']); ?></code></dd>
				<?php if($r['published_at'] !== null){ ?><dt>Published</dt><dd><?php echo h(formatDate($r['published_at'])); ?></dd><?php } ?>
				<?php if($r['withdrawn_at'] !== null){ ?><dt>Withdrawn</dt><dd><?php echo h(formatDate($r['withdrawn_at'])); ?></dd><?php } ?>
				<?php if($r['status'] !== 'draft'){ ?><dt>Downloads</dt><dd><?php echo (int)$r['download_count']; ?></dd><?php } ?>
			</dl>
			<details style="margin: 16px 0">
				<summary><?php echo $r['notes'] === null ? 'Add notes' : 'Edit notes'; ?></summary>
				<form method="post" action="<?php echo appUrl('/admin/releases/update/'.$id); ?>" style="margin-top: 16px">
					<?php echo csrfField(); ?>
					<div class="field">
						<label for="notes-<?php echo $id; ?>">What's new in <?php echo h($r['version']); ?></label>
						<textarea id="notes-<?php echo $id; ?>" name="notes" rows="5"><?php echo h((string)$r['notes']); ?></textarea>
					</div>
					<button class="button button-secondary" type="submit">Save notes</button>
				</form>
			</details>
			<div class="actions">
				<?php if($r['status'] === 'draft'){ ?>
					<form method="post" action="<?php echo appUrl('/admin/releases/publish/'.$id); ?>" data-confirm="Publish <?php echo h($r['version']); ?>? Its file and date can't be changed afterwards.">
						<?php echo csrfField(); ?>
						<button class="button" type="submit">Publish<span class="visually-hidden"> <?php echo h($r['version']); ?></span></button>
					</form>
					<form method="post" action="<?php echo appUrl('/admin/releases/delete/'.$id); ?>" data-confirm="Delete the draft of <?php echo h($r['version']); ?>?">
						<?php echo csrfField(); ?>
						<button class="button-link danger" type="submit">Delete draft<span class="visually-hidden"> of <?php echo h($r['version']); ?></span></button>
					</form>
				<?php }elseif($r['status'] === 'published'){ ?>
					<form method="post" action="<?php echo appUrl('/admin/releases/withdraw/'.$id); ?>" data-confirm="Withdraw <?php echo h($r['version']); ?>? Nobody will be able to download it, and it can't be published again.">
						<?php echo csrfField(); ?>
						<button class="button-link danger" type="submit">Withdraw<span class="visually-hidden"> <?php echo h($r['version']); ?></span></button>
					</form>
				<?php } ?>
			</div>
		</section>
	<?php } ?>
<?php } ?>
