<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Return requested for order <?php echo h($order['number']); ?></p>
<p style="margin:0 0 16px;"><?php echo h($order['customer_name']); ?> (<?php echo h($order['email']); ?>) would like to return:</p>
<ul style="margin:0 0 16px;padding-left:20px;">
	<?php foreach($request['items'] as $item){ ?><li><?php echo (int)$item['quantity']; ?> × <?php echo h($item['name']); ?><?php echo $item['variant_name'] ? ' ('.h($item['variant_name']).')' : ''; ?><?php $for = PouchReturns::exchangeLabel($item); echo $for !== null ? ' for '.h($for) : ''; ?></li><?php } ?>
</ul>
<p style="margin:0 0 8px;font-weight:700;">Reason</p>
<p style="margin:0 0 16px;"><?php echo nl2br(h($request['reason'])); ?></p>
<p style="margin:0 0 16px;">They'd like <?php echo h(PouchReturns::refundToLabel($request['refund_to'])); ?>. Approve or decline it on the order page.</p>
<?php $button_url = $admin_url; $button_label = 'Review the return'; include __DIR__.'/_button.html.php'; ?>
