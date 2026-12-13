You left something in your cart


Still thinking it over? Your cart at <?php echo $settings['store_name']; ?> is saved:

<?php foreach($lines as $line){ ?>
- <?php echo $line['product']['name']; ?><?php echo $line['variant_name'] ? ' ('.$line['variant_name'].')' : ''; ?> x <?php echo (int)$line['quantity']; ?>: <?php echo PouchMoney::format($line['line_total_cents'], $settings['currency']); ?> 
<?php } ?>

Return to your cart: <?php echo $cart_url; ?> 


Prices and stock are checked again when you come back. This is the only reminder we'll send about this cart.
Stop cart reminders: <?php echo $stop_url; ?> 
