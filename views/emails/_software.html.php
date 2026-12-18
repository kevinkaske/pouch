<?php foreach($software as $s){ if($s['problem'] !== null){ continue; } $latest = $s['releases'][0] ?? null; ?>
	<p style="margin:16px 0 4px;font-weight:700;"><?php echo h($s['name']); ?></p>
	<p style="margin:0 0 16px;"><?php if($latest !== null){ ?><a href="<?php echo h($latest['url']); ?>">Download version <?php echo h($latest['version']); ?></a> <span style="color:#565F5A;">(<?php echo h(PouchDownloads::size($latest['size_bytes'])); ?>)</span><?php }else{ ?>The first version will be on your order page once it's out.<?php } ?><br><span style="color:#565F5A;font-size:14px;"><?php echo $s['updates_until'] !== null ? 'Updates included until '.h(formatDate($s['updates_until'], false)).'. ' : ''; ?>Sign in with this email address to find every version in <a href="<?php echo h(appUrl('/library')); ?>">your library</a>.</span></p>
	<?php foreach($s['details'] ?? array() as $d){ ?>
		<p style="margin:0 0 12px;"><?php echo h($d['label']); ?>: <code style="font-family:Menlo,Consolas,monospace;font-size:14px;background:#F2F1EC;padding:2px 6px;border-radius:4px;word-break:break-all;"><?php echo h($d['value']); ?></code><?php if($d['hint'] !== ''){ ?><br><span style="color:#565F5A;font-size:14px;"><?php echo h($d['hint']); ?></span><?php } ?></p>
	<?php } ?>
<?php } ?>
