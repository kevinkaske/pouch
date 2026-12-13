<?php if(count($downloads) > 0){ $limit = (int)$settings['download_limit']; $expires = PouchDownloads::expiresAt($order, $settings); ?>
Your downloads:
<?php foreach($downloads as $file){ ?>
- <?php echo $file['name']; ?> (<?php echo PouchDownloads::size($file['size_bytes']); ?>): <?php echo $file['url']; ?> 
<?php } ?>
<?php echo $limit > 0 ? 'Each file can be downloaded '.$limit.' '.($limit === 1 ? 'time' : 'times').'. ' : ''; ?><?php echo $expires !== null ? 'The links work until '.formatDate($expires, false).'. ' : ''; ?>They're also on your order page.

<?php } ?>
