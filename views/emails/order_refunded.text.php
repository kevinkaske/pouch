<?php $amount = PouchMoney::format($refund['amount_cents'], $order['currency']); ?>
<?php if((int)$refund['amount_cents'] > 0){ ?>
You've been refunded <?php echo $amount; ?>


Hi <?php echo $order['customer_name']; ?>, we've refunded <?php echo $amount; ?> for order <?php echo $order['number']; ?>.

<?php if($refund['method'] === PouchRefunds::STORE_CREDIT){ ?>
<?php if($gift_card_code !== null){ ?>
It's store credit on a gift card. Enter this code in your cart to spend it:

<?php echo $gift_card_code; ?> 

Keep this code safe: anyone who has it can spend the credit.
<?php }else{ ?>
It's store credit, added to your gift card ending in <?php echo $gift_card ? $gift_card['last4'] : ''; ?>.<?php if($gift_card){ ?> Its balance is now <?php echo PouchMoney::format($gift_card['balance_cents'], $gift_card['currency']); ?>.<?php } ?> 
<?php } ?>
<?php }elseif($refund['method'] === 'manual'){ ?>
If you have any questions about it, reply to this email.
<?php }else{ ?>
It goes back to the card or account you paid with, and usually shows up within 5 to 10 business days.
<?php } ?>
<?php }else{ ?>
We've received your return


Hi <?php echo $order['customer_name']; ?>, we've received the items below from order <?php echo $order['number']; ?>.
<?php } ?>
<?php if(count($returned) > 0){ ?>

Returned:
<?php foreach($returned as $item){ ?>
- <?php echo (int)$item['quantity']; ?> x <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?> 
<?php } ?>
<?php } ?>

View your order: <?php echo $order_url; ?> 


<?php echo $settings['store_name']; ?>
