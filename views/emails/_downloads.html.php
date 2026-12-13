<?php if(count($downloads) > 0){ $limit = (int)$settings['download_limit']; $expires = PouchDownloads::expiresAt($order, $settings); ?>
	<p style="margin:16px 0 8px;font-weight:700;">Your downloads</p>
	<ul style="margin:0 0 8px;padding-left:20px;">
		<?php foreach($downloads as $file){ ?><li style="margin-bottom:4px;"><a href="<?php echo h($file['url']); ?>"><?php echo h($file['name']); ?></a> <span style="color:#565F5A;">(<?php echo h(PouchDownloads::size($file['size_bytes'])); ?>)</span></li><?php } ?>
	</ul>
	<p style="margin:0 0 16px;color:#565F5A;font-size:14px;"><?php echo $limit > 0 ? 'Each file can be downloaded '.$limit.' '.($limit === 1 ? 'time' : 'times').'. ' : ''; ?><?php echo $expires !== null ? 'The links work until '.h(formatDate($expires, false)).'. ' : ''; ?>They're also on your order page.</p>
<?php } ?>
