<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;font-variant-numeric:tabular-nums;">
	<?php foreach($items as $item){ ?>
		<tr>
			<td style="padding:8px 0;border-bottom:1px solid #DCDFDC;"><?php echo h($item['name']); ?><?php if($item['variant_name']){ ?> (<?php echo h($item['variant_name']); ?>)<?php } ?> × <?php echo (int)$item['quantity']; ?></td>
			<td align="right" style="padding:8px 0;border-bottom:1px solid #DCDFDC;white-space:nowrap;"><?php echo h(PouchMoney::format($item['line_total_cents'], $order['currency'])); ?></td>
		</tr>
	<?php } ?>
	<tr><td style="padding:8px 0 0;">Subtotal</td><td align="right" style="padding:8px 0 0;"><?php echo h(PouchMoney::format($order['subtotal_cents'], $order['currency'])); ?></td></tr>
	<?php if((int)$order['discount_cents'] > 0){ ?><tr><td>Discount (<?php echo h($order['discount_code']); ?>)</td><td align="right">−<?php echo h(PouchMoney::format($order['discount_cents'], $order['currency'])); ?></td></tr><?php } ?>
	<tr><td>Shipping</td><td align="right"><?php echo (int)$order['shipping_cents'] === 0 ? 'Free' : h(PouchMoney::format($order['shipping_cents'], $order['currency'])); ?></td></tr>
	<?php if((int)$order['tax_cents'] > 0){ ?><tr><td>Tax</td><td align="right"><?php echo h(PouchMoney::format($order['tax_cents'], $order['currency'])); ?></td></tr><?php } ?>
	<tr><td style="padding-top:8px;font-weight:700;">Total</td><td align="right" style="padding-top:8px;font-weight:700;"><?php echo h(PouchMoney::format($order['total_cents'], $order['currency'])); ?></td></tr>
</table>
