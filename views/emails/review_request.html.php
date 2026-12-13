<p style="margin:0 0 16px;font-size:20px;font-weight:700;">How was your order?</p>
<p style="margin:0 0 16px;">Hi <?php echo h($order['customer_name']); ?>, we hope you're enjoying what you got from <?php echo h($settings['store_name']); ?> (order <strong><?php echo h($order['number']); ?></strong>). Would you tell other shoppers what you think?</p>
<ul style="margin:0 0 16px;padding-left:20px;">
	<?php foreach($products as $product){ ?><li><?php echo h($product['name']); ?></li><?php } ?>
</ul>
<p style="margin:0 0 16px;">It only takes a minute. We'll only email you about this order once.</p>
<?php $button_url = $review_url; $button_label = 'Write a review'; include __DIR__.'/_button.html.php'; ?>
