<?php $to = $purchase['recipient_name'] !== null ? $purchase['recipient_name'] : $purchase['recipient_email']; $amount = PouchMoney::format($purchase['amount_cents'], $order['currency']); ?>
<p style="margin:0 0 16px;font-size:20px;font-weight:700;">Your gift card was sent</p>
<p style="margin:0 0 16px;">We emailed <?php echo (int)$purchase['quantity'] === 1 ? 'a '.h($amount).' gift card' : (int)$purchase['quantity'].' gift cards of '.h($amount).' each'; ?> from order <strong><?php echo h($order['number']); ?></strong> to <?php echo h($to); ?> (<?php echo h($purchase['recipient_email']); ?>).</p>
<p style="margin:0 0 16px;">For their safety, the code is only in their email. If they can't find it, ask them to check their spam folder, or contact us.</p>
<?php $button_url = $order_url; $button_label = 'View your order'; include __DIR__.'/_button.html.php'; ?>
