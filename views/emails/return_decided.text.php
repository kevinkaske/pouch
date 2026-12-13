<?php if($request['status'] === 'approved'){ ?>
Your return is approved


Hi <?php echo $order['customer_name']; ?>, we've approved your return for order <?php echo $order['number']; ?>:

<?php foreach($request['items'] as $item){ ?>
- <?php echo (int)$item['quantity']; ?> x <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?> 
<?php } ?>
<?php if($request['response'] !== null){ ?>

<?php echo $request['response']; ?> 
<?php } ?>

How to send them back:
<?php echo $settings['return_instructions']; ?> 

We'll send <?php echo PouchReturns::refundToLabel($request['refund_to']); ?> once we've received them.
<?php }else{ ?>
About your return


Hi <?php echo $order['customer_name']; ?>, we're sorry, but we can't accept the return you asked for on order <?php echo $order['number']; ?>.
<?php if($request['response'] !== null){ ?>

<?php echo $request['response']; ?> 
<?php } ?>

If you have any questions, reply to this email.
<?php } ?>

View your order: <?php echo $order_url; ?> 


<?php echo $settings['store_name']; ?> 
