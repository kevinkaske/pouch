Running low

A new order brought <?php echo count($items) === 1 ? 'this item' : 'these items'; ?> down to <?php echo (int)$threshold; ?> or fewer in stock:

<?php foreach($items as $item){ ?>
- <?php echo $item['name']; ?><?php echo $item['variant_name'] ? ' ('.$item['variant_name'].')' : ''; ?>: <?php echo (int)$item['inventory'] <= 0 ? 'Sold out' : (int)$item['inventory'].' left'; ?> 
<?php } ?>

Update stock: <?php echo appUrl('/admin/products/edit/'.(int)$items[0]['product_id']); ?> 

Turn these emails off in Settings → Inventory.
