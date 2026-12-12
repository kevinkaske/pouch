<?php
$p = $view_data['product'];
$category = $view_data['category'];
$images = $view_data['images'];
$image = productImageUrl($p);
$sold_out = $p['track_inventory'] && (int)$p['inventory'] <= 0;
$max = $p['track_inventory'] ? min(PouchCart::MAX_QUANTITY, max(1, (int)$p['inventory'])) : PouchCart::MAX_QUANTITY;
?>
<nav class="breadcrumb" aria-label="Breadcrumb">
	<a href="<?php echo appUrl('/products'); ?>">Shop</a>
	<?php if($category){ ?> / <a href="<?php echo appUrl('/category/'.$category['slug']); ?>"><?php echo h($category['name']); ?></a><?php } ?>
</nav>
<article class="product-detail">
	<div class="gallery">
		<?php if(count($images) > 0){ $first = $images[0]; ?>
			<img class="product-image" id="gallery-main" src="<?php echo h(appUrl('/'.$first['path'])); ?>" alt="<?php echo h($first['alt_text'] ?: $p['name']); ?>">
			<?php if(count($images) > 1){ ?>
				<ul class="gallery-thumbs" aria-label="More images">
					<?php foreach($images as $i => $img){ $alt = $img['alt_text'] ?: $p['name'].', image '.($i + 1); ?>
						<li><a href="<?php echo h(appUrl('/'.$img['path'])); ?>" data-gallery-image data-alt="<?php echo h($alt); ?>"<?php echo $i === 0 ? ' aria-current="true"' : ''; ?>><img src="<?php echo h(appUrl('/'.$img['path'])); ?>" alt="<?php echo h($alt); ?>" loading="lazy"></a></li>
					<?php } ?>
				</ul>
			<?php } ?>
		<?php }else{ ?>
			<div class="product-image product-image-empty"><?php echo bagIcon(); ?></div>
		<?php } ?>
	</div>
	<div>
		<?php if($p['is_sample']){ ?><p><span class="tag">Sample data</span></p><?php } ?>
		<h1><?php echo h($p['name']); ?></h1>
		<p class="price">
			<?php echo h(money($p['price_cents'])); ?>
			<?php if($p['compare_at_cents']){ ?><s><span class="visually-hidden">was </span><?php echo h(money($p['compare_at_cents'])); ?></s><?php } ?>
		</p>
		<?php if($sold_out){ ?>
			<p class="notice-box">Sold out</p>
		<?php }else{ ?>
			<form class="add-to-cart" method="post" action="<?php echo appUrl('/cart/add'); ?>">
				<?php echo csrfField(); ?>
				<input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
				<div class="field">
					<label for="quantity">Quantity</label>
					<input id="quantity" type="number" name="quantity" value="1" min="1" max="<?php echo (int)$max; ?>" inputmode="numeric">
				</div>
				<button class="button" type="submit">Add to cart</button>
			</form>
			<?php if($p['track_inventory'] && (int)$p['inventory'] <= 5){ ?><p class="stock-note">Only <?php echo (int)$p['inventory']; ?> left</p><?php } ?>
		<?php } ?>
		<div class="description"><?php echo paragraphs($p['description']); ?></div>
		<?php if($p['sku']){ ?><p class="stock-note">SKU <?php echo h($p['sku']); ?></p><?php } ?>
	</div>
</article>
<?php
//Structured data so search engines can show price and availability
$structured = array(
	'@context' => 'https://schema.org',
	'@type' => 'Product',
	'name' => $p['name'],
	'url' => appUrl('/products/'.$p['slug']),
	'offers' => array(
		'@type' => 'Offer',
		'price' => PouchMoney::toDecimalString($p['price_cents']),
		'priceCurrency' => $application_data['settings']['currency'],
		'availability' => $sold_out ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
		'url' => appUrl('/products/'.$p['slug']),
	),
);
if($p['description']){ $structured['description'] = PouchText::excerpt($p['description'], 5000); }
if($p['sku']){ $structured['sku'] = $p['sku']; }
if(count($images) > 0){ $structured['image'] = array_map(function($img){ return appUrl('/'.$img['path']); }, $images); }
?>
<script type="application/ld+json"><?php echo json_encode($structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
