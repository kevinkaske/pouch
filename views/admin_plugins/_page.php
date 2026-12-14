<?php
$m = $view_data['manifest'];
$plugin = $view_data['plugin'];
$fields = $view_data['fields'];
$values = $view_data['values'];
$saved = $view_data['saved'];
$e = $view_data['errors'];
$enabled = $view_data['enabled'];
$statuses = array('pending' => array('Waiting', 'badge-pending'), 'done' => array('Done', 'badge-fulfilled'), 'failed' => array('Failed', 'badge-failed'), 'skipped' => array('Skipped', ''));
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/plugins'); ?>">Plugins</a></p>
		<h1><?php echo h($m['name']); ?>
			<?php if($plugin === null){ ?><span class="badge badge-failed">Can't load</span><?php }elseif($enabled){ ?><span class="badge badge-fulfilled">On</span><?php }else{ ?><span class="badge">Off</span><?php } ?>
		</h1>
		<?php if($m['description'] !== ''){ ?><p class="muted"><?php echo h($m['description']); ?></p><?php } ?>
	</div>
	<?php if($enabled){ ?>
		<form method="post" action="<?php echo appUrl('/admin/plugins/disable/'.$m['id']); ?>" data-confirm="Turn <?php echo h($m['name']); ?> off? It stops working until you turn it on again. Its settings are kept.">
			<?php echo csrfField(); ?>
			<button class="button button-secondary" type="submit">Turn off</button>
		</form>
	<?php }elseif($plugin !== null){ ?>
		<form method="post" action="<?php echo appUrl('/admin/plugins/enable/'.$m['id']); ?>">
			<?php echo csrfField(); ?>
			<button class="button" type="submit">Turn on</button>
		</form>
	<?php } ?>
</div>
<?php if($plugin === null){ ?>
	<div class="notice-box" role="alert">
		<p><strong>This plugin can't be loaded.</strong> <?php echo h((string)$view_data['load_error']); ?></p>
		<?php if($enabled){ ?><p>It's on, but isn't running until this is fixed.</p><?php } ?>
	</div>
<?php }else{ ?>
<div class="webhook-layout">
	<div>
		<?php if(count($view_data['steps']) > 0){ ?>
			<section class="card" aria-labelledby="setup-heading">
				<h2 id="setup-heading">Set up</h2>
				<ol class="plugin-steps">
					<?php foreach($view_data['steps'] as $step){ ?><li><?php echo h($step); ?></li><?php } ?>
				</ol>
			</section>
		<?php } ?>
		<?php if(count($view_data['details']) > 0){ ?>
			<section class="card" aria-labelledby="details-heading">
				<h2 id="details-heading">Details</h2>
				<dl class="plugin-details">
					<?php foreach($view_data['details'] as $n => $d){ $did = 'plugin-detail-'.$n; ?>
						<div>
							<dt><?php if(!empty($d['copy'])){ ?><label for="<?php echo h($did); ?>"><?php echo h((string)($d['label'] ?? '')); ?></label><?php }else{ echo h((string)($d['label'] ?? '')); } ?></dt>
							<dd>
								<?php if(!empty($d['copy'])){ ?>
									<div class="copy-field">
										<input id="<?php echo h($did); ?>" type="text" value="<?php echo h((string)($d['value'] ?? '')); ?>" readonly data-select-on-focus>
										<button class="button button-secondary" type="button" data-copy="<?php echo h($did); ?>">Copy</button>
									</div>
								<?php }else{ ?>
									<?php echo h((string)($d['value'] ?? '')); ?>
								<?php } ?>
								<?php if(is_string($d['hint'] ?? null) && $d['hint'] !== ''){ ?><span class="hint"><?php echo h($d['hint']); ?></span><?php } ?>
							</dd>
						</div>
					<?php } ?>
				</dl>
			</section>
		<?php } ?>
		<?php if(count($view_data['listens']) > 0 || count($view_data['events']) > 0){ ?>
			<section class="card" aria-labelledby="activity-heading">
				<h2 id="activity-heading">Recent events</h2>
				<?php if(count($view_data['listens']) > 0){ ?><p class="muted">Listens for <?php echo implode(', ', array_map(function($event){ return '<code>'.h($event).'</code>'; }, $view_data['listens'])); ?>.</p><?php } ?>
				<?php if(count($view_data['events']) === 0){ ?>
					<p class="muted">Nothing yet.</p>
				<?php }else{ ?>
					<ul class="deliveries">
						<?php foreach($view_data['events'] as $ev){ list($label, $class) = $statuses[$ev['status']] ?? array($ev['status'], ''); ?>
							<li>
								<span class="badge <?php echo h($class); ?>"><?php echo h($label); ?></span>
								<code><?php echo h($ev['event']); ?></code>
								<span class="muted tabular"><?php echo h(formatDate($ev['created_at'])); ?></span>
								<?php if((int)$ev['attempts'] > 1){ ?><span class="muted">· <?php echo (int)$ev['attempts']; ?> tries</span><?php } ?>
								<?php if($ev['last_error'] !== null && $ev['status'] !== 'done'){ ?><p class="<?php echo $ev['status'] === 'skipped' ? 'muted' : 'text-danger'; ?>"><?php echo h($ev['last_error']); ?></p><?php } ?>
								<?php if($ev['status'] === 'pending' && $ev['next_attempt_at'] !== null && (int)$ev['attempts'] > 0){ ?><p class="muted">Next try <?php echo h(formatDate($ev['next_attempt_at'])); ?>.</p><?php } ?>
								<?php if($ev['status'] === 'failed'){ ?>
									<form method="post" action="<?php echo appUrl('/admin/plugins/rerun/'.$ev['id']); ?>">
										<?php echo csrfField(); ?>
										<button class="button button-secondary" type="submit">Run again</button>
									</form>
								<?php } ?>
							</li>
						<?php } ?>
					</ul>
				<?php } ?>
			</section>
		<?php } ?>
		<p class="muted plugin-meta"><?php echo h(implode(' · ', array_filter(array($m['version'] !== '' ? 'Version '.$m['version'] : '', $m['author'] !== '' ? 'By '.$m['author'] : '', 'Folder: plugins/'.$m['id'])))); ?><?php if($m['url'] !== ''){ ?> · <a href="<?php echo h($m['url']); ?>" rel="noopener noreferrer">Website</a><?php } ?></p>
	</div>
	<div>
		<?php if(count($fields) > 0){ ?>
			<form class="card" method="post" action="<?php echo appUrl('/admin/plugins/update/'.$m['id']); ?>" novalidate>
				<?php echo csrfField(); ?>
				<h2>Settings</h2>
				<?php echo errorSummary($e); ?>
				<?php foreach($fields as $name => $f){ $fid = 'field-'.$name; $input_name = 'settings['.$name.']'; $value = $values[$name] ?? $f['default']; ?>
					<?php if($f['type'] === 'checkbox'){ ?>
						<div class="field check">
							<input type="hidden" name="<?php echo h($input_name); ?>" value="0">
							<input id="<?php echo h($fid); ?>" type="checkbox" name="<?php echo h($input_name); ?>" value="1"<?php echo $value ? ' checked' : ''; ?><?php echo fieldErrorAttrs($e, $name); ?>>
							<label for="<?php echo h($fid); ?>"><?php echo h($f['label']); ?><?php if($f['hint'] !== ''){ ?> <span class="hint"><?php echo h($f['hint']); ?></span><?php } ?></label>
							<?php echo fieldError($e, $name); ?>
						</div>
					<?php }else{ ?>
						<div class="field">
							<label for="<?php echo h($fid); ?>"><?php echo h($f['label']); ?><?php if(!$f['required']){ ?> <span class="muted">(optional)</span><?php } ?></label>
							<?php if($f['type'] === 'secret' && is_string($saved[$name] ?? null) && $saved[$name] !== ''){ ?>
								<span class="hint">Saved. Leave it blank to keep it, or enter a new one.</span>
							<?php }elseif($f['hint'] !== ''){ ?>
								<span class="hint"><?php echo h($f['hint']); ?></span>
							<?php } ?>
							<?php if($f['type'] === 'select'){ ?>
								<select id="<?php echo h($fid); ?>" name="<?php echo h($input_name); ?>"<?php echo fieldErrorAttrs($e, $name); ?>>
									<?php foreach($f['options'] as $option => $label){ ?><option value="<?php echo h($option); ?>"<?php echo (string)$value === (string)$option ? ' selected' : ''; ?>><?php echo h($label); ?></option><?php } ?>
								</select>
							<?php }elseif($f['type'] === 'secret'){ ?>
								<input id="<?php echo h($fid); ?>" type="password" name="<?php echo h($input_name); ?>" value="" maxlength="<?php echo (int)$f['max']; ?>" autocomplete="new-password" spellcheck="false"<?php echo fieldErrorAttrs($e, $name); ?>>
							<?php }else{ ?>
								<input id="<?php echo h($fid); ?>" type="text" name="<?php echo h($input_name); ?>" value="<?php echo h((string)$value); ?>" maxlength="<?php echo (int)$f['max']; ?>" autocomplete="off" spellcheck="false"<?php echo fieldErrorAttrs($e, $name); ?>>
							<?php } ?>
							<?php echo fieldError($e, $name); ?>
						</div>
					<?php } ?>
				<?php } ?>
				<button class="button" type="submit">Save settings</button>
			</form>
		<?php } ?>
	</div>
</div>
<?php } ?>
