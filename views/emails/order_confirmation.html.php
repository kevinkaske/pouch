<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Thanks for your order, <?php echo h($order['customer_name']); ?>!</p>
<p style="margin:0 0 16px;">We've received order <strong><?php echo h($order['number']); ?></strong>.</p>
<?php include __DIR__.'/_items.html.php'; ?>
<?php include __DIR__.'/_downloads.html.php'; ?>
<?php include __DIR__.'/_software.html.php'; ?>
<?php if($order['status'] === 'paid'){ ?>
	<p style="margin:16px 0 0;">We've received your payment, and we'll email you again when your order ships.</p>
<?php }elseif($order['status'] === 'fulfilled' && !$order['requires_shipping']){ ?>
	<p style="margin:16px 0 0;">We've received your payment.</p>
<?php }elseif($order['status'] === 'pending' && $order['payment_method'] === 'manual'){ ?>
	<p style="margin:16px 0 0;font-weight:700;">Payment</p>
	<?php echo paragraphs($settings['payment_instructions']); ?>
<?php } ?>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Keep this email: the link above is the only way to view your order, so don't share it.</p>
