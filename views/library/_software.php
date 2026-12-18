<?php
//One purchase's releases. Set $software (from PouchReleases) before including.
global $software;
$s = $software;
?>
<?php if(!empty($s['details'])){ ?>
	<dl class="purchase-details">
		<?php foreach($s['details'] as $d){ ?>
			<div>
				<dt><?php echo h($d['label']); ?></dt>
				<dd><code><?php echo h($d['value']); ?></code><?php if($d['hint'] !== ''){ ?><span class="stock-note"><?php echo h($d['hint']); ?></span><?php } ?></dd>
			</div>
		<?php } ?>
	</dl>
<?php } ?>
<?php if($s['problem'] !== null){ ?>
	<p class="muted"><?php echo h($s['problem']); ?></p>
<?php }else{ ?>
	<?php if($s['updates_until'] !== null){ $ended = $s['updates_until'] <= date('Y-m-d H:i:s'); ?>
		<p class="stock-note"><?php echo $ended ? 'Updates ended on '.h(formatDate($s['updates_until'], false)).'. The versions below are still yours to download.' : 'Updates included until '.h(formatDate($s['updates_until'], false)).'.'; ?></p>
	<?php } ?>
	<?php if(count($s['releases']) === 0){ ?>
		<p class="muted">Nothing to download yet. The first version will be here once it's out.</p>
	<?php }else{ ?>
		<ul class="releases">
			<?php foreach($s['releases'] as $n => $r){ ?>
				<li>
					<div class="release-head">
						<div>
							<strong>Version <?php echo h($r['version']); ?></strong><?php if($n === 0){ ?> <span class="stock-note">Latest</span><?php } ?>
							<div class="stock-note"><?php echo h(formatDate($r['published_at'], false)); ?> · <?php echo h(PouchDownloads::size($r['size_bytes'])); ?></div>
						</div>
						<a class="button<?php echo $n === 0 ? '' : ' button-secondary'; ?>" href="<?php echo h($r['url']); ?>" download>Download<span class="visually-hidden"> <?php echo h($s['name'].' '.$r['version']); ?></span></a>
					</div>
					<?php if($r['notes'] !== null){ ?><details<?php echo $n === 0 ? ' open' : ''; ?>><summary>What's new</summary><?php echo paragraphs($r['notes']); ?></details><?php } ?>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
<?php } ?>
