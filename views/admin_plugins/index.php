<?php
$plugins = $view_data['plugins'];
?>
<div class="page-header">
	<div>
		<h1>Plugins</h1>
		<p class="muted">Plugins add features to your store, such as sending orders to a shipping service.</p>
	</div>
</div>
<?php foreach($view_data['missing'] as $id){ ?>
	<div class="notice-box" role="alert">
		<p>The plugin <code><?php echo h($id); ?></code> is on, but its folder is no longer in the plugins folder, so it isn't running.</p>
		<form method="post" action="<?php echo appUrl('/admin/plugins/disable/'.$id); ?>">
			<?php echo csrfField(); ?>
			<button class="button button-secondary" type="submit">Turn it off</button>
		</form>
	</div>
<?php } ?>
<?php if(count($plugins) === 0){ ?>
	<section class="card empty-state">
		<h2>No plugins yet</h2>
		<p class="muted">Put a plugin's folder in <code>plugins/</code> on your server and it will be listed here. Plugins run with full access to your store, so only add ones you trust.</p>
	</section>
<?php }else{ ?>
	<ul class="plugin-list">
		<?php foreach($plugins as $id => $p){ $problem = $p['load_error']; ?>
			<li class="card plugin-card">
				<div class="plugin-card-main">
					<h2><a href="<?php echo appUrl('/admin/plugins/'.$id); ?>"><?php echo h($p['name']); ?></a></h2>
					<?php if($p['description'] !== ''){ ?><p><?php echo h($p['description']); ?></p><?php } ?>
					<p class="muted plugin-meta">
						<?php echo h(implode(' · ', array_filter(array($p['version'] !== '' ? 'Version '.$p['version'] : '', $p['author'] !== '' ? 'By '.$p['author'] : '')))); ?>
					</p>
					<?php if($problem !== null){ ?><p class="text-danger">This plugin can't be loaded: <?php echo h($problem); ?></p><?php } ?>
				</div>
				<div class="plugin-card-side">
					<?php if($problem !== null){ ?>
						<span class="badge badge-failed">Can't load</span>
					<?php }elseif($p['enabled']){ ?>
						<span class="badge badge-fulfilled">On</span>
					<?php }else{ ?>
						<span class="badge">Off</span>
					<?php } ?>
					<a class="button button-secondary" href="<?php echo appUrl('/admin/plugins/'.$id); ?>"><?php echo $p['enabled'] ? 'Settings' : 'Set up'; ?><span class="visually-hidden"> <?php echo h($p['name']); ?></span></a>
				</div>
			</li>
		<?php } ?>
	</ul>
	<p class="muted plugin-meta">To add a plugin, put its folder in <code>plugins/</code> on your server. Plugins run with full access to your store, so only add ones you trust. <a href="https://github.com/kevinkaske/pouch/blob/main/docs/PLUGINS.md">Writing a plugin</a></p>
<?php } ?>
