<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Your downloads are ready</p>
<p style="margin:0 0 16px;">Hi <?php echo h($order['customer_name']); ?>, we've received your payment for order <strong><?php echo h($order['number']); ?></strong>.</p>
<?php include __DIR__.'/_downloads.html.php'; ?>
<?php include __DIR__.'/_software.html.php'; ?>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Keep this email private: anyone with these links can download your files.</p>
