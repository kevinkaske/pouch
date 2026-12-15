<p style="margin:0 0 16px;font-size:20px;font-weight:700;">A new code for your gift card</p>
<p style="margin:0 0 16px;">Here's a new code for your <?php echo h($settings['store_name']); ?> gift card. If you were sent a code before, it no longer works:</p>
<p style="margin:0 0 16px;font-size:20px;font-weight:700;font-family:ui-monospace,Menlo,Consolas,monospace;letter-spacing:1px;"><?php echo h($code); ?></p>
<?php if($purchase !== null && $purchase['sender_name'] !== null){ ?><p style="margin:0 0 16px;">The card is a gift from <?php echo h($purchase['sender_name']); ?>.</p><?php } ?>
<?php if($purchase !== null && $purchase['message'] !== null){ ?><blockquote style="margin:0 0 16px;padding:12px 16px;border-left:3px solid #DCDFDC;"><?php echo nl2br(h($purchase['message'])); ?></blockquote><?php } ?>
<p style="margin:0 0 16px;">The card's balance is <?php echo h(PouchMoney::format($card['balance_cents'], $card['currency'])); ?>. To spend it, enter the code in your cart.</p>
<?php $button_url = $shop_url; $button_label = 'Start shopping'; include __DIR__.'/_button.html.php'; ?>
<p style="margin:0;color:#565F5A;font-size:14px;">Keep this code safe: anyone who has it can spend the card.</p>
