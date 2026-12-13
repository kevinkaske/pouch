<?php $amount = PouchMoney::format($card['initial_cents'], $card['currency']); ?>
<p style="margin:0 0 16px;font-size:20px;font-weight:700;">You have a <?php echo h($amount); ?> gift card</p>
<p style="margin:0 0 16px;">Here's a gift card for <?php echo h($settings['store_name']); ?>. To spend it, enter this code in your cart:</p>
<p style="margin:0 0 16px;font-size:20px;font-weight:700;font-family:ui-monospace,Menlo,Consolas,monospace;letter-spacing:1px;"><?php echo h($code); ?></p>
<?php if($card['note'] !== null && $card['source'] === 'admin'){ ?><p style="margin:0 0 16px;"><?php echo nl2br(h($card['note'])); ?></p><?php } ?>
<?php $button_url = $shop_url; $button_label = 'Start shopping'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Keep this code safe: anyone who has it can spend the card. Anything you don't spend stays on the card for next time.</p>
