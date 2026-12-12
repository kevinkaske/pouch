<?php
//One product in a grid. Set $card_product before including.
global $card_product;
$p = $card_product;
$image = productImageUrl($p, null, 'small');
$sold_out = $p['track_inventory'] && (int)$p['inventory'] <= 0;
?>
<li class="product-card">
	<a href="<?php echo appUrl('/products/'.$p['slug']); ?>">
		<?php if($image){ ?>
			<img class="product-image" src="<?php echo h($image); ?>"<?php echo imageSizesAttrs($p['image_path'], '(max-width: 520px) 50vw, 280px'); ?> alt="" loading="lazy">
		<?php }else{ ?>
			<div class="product-image product-image-empty"><?php echo bagIcon(); ?></div>
		<?php } ?>
		<p class="product-card-name"><?php echo h($p['name']); ?></p>
		<p class="price">
			<?php echo $p['max_price_cents'] !== null && (int)$p['max_price_cents'] > (int)$p['price_cents'] ? 'From ' : ''; ?><?php echo h(money($p['price_cents'])); ?>
			<?php if($p['compare_at_cents']){ ?><s><span class="visually-hidden">was </span><?php echo h(money($p['compare_at_cents'])); ?></s><?php } ?>
		</p>
		<?php if($sold_out){ ?><p class="stock-note">Sold out</p><?php } ?>
		<?php if($p['is_sample']){ ?><span class="tag">Sample data</span><?php } ?>
	</a>
</li>
