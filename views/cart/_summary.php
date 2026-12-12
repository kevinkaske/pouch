<?php
//Order summary box. $view_data['totals'] holds the amounts.
$t = $view_data['totals'];
$settings = $application_data['settings'];
?>
<table>
	<caption class="visually-hidden">Order summary</caption>
	<tr><td>Subtotal</td><td><?php echo h(money($t['subtotal_cents'])); ?></td></tr>
	<?php if(!empty($view_data['discount']) && $t['discount_cents'] > 0){ ?>
		<tr class="discount"><td>Discount <span class="tag"><?php echo h($view_data['discount']['code']); ?></span></td><td>−<?php echo h(money($t['discount_cents'])); ?></td></tr>
	<?php } ?>
	<tr><td>Shipping</td><td><?php echo $t['shipping_cents'] === 0 ? 'Free' : h(money($t['shipping_cents'])); ?></td></tr>
	<?php if((int)$settings['tax_rate_bps'] > 0){ ?>
		<tr><td>Tax (<?php echo h(rtrim(rtrim(PouchSettings::taxRateToString($settings['tax_rate_bps']), '0'), '.')); ?>%)</td><td><?php echo h(money($t['tax_cents'])); ?></td></tr>
	<?php } ?>
	<tr class="grand"><td>Total</td><td><?php echo h(money($t['total_cents'])); ?></td></tr>
</table>
<?php if($settings['free_shipping_over_cents'] !== '' && $t['shipping_cents'] > 0){ ?>
	<p class="stock-note">Free shipping on orders of <?php echo h(money($settings['free_shipping_over_cents'])); ?> or more.</p>
<?php } ?>
