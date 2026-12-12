<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Running low</p>
<p style="margin:0 0 16px;">A new order brought <?php echo count($items) === 1 ? 'this item' : 'these items'; ?> down to <?php echo (int)$threshold; ?> or fewer in stock:</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 16px;">
	<?php foreach($items as $item){ ?>
		<tr>
			<td style="padding:8px 0;border-bottom:1px solid #DCDFDC;"><?php echo h($item['name']); ?><?php if($item['variant_name']){ ?> (<?php echo h($item['variant_name']); ?>)<?php } ?></td>
			<td align="right" style="padding:8px 0;border-bottom:1px solid #DCDFDC;white-space:nowrap;font-weight:600;"><?php echo (int)$item['inventory'] <= 0 ? 'Sold out' : (int)$item['inventory'].' left'; ?></td>
		</tr>
	<?php } ?>
</table>
<?php $button_url = appUrl('/admin/products/edit/'.(int)$items[0]['product_id']); $button_label = 'Update stock'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Turn these emails off in Settings → Inventory.</p>
