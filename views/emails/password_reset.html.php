<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Reset your password</p>
<p style="margin:0 0 16px;">Hi <?php echo h($admin['name']); ?>, someone asked to reset the password for your <?php echo h($settings['store_name']); ?> admin account.</p>
<?php $button_url = $reset_url; $button_label = 'Choose a new password'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">The link works once, for <?php echo (int)$minutes; ?> minutes. If you didn't ask for this, ignore this email: your password won't change.</p>
