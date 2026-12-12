Thanks for your order, <?php echo $order['customer_name']; ?>!

We've received order <?php echo $order['number']; ?>.

<?php include __DIR__.'/_items.text.php'; ?> 

<?php if($order['status'] === 'pending'){ ?>
Payment
<?php echo $settings['payment_instructions']; ?> 

<?php } ?>
View your order: <?php echo $order_url; ?> 

Keep this email: the link above is the only way to view your order, so don't share it.

<?php echo $settings['store_name']; ?> 
