New order <?php echo $order['number']; ?> 


<?php echo $order['customer_name']; ?> (<?php echo $order['email']; ?>) placed an order<?php echo $order['status'] === 'pending' ? ', which is awaiting payment' : ($order['status'] === 'paid' ? ' and paid for it' : ''); ?>.

<?php include __DIR__.'/_items.text.php'; ?> 

<?php if($order['notes']){ ?>
Notes from the customer:
<?php echo $order['notes']; ?> 

<?php } ?>
Open the order: <?php echo $admin_url; ?> 
