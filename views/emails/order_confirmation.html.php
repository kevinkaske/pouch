<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Thanks for your order, <?php echo h($order['customer_name']); ?>!</p>
<p style="margin:0 0 16px;">We've received order <strong><?php echo h($order['number']); ?></strong>.</p>
<?php include __DIR__.'/_items.html.php'; ?>
<?php if($order['status'] === 'pending'){ ?>
	<p style="margin:16px 0 0;font-weight:700;">Payment</p>
	<?php echo paragraphs($settings['payment_instructions']); ?>
<?php } ?>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Keep this email: the link above is the only way to view your order, so don't share it.</p>
