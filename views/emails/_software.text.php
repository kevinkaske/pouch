<?php foreach($software as $s){ if($s['problem'] !== null){ continue; } $latest = $s['releases'][0] ?? null; ?>
<?php echo $s['name']; ?>: <?php echo $latest !== null ? 'download version '.$latest['version'].' ('.PouchDownloads::size($latest['size_bytes']).'): '.$latest['url'] : 'the first version will be on your order page once it\'s out.'; ?> 
<?php echo $s['updates_until'] !== null ? 'Updates included until '.formatDate($s['updates_until'], false).'. ' : ''; ?>Every version is in your library (sign in with this email address): <?php echo appUrl('/library'); ?> 
<?php foreach($s['details'] ?? array() as $d){ ?>
<?php echo $d['label']; ?>: <?php echo $d['value']; ?> 
<?php if($d['hint'] !== ''){ echo $d['hint']; ?> 
<?php } } ?>

<?php } ?>
