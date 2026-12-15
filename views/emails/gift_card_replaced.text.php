A new code for your gift card

Here's a new code for your <?php echo $settings['store_name']; ?> gift card. If you were sent a code before, it no longer works:

<?php echo $code; ?> 

<?php if($purchase !== null && $purchase['sender_name'] !== null){ ?>
The card is a gift from <?php echo $purchase['sender_name']; ?>.

<?php } ?>
<?php if($purchase !== null && $purchase['message'] !== null){ ?>
"<?php echo $purchase['message']; ?>"

<?php } ?>
The card's balance is <?php echo PouchMoney::format($card['balance_cents'], $card['currency']); ?>. To spend it, enter the code in your cart.

Start shopping: <?php echo $shop_url; ?> 

Keep this code safe: anyone who has it can spend the card.
