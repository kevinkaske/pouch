New review of <?php echo $review['product_name']; ?> 


<?php echo $review['name']; ?> (<?php echo $review['email']; ?>) gave it <?php echo (int)$review['rating']; ?> out of 5 stars<?php echo $review['order_number'] !== null ? ', from order '.$review['order_number'] : ''; ?>.

<?php if($review['title'] !== null){ ?>
<?php echo $review['title']; ?> 

<?php } ?>
<?php echo $review['body']; ?> 

It shows on the product page once you approve it:

<?php echo $admin_url; ?> 
