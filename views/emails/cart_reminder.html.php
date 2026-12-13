<p style="margin:0 0 16px;font-size:20px;font-weight:700;">You left something in your cart</p>
<p style="margin:0 0 16px;">Still thinking it over? Your cart at <?php echo h($settings['store_name']); ?> is saved:</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 16px;font-variant-numeric:tabular-nums;">
	<?php foreach($lines as $line){ ?>
		<tr>
			<td style="padding:8px 0;border-bottom:1px solid #DCDFDC;"><?php echo h($line['product']['name']); ?><?php if($line['variant_name']){ ?> (<?php echo h($line['variant_name']); ?>)<?php } ?> × <?php echo (int)$line['quantity']; ?></td>
			<td align="right" style="padding:8px 0;border-bottom:1px solid #DCDFDC;white-space:nowrap;"><?php echo h(PouchMoney::format($line['line_total_cents'], $settings['currency'])); ?></td>
		</tr>
	<?php } ?>
</table>
<?php $button_url = $cart_url; $button_label = 'Return to your cart'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Prices and stock are checked again when you come back. This is the only reminder we'll send about this cart. <a href="<?php echo h($stop_url); ?>" style="color:#565F5A;">Stop cart reminders</a></p>
