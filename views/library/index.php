<div class="account-header">
	<h1>Your library</h1>
	<a href="<?php echo appUrl('/account'); ?>">Your account and orders</a>
</div>
<?php if(count($view_data['library']) === 0){ ?>
	<p class="muted">Software you buy with <?php echo h($application_data['customer']['email']); ?> shows here, with its updates. Bought with another email? Sign out and sign in with that one.</p>
	<p><a class="button" href="<?php echo appUrl('/products'); ?>">See what's for sale</a></p>
<?php }else{ ?>
	<ul class="library">
		<?php foreach($view_data['library'] as $s){ $latest = $s['releases'][0] ?? null; ?>
			<li>
				<h2><a href="<?php echo appUrl('/library/'.$s['slug']); ?>"><?php echo h($s['name']); ?></a></h2>
				<?php if($s['problem'] !== null){ ?>
					<p class="muted"><?php echo h($s['problem']); ?></p>
				<?php }elseif($latest === null){ ?>
					<p class="muted">Nothing to download yet. The first version will be here once it's out.</p>
				<?php }else{ ?>
					<p class="stock-note">Version <?php echo h($latest['version']); ?>, <?php echo h(formatDate($latest['published_at'], false)); ?></p>
					<p class="library-actions"><a class="button" href="<?php echo h($latest['url']); ?>" download>Download<span class="visually-hidden"> <?php echo h($s['name'].' '.$latest['version']); ?></span></a> <a href="<?php echo appUrl('/library/'.$s['slug']); ?>">Notes and older versions<span class="visually-hidden"> of <?php echo h($s['name']); ?></span></a></p>
				<?php } ?>
			</li>
		<?php } ?>
	</ul>
<?php } ?>
