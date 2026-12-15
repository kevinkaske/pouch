Thanks for your order, <?php echo $order['customer_name']; ?>!

We've received order <?php echo $order['number']; ?>.

<?php include __DIR__.'/_items.text.php'; ?> 

<?php include __DIR__.'/_downloads.text.php'; ?>
<?php include __DIR__.'/_software.text.php'; ?>
<?php if($order['status'] === 'paid'){ ?>
We've received your payment, and we'll email you again when your order ships.

<?php }elseif($order['status'] === 'fulfilled' && !$order['requires_shipping']){ ?>
We've received your payment.

<?php }elseif($order['status'] === 'pending' && $order['payment_method'] === 'manual'){ ?>
Payment
<?php echo $settings['payment_instructions']; ?> 

<?php } ?>
View your order: <?php echo $order_url; ?> 

Keep this email: the link above is the only way to view your order, so don't share it.

<?php echo $settings['store_name']; ?> 
