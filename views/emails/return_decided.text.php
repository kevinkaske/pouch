<?php if($request['status'] === 'approved'){ ?>
<?php echo $replacement ? 'Your exchange is approved' : 'Your return is approved'; ?> 


Hi <?php echo $order['customer_name']; ?>, we've approved your <?php echo $replacement ? 'exchange' : 'return'; ?> for order <?php echo $order['number']; ?>:

<?php foreach($request['items'] as $item){ ?>
- <?php echo (int)$item['quantity']; ?> x <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?><?php $for = PouchReturns::exchangeLabel($item); echo $for !== null ? ' for '.$for : ''; ?> 
<?php } ?>
<?php if($request['response'] !== null){ ?>

<?php echo $request['response']; ?> 
<?php } ?>

How to send them back:
<?php echo $settings['return_instructions']; ?> 

<?php if($replacement){ ?>
We're sending your replacement at no charge, as order <?php echo $replacement['number']; ?>: <?php echo $replacement_url; ?> 
<?php if((int)$request['exchange_refund_cents'] > 0){ ?>
We'll refund the <?php echo PouchMoney::format((int)$request['exchange_refund_cents'], $order['currency']); ?> difference once we've received your items.
<?php } ?>
<?php }else{ ?>
We'll send <?php echo PouchReturns::refundToLabel($request['refund_to']); ?> once we've received them.
<?php } ?>
<?php }else{ ?>
About your return


Hi <?php echo $order['customer_name']; ?>, we're sorry, but we can't accept the <?php echo $request['refund_to'] === PouchReturns::EXCHANGE ? 'exchange' : 'return'; ?> you asked for on order <?php echo $order['number']; ?>.
<?php if($request['response'] !== null){ ?>

<?php echo $request['response']; ?> 
<?php } ?>

If you have any questions, reply to this email.
<?php } ?>

View your order: <?php echo $order_url; ?> 


<?php echo $settings['store_name']; ?> 
