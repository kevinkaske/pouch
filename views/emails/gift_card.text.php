<?php $amount = PouchMoney::format($card['initial_cents'], $card['currency']); ?>
You have a <?php echo $amount; ?> gift card


<?php $purchase = $purchase ?? null; ?>
<?php if($purchase !== null){ ?>
<?php echo $purchase['recipient_name'] !== null ? 'Hi '.$purchase['recipient_name'].', ' : ''; ?><?php echo $purchase['sender_name'] !== null ? $purchase['sender_name'].' sent you' : 'Here\'s'; ?> a gift card for <?php echo $settings['store_name']; ?>.

<?php if($purchase['message'] !== null){ ?>
"<?php echo $purchase['message']; ?>"

<?php } ?>
To spend it, enter this code in your cart:
<?php }else{ ?>
Here's a gift card for <?php echo $settings['store_name']; ?>. To spend it, enter this code in your cart:
<?php } ?>

<?php echo $code; ?> 

<?php if($card['note'] !== null && $card['source'] === 'admin'){ ?>
<?php echo $card['note']; ?> 

<?php } ?>
Start shopping: <?php echo $shop_url; ?> 


Keep this code safe: anyone who has it can spend the card. Anything you don't spend stays on the card for next time.
