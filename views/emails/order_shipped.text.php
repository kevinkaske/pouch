Your order is on its way

Good news, <?php echo $order['customer_name']; ?>: order <?php echo $order['number']; ?> has shipped.

<?php if($order['tracking_number']){ ?>
<?php echo $order['tracking_carrier'] ? $order['tracking_carrier'].' tracking number' : 'Tracking number'; ?>: <?php echo $order['tracking_number']; ?> 

<?php if($order['tracking_url']){ ?>Track it: <?php echo $order['tracking_url']; ?> 

<?php } ?>
<?php } ?>
<?php include __DIR__.'/_items.text.php'; ?> 


View your order: <?php echo $order_url; ?> 


<?php echo $settings['store_name']; ?> 
