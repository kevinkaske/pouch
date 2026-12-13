<p style="margin:0 0 16px;font-size:20px;font-weight:700;">New review of <?php echo h($review['product_name']); ?></p>
<p style="margin:0 0 16px;"><?php echo h($review['name']); ?> (<?php echo h($review['email']); ?>) gave it <?php echo (int)$review['rating']; ?> out of 5 stars<?php echo $review['order_number'] !== null ? ', from order '.h($review['order_number']) : ''; ?>.</p>
<?php if($review['title'] !== null){ ?><p style="margin:0 0 8px;font-weight:700;"><?php echo h($review['title']); ?></p><?php } ?>
<p style="margin:0 0 16px;"><?php echo nl2br(h($review['body'])); ?></p>
<p style="margin:0 0 16px;">It shows on the product page once you approve it.</p>
<?php $button_url = $admin_url; $button_label = 'Approve or reject it'; include __DIR__.'/_button.html.php'; ?>
