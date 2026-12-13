Return requested for order <?php echo $order['number']; ?> 


<?php echo $order['customer_name']; ?> (<?php echo $order['email']; ?>) would like to return:

<?php foreach($request['items'] as $item){ ?>
- <?php echo (int)$item['quantity']; ?> x <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?><?php $for = PouchReturns::exchangeLabel($item); echo $for !== null ? ' for '.$for : ''; ?> 
<?php } ?>

Reason: <?php echo $request['reason']; ?> 

They'd like <?php echo PouchReturns::refundToLabel($request['refund_to']); ?>. Approve or decline it on the order page:

<?php echo $admin_url; ?> 
