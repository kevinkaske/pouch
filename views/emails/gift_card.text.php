<?php $amount = PouchMoney::format($card['initial_cents'], $card['currency']); ?>
You have a <?php echo $amount; ?> gift card


Here's a gift card for <?php echo $settings['store_name']; ?>. To spend it, enter this code in your cart:

<?php echo $code; ?> 

<?php if($card['note'] !== null && $card['source'] === 'admin'){ ?>
<?php echo $card['note']; ?> 

<?php } ?>
Start shopping: <?php echo $shop_url; ?> 


Keep this code safe: anyone who has it can spend the card. Anything you don't spend stays on the card for next time.
