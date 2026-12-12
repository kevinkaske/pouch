<?php foreach($items as $item){ ?>
- <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?> x <?php echo (int)$item['quantity']; ?>: <?php echo PouchMoney::format($item['line_total_cents'], $order['currency']); ?> 
<?php } ?>

Subtotal: <?php echo PouchMoney::format($order['subtotal_cents'], $order['currency']); ?> 
<?php if((int)$order['discount_cents'] > 0){ ?>
Discount (<?php echo $order['discount_code']; ?>): -<?php echo PouchMoney::format($order['discount_cents'], $order['currency']); ?> 
<?php } ?>
<?php echo PouchOrders::shippingLabel($order); ?>: <?php echo (int)$order['shipping_cents'] === 0 ? 'Free' : PouchMoney::format($order['shipping_cents'], $order['currency']); ?> 
<?php if((int)$order['tax_cents'] > 0 && !$order['tax_included']){ ?>
<?php echo PouchOrders::taxLabel($order); ?>: <?php echo PouchMoney::format($order['tax_cents'], $order['currency']); ?> 
<?php } ?>
Total: <?php echo PouchMoney::format($order['total_cents'], $order['currency']); ?> 
<?php if((int)$order['tax_cents'] > 0 && $order['tax_included']){ ?>
<?php echo PouchOrders::taxLabel($order); ?>: <?php echo PouchMoney::format($order['tax_cents'], $order['currency']); ?> 
<?php } ?>
