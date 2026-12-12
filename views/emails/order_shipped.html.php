<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Your order is on its way</p>
<p style="margin:0 0 16px;">Good news, <?php echo h($order['customer_name']); ?>: order <strong><?php echo h($order['number']); ?></strong> has shipped.</p>
<?php if($order['tracking_number']){ ?>
	<p style="margin:0 0 16px;"><?php echo $order['tracking_carrier'] ? h($order['tracking_carrier']).' tracking number' : 'Tracking number'; ?>:
	<?php echo $order['tracking_url'] ? '<a href="'.h($order['tracking_url']).'" style="color:{{accent}};">'.h($order['tracking_number']).'</a>' : '<strong>'.h($order['tracking_number']).'</strong>'; ?></p>
<?php } ?>
<?php include __DIR__.'/_items.html.php'; ?>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
