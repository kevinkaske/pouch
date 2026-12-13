<?php $to = $purchase['recipient_name'] !== null ? $purchase['recipient_name'] : $purchase['recipient_email']; $amount = PouchMoney::format($purchase['amount_cents'], $order['currency']); ?>
Your gift card was sent


We emailed <?php echo (int)$purchase['quantity'] === 1 ? 'a '.$amount.' gift card' : (int)$purchase['quantity'].' gift cards of '.$amount.' each'; ?> from order <?php echo $order['number']; ?> to <?php echo $to; ?> (<?php echo $purchase['recipient_email']; ?>).

For their safety, the code is only in their email. If they can't find it, ask them to check their spam folder, or contact us.

View your order: <?php echo $order_url; ?> 

<?php echo $settings['store_name']; ?> 
