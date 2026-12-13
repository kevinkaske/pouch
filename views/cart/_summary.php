<?php
//Order summary box. $view_data['totals'] holds the amounts. On the cart page
//there's no address yet, so shipping and tax wait for checkout.
$t = $view_data['totals'];
$currency = $application_data['settings']['currency'];
$at_checkout = array_key_exists('rates', $view_data);
//No percentage when the order mixes rates (tax classes)
$tax_label = $t['tax_name'] !== null ? h($t['tax_name']).((int)$t['tax_rate_bps'] > 0 ? ' ('.h(PouchTaxes::percent($t['tax_rate_bps'])).')' : '') : '';
?>
<div id="order-summary">
<table>
	<caption class="visually-hidden">Order summary</caption>
	<tr><td>Subtotal</td><td><?php echo h(money($t['subtotal_cents'])); ?></td></tr>
	<?php if(!empty($view_data['discount']) && $t['discount_cents'] > 0){ ?>
		<tr class="discount"><td>Discount <span class="tag"><?php echo h($view_data['discount']['code']); ?></span></td><td>−<?php echo h(money($t['discount_cents'])); ?></td></tr>
	<?php } ?>
	<?php if($at_checkout){ ?>
		<?php if($view_data['needs_shipping'] ?? true){ ?><tr><td>Shipping<?php if($t['shipping_rate_name'] !== null){ ?> <span class="muted">(<?php echo h($t['shipping_rate_name']); ?>)</span><?php } ?></td><td><?php echo $view_data['rate'] === null ? '—' : ($t['shipping_cents'] === 0 ? 'Free' : h(money($t['shipping_cents']))); ?></td></tr><?php } ?>
		<?php if($t['tax_cents'] > 0 && !$t['tax_included']){ ?>
			<tr><td><?php echo $tax_label; ?></td><td><?php echo h(money($t['tax_cents'])); ?></td></tr>
		<?php } ?>
	<?php } ?>
	<tr class="grand"><td><?php echo $at_checkout ? 'Total' : 'Total before shipping'; ?></td><td><?php echo h(money($t['total_cents'])); ?></td></tr>
	<?php if($at_checkout && $t['tax_included']){ ?>
		<tr class="included"><td>Includes <?php echo $tax_label; ?></td><td><?php echo h(money($t['tax_cents'])); ?></td></tr>
	<?php } ?>
	<?php if($at_checkout && !empty($view_data['gift_card']) && $t['gift_card_cents'] > 0){ ?>
		<tr class="discount"><td>Gift card <span class="tag"><?php echo h(PouchGiftCards::label($view_data['gift_card'])); ?></span></td><td>−<?php echo h(money($t['gift_card_cents'])); ?></td></tr>
		<tr class="grand"><td>To pay</td><td><?php echo h(money($t['due_cents'])); ?></td></tr>
	<?php } ?>
</table>
<?php if(!$at_checkout){ ?>
	<p class="stock-note">Shipping<?php echo $application_data['settings']['prices_include_tax'] === '1' ? '' : ' and tax'; ?> are worked out at checkout from your address.</p>
<?php } ?>
</div>
