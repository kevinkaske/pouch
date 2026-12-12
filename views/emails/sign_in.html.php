<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Sign in to <?php echo h($settings['store_name']); ?></p>
<p style="margin:0 0 16px;">Use this button to sign in and see your orders and saved address.</p>
<?php $button_url = $sign_in_url; $button_label = 'Sign in'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">The link works once, for <?php echo (int)$minutes; ?> minutes. If you didn't ask for it, ignore this email: nobody can sign in without it.</p>
