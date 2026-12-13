<?php if($request['status'] === 'approved'){ ?>
	<p style="margin:0 0 16px;font-size:20px;font-weight:700;"><?php echo $replacement ? 'Your exchange is approved' : 'Your return is approved'; ?></p>
	<p style="margin:0 0 16px;">Hi <?php echo h($order['customer_name']); ?>, we've approved your <?php echo $replacement ? 'exchange' : 'return'; ?> for order <strong><?php echo h($order['number']); ?></strong>:</p>
	<ul style="margin:0 0 16px;padding-left:20px;">
		<?php foreach($request['items'] as $item){ ?><li><?php echo (int)$item['quantity']; ?> × <?php echo h($item['name']); ?><?php echo $item['variant_name'] ? ' ('.h($item['variant_name']).')' : ''; ?><?php $for = PouchReturns::exchangeLabel($item); echo $for !== null ? ' for '.h($for) : ''; ?></li><?php } ?>
	</ul>
	<?php if($request['response'] !== null){ ?><p style="margin:0 0 16px;"><?php echo nl2br(h($request['response'])); ?></p><?php } ?>
	<p style="margin:0 0 8px;font-weight:700;">How to send them back</p>
	<p style="margin:0 0 16px;"><?php echo nl2br(h($settings['return_instructions'])); ?></p>
	<?php if($replacement){ ?>
		<p style="margin:0 0 16px;">We're sending your replacement at no charge, as order <a href="<?php echo h($replacement_url); ?>"><?php echo h($replacement['number']); ?></a>.<?php echo (int)$request['exchange_refund_cents'] > 0 ? ' We\'ll refund the '.h(PouchMoney::format((int)$request['exchange_refund_cents'], $order['currency'])).' difference once we\'ve received your items.' : ''; ?></p>
	<?php }else{ ?>
		<p style="margin:0 0 16px;">We'll send <?php echo h(PouchReturns::refundToLabel($request['refund_to'])); ?> once we've received them.</p>
	<?php } ?>
<?php }else{ ?>
	<p style="margin:0 0 16px;font-size:20px;font-weight:700;">About your return</p>
	<p style="margin:0 0 16px;">Hi <?php echo h($order['customer_name']); ?>, we're sorry, but we can't accept the <?php echo $request['refund_to'] === PouchReturns::EXCHANGE ? 'exchange' : 'return'; ?> you asked for on order <strong><?php echo h($order['number']); ?></strong>.</p>
	<?php if($request['response'] !== null){ ?><p style="margin:0 0 16px;"><?php echo nl2br(h($request['response'])); ?></p><?php } ?>
	<p style="margin:0 0 16px;">If you have any questions, reply to this email.</p>
<?php } ?>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
