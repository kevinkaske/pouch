How was your order?


Hi <?php echo $order['customer_name']; ?>, we hope you're enjoying what you got from <?php echo $settings['store_name']; ?> (order <?php echo $order['number']; ?>). Would you tell other shoppers what you think?

<?php foreach($products as $product){ ?>
- <?php echo $product['name']; ?> 
<?php } ?>

It only takes a minute. We'll only email you about this order once.

Write a review: <?php echo $review_url; ?> 


<?php echo $settings['store_name']; ?> 
