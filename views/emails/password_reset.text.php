Hi <?php echo $admin['name']; ?>,

Someone asked to reset the password for your <?php echo $settings['store_name']; ?> admin account. Choose a new password here:

<?php echo $reset_url; ?> 


The link works once, for <?php echo (int)$minutes; ?> minutes. If you didn't ask for this, ignore this email: your password won't change.
