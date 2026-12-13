<?php $amount = PouchMoney::format($refund['amount_cents'], $order['currency']); ?>
<?php if((int)$refund['amount_cents'] > 0){ ?>
	<p style="margin:0 0 16px;font-size:20px;font-weight:700;">You've been refunded <?php echo h($amount); ?></p>
	<p style="margin:0 0 16px;">Hi <?php echo h($order['customer_name']); ?>, we've refunded <strong><?php echo h($amount); ?></strong> for order <strong><?php echo h($order['number']); ?></strong>.</p>
	<?php if($refund['method'] === PouchRefunds::STORE_CREDIT){ ?>
		<?php if($gift_card_code !== null){ ?>
			<p style="margin:0 0 16px;">It's store credit on a gift card. Enter this code in your cart to spend it:</p>
			<p style="margin:0 0 16px;font-size:20px;font-weight:700;font-family:ui-monospace,Menlo,Consolas,monospace;letter-spacing:1px;"><?php echo h($gift_card_code); ?></p>
			<p style="margin:0 0 16px;">Keep this code safe: anyone who has it can spend the credit.</p>
		<?php }else{ ?>
			<p style="margin:0 0 16px;">It's store credit, added to your gift card ending in <?php echo h($gift_card ? $gift_card['last4'] : ''); ?>.<?php if($gift_card){ ?> Its balance is now <?php echo h(PouchMoney::format($gift_card['balance_cents'], $gift_card['currency'])); ?>.<?php } ?></p>
		<?php } ?>
	<?php }elseif($refund['method'] === 'manual'){ ?>
		<p style="margin:0 0 16px;">If you have any questions about it, reply to this email.</p>
	<?php }else{ ?>
		<p style="margin:0 0 16px;">It goes back to the card or account you paid with, and usually shows up within 5 to 10 business days.</p>
	<?php } ?>
<?php }else{ ?>
	<p style="margin:0 0 16px;font-size:20px;font-weight:700;">We've received your return</p>
	<p style="margin:0 0 16px;">Hi <?php echo h($order['customer_name']); ?>, we've received the items below from order <strong><?php echo h($order['number']); ?></strong>.</p>
<?php } ?>
<?php if(count($returned) > 0){ ?>
	<p style="margin:0 0 8px;font-weight:700;">Returned</p>
	<ul style="margin:0 0 16px;padding-left:20px;">
		<?php foreach($returned as $item){ ?><li><?php echo (int)$item['quantity']; ?> × <?php echo h($item['name']); ?><?php echo $item['variant_name'] ? ' ('.h($item['variant_name']).')' : ''; ?></li><?php } ?>
	</ul>
<?php } ?>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
