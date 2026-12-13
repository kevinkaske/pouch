<?php foreach($items as $item){ ?>
- <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?> x <?php echo (int)$item['quantity']; ?>: <?php echo PouchMoney::format($item['line_total_cents'], $order['currency']); ?> 
<?php } ?>

Subtotal: <?php echo PouchMoney::format($order['subtotal_cents'], $order['currency']); ?> 
<?php if((int)$order['discount_cents'] > 0){ ?>
Discount (<?php echo $order['discount_code']; ?>): -<?php echo PouchMoney::format($order['discount_cents'], $order['currency']); ?> 
<?php } ?>
<?php if($order['requires_shipping']){ ?>
<?php echo PouchOrders::shippingLabel($order); ?>: <?php echo (int)$order['shipping_cents'] === 0 ? 'Free' : PouchMoney::format($order['shipping_cents'], $order['currency']); ?> 
<?php } ?>
<?php if((int)$order['tax_cents'] > 0 && !$order['tax_included']){ ?>
<?php echo PouchOrders::taxLabel($order); ?>: <?php echo PouchMoney::format($order['tax_cents'], $order['currency']); ?> 
<?php } ?>
Total: <?php echo PouchMoney::format($order['total_cents'], $order['currency']); ?> 
<?php if((int)$order['tax_cents'] > 0 && $order['tax_included']){ ?>
<?php echo PouchOrders::taxLabel($order); ?>: <?php echo PouchMoney::format($order['tax_cents'], $order['currency']); ?> 
<?php } ?>
<?php if((int)$order['gift_card_cents'] > 0){ ?>
Gift card: -<?php echo PouchMoney::format($order['gift_card_cents'], $order['currency']); ?> 
<?php if(PouchOrders::due($order) > 0){ ?>
<?php echo $order['status'] === 'pending' ? 'Left to pay' : 'Paid'; ?>: <?php echo PouchMoney::format(PouchOrders::due($order), $order['currency']); ?> 
<?php } ?>
<?php } ?>
