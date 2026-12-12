<p style="margin:0 0 16px;font-size:20px;font-weight:700;">New order <?php echo h($order['number']); ?></p>
<p style="margin:0 0 16px;"><?php echo h($order['customer_name']); ?> (<?php echo h($order['email']); ?>) placed an order<?php echo $order['status'] === 'pending' ? ', which is awaiting payment' : ($order['status'] === 'paid' ? ' and paid for it' : ''); ?>.</p>
<?php include __DIR__.'/_items.html.php'; ?>
<?php if($order['notes']){ ?><p style="margin:16px 0 0;font-weight:700;">Notes from the customer</p><?php echo paragraphs($order['notes']); ?><?php } ?>
<?php $button_url = $admin_url; $button_label = 'Open the order'; include __DIR__.'/_button.html.php'; ?>
