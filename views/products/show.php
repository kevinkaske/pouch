<?php
$p = $view_data['product'];
$category = $view_data['category'];
$images = $view_data['images'];
$options = $view_data['options'];
$variants = $view_data['variants'];
$v = $view_data['selected'];
$has_options = count($options) > 0;
//What's for sale: the selected variant, or the product itself
$current = $v ?? $p;
$stock = (int)$current['inventory'];
$sold_out = $has_options ? ($v === null || ($p['track_inventory'] && $stock <= 0)) : ($p['track_inventory'] && $stock <= 0);
$max = $p['track_inventory'] ? min(PouchCart::MAX_QUANTITY, max(1, $stock)) : PouchCart::MAX_QUANTITY;
$stock_note = function($inventory) use ($p){
	return $p['track_inventory'] && $inventory > 0 && $inventory <= 5 ? 'Only '.$inventory.' left' : '';
};
$main_image = $v && $v['image_path'] ? array('path' => $v['image_path'], 'alt_text' => $v['image_alt']) : ($images[0] ?? null);
?>
<nav class="breadcrumb" aria-label="Breadcrumb">
	<a href="<?php echo appUrl('/products'); ?>">Shop</a>
	<?php if($category){ ?> / <a href="<?php echo appUrl('/category/'.$category['slug']); ?>"><?php echo h($category['name']); ?></a><?php } ?>
</nav>
<article class="product-detail">
	<div class="gallery">
		<?php if($main_image !== null){ ?>
			<img class="product-image" id="gallery-main" src="<?php echo h(imageUrl($main_image['path'], 'large')); ?>" alt="<?php echo h($main_image['alt_text'] ?: $p['name']); ?>">
			<?php if(count($images) > 1){ ?>
				<ul class="gallery-thumbs" aria-label="More images">
					<?php foreach($images as $i => $img){ $alt = $img['alt_text'] ?: $p['name'].', image '.($i + 1); ?>
						<li><a href="<?php echo h(imageUrl($img['path'], 'large')); ?>" data-gallery-image data-alt="<?php echo h($alt); ?>"<?php echo $i === 0 ? ' aria-current="true"' : ''; ?>><img src="<?php echo h(imageUrl($img['path'], 'small')); ?>" alt="<?php echo h($alt); ?>" loading="lazy"></a></li>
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
		<?php if($view_data['reviews_on'] && (int)$p['review_count'] > 0){ ?>
			<p class="rating-summary"><a href="#reviews"><?php echo ratingStars(PouchReviews::average($p)); ?> <?php echo h(number_format(PouchReviews::average($p), 1)); ?> · <?php echo (int)$p['review_count']; ?> <?php echo (int)$p['review_count'] === 1 ? 'review' : 'reviews'; ?></a></p>
		<?php } ?>
		<p class="price" aria-live="polite">
			<span data-variant-price><?php echo h(money($current['price_cents'])); ?></span>
			<s data-variant-compare<?php echo $current['compare_at_cents'] ? '' : ' hidden'; ?>><span class="visually-hidden">was </span><span><?php echo $current['compare_at_cents'] ? h(money($current['compare_at_cents'])) : ''; ?></span></s>
		</p>
		<?php if(!$has_options && $sold_out){ ?>
			<p class="notice-box">Sold out</p>
		<?php }else{ ?>
			<?php
			$variant_data = array_map(function($variant) use ($p, $stock_note){
				$in_stock = !$p['track_inventory'] || (int)$variant['inventory'] > 0;
				return array(
					'id' => (int)$variant['id'],
					'options' => array_values(array_filter(array($variant['option1'], $variant['option2'], $variant['option3']), function($o){ return $o !== null; })),
					'price' => money($variant['price_cents']),
					'compare' => $variant['compare_at_cents'] ? money($variant['compare_at_cents']) : '',
					'soldOut' => !$in_stock,
					'max' => $p['track_inventory'] ? min(PouchCart::MAX_QUANTITY, max(1, (int)$variant['inventory'])) : PouchCart::MAX_QUANTITY,
					'note' => $stock_note((int)$variant['inventory']),
					'sku' => (string)$variant['sku'],
					'image' => $variant['image_path'] ? imageUrl($variant['image_path'], 'large') : '',
					'imageAlt' => $variant['image_alt'] ?: $p['name'],
				);
			}, $variants);
			?>
			<form class="add-to-cart" method="post" action="<?php echo appUrl('/cart/add'); ?>"<?php if($has_options){ ?> data-variants="<?php echo h(json_encode($variant_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?>"<?php } ?>>
				<?php echo csrfField(); ?>
				<input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
				<?php if($has_options){ ?>
					<div class="product-options">
						<?php foreach($options as $i => $option){ $chosen = $v ? $v['option'.($i + 1)] : null; ?>
							<div class="field">
								<label for="option-<?php echo (int)$i; ?>"><?php echo h($option['name']); ?></label>
								<select id="option-<?php echo (int)$i; ?>" name="option[]">
									<?php foreach($option['values'] as $value){ ?>
										<option value="<?php echo h($value); ?>"<?php echo $chosen === $value ? ' selected' : ''; ?>><?php echo h($value); ?></option>
									<?php } ?>
								</select>
							</div>
						<?php } ?>
					</div>
				<?php } ?>
				<?php if($p['is_gift_card']){ $gf = $view_data['gift_form']['fields']; $ge = $view_data['gift_form']['errors']; ?>
					<fieldset class="gift-card-fields">
						<legend>Who's it for?</legend>
						<div class="field">
							<label for="field-recipient_email">Recipient's email</label>
							<input id="field-recipient_email" type="email" name="recipient_email" value="<?php echo h($gf['recipient_email'] ?? ''); ?>" autocomplete="off" required maxlength="190"<?php echo fieldErrorAttrs($ge, 'recipient_email'); ?>>
							<?php echo fieldError($ge, 'recipient_email'); ?>
						</div>
						<div class="field">
							<label for="field-recipient_name">Recipient's name <span class="muted">(optional)</span></label>
							<input id="field-recipient_name" type="text" name="recipient_name" value="<?php echo h($gf['recipient_name'] ?? ''); ?>" autocomplete="off" maxlength="120"<?php echo fieldErrorAttrs($ge, 'recipient_name'); ?>>
							<?php echo fieldError($ge, 'recipient_name'); ?>
						</div>
						<div class="field">
							<label for="field-sender_name">From <span class="muted">(optional)</span></label>
							<input id="field-sender_name" type="text" name="sender_name" value="<?php echo h($gf['sender_name'] ?? ''); ?>" autocomplete="name" maxlength="120"<?php echo fieldErrorAttrs($ge, 'sender_name'); ?>>
							<?php echo fieldError($ge, 'sender_name'); ?>
						</div>
						<div class="field">
							<label for="field-message">Message <span class="muted">(optional)</span></label>
							<textarea id="field-message" name="message" rows="3" maxlength="<?php echo PouchGiftCardSales::MAX_MESSAGE; ?>"<?php echo fieldErrorAttrs($ge, 'message'); ?>><?php echo h($gf['message'] ?? ''); ?></textarea>
							<?php echo fieldError($ge, 'message'); ?>
						</div>
						<div class="field">
							<label for="field-send_on">Send on <span class="muted">(optional)</span></label>
							<span class="hint" id="send_on-hint">Leave it blank to send it as soon as your payment is confirmed.</span>
							<input id="field-send_on" type="date" name="send_on" value="<?php echo h($gf['send_on'] ?? ''); ?>" min="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d', strtotime('+'.PouchGiftCardSales::MAX_SEND_DAYS.' days')); ?>" aria-describedby="send_on-hint"<?php echo fieldErrorAttrs($ge, 'send_on'); ?>>
							<?php echo fieldError($ge, 'send_on'); ?>
						</div>
					</fieldset>
				<?php } ?>
				<div class="add-to-cart-row">
					<?php if(!$p['is_software']){ ?><div class="field">
						<label for="quantity">Quantity</label>
						<input id="quantity" type="number" name="quantity" value="1" min="1" max="<?php echo (int)$max; ?>" inputmode="numeric">
					</div><?php } ?>
					<button class="button" type="submit" data-variant-button<?php echo $sold_out ? ' disabled' : ''; ?>><?php echo $sold_out ? ($v === null ? 'Unavailable' : 'Sold out') : 'Add to cart'; ?></button>
				</div>
			</form>
			<p class="stock-note" data-variant-note role="status"><?php echo h($sold_out ? '' : $stock_note($stock)); ?></p>
		<?php } ?>
		<div class="description"><?php echo paragraphs($p['description']); ?></div>
		<?php if($p['is_gift_card']){ ?><p class="stock-note">A gift card is emailed to its recipient with a code to spend here. It can't be bought with another gift card.</p><?php } ?>
		<?php if($p['is_software']){ ?><p class="stock-note">Download it as soon as your payment is confirmed. <?php echo h(PouchReleases::updatesLabel($p['update_months'])); ?>.</p><?php }elseif($p['is_digital']){ ?><p class="stock-note">Digital download: no shipping. You'll get the files once your payment is confirmed.</p><?php } ?>
		<p class="stock-note" data-variant-sku<?php echo $current['sku'] ? '' : ' hidden'; ?>>SKU <span><?php echo h((string)$current['sku']); ?></span></p>
	</div>
</article>
<?php if($view_data['reviews_on'] && (int)$p['review_count'] > 0){ $count = (int)$p['review_count']; ?>
	<section class="reviews" id="reviews" aria-labelledby="reviews-heading">
		<h2 id="reviews-heading">Reviews</h2>
		<div class="reviews-layout">
			<div class="reviews-summary">
				<p class="reviews-average"><?php echo h(number_format(PouchReviews::average($p), 1)); ?> <?php echo ratingStars(PouchReviews::average($p)); ?></p>
				<p class="stock-note">From <?php echo $count; ?> <?php echo $count === 1 ? 'review' : 'reviews'; ?></p>
				<table class="rating-bars">
					<caption class="visually-hidden">Reviews by rating</caption>
					<?php foreach($view_data['rating_breakdown'] as $stars => $n){ ?>
						<tr><th scope="row"><?php echo $stars; ?> <?php echo $stars === 1 ? 'star' : 'stars'; ?></th><td><span class="rating-bar" aria-hidden="true"><span style="width: <?php echo (int)round($n * 100 / $count); ?>%"></span></span></td><td class="num"><?php echo $n; ?></td></tr>
					<?php } ?>
				</table>
			</div>
			<ol class="review-list">
				<?php foreach($view_data['reviews'] as $r){ ?>
					<li class="review">
						<p class="review-head"><?php echo ratingStars((int)$r['rating']); ?><?php if($r['title'] !== null){ ?> <strong><?php echo h($r['title']); ?></strong><?php } ?></p>
						<?php echo paragraphs($r['body']); ?>
						<p class="stock-note"><?php echo h($r['name']); ?><?php echo $r['order_id'] !== null ? ' · Verified buyer' : ''; ?> · <time datetime="<?php echo h(date('Y-m-d', strtotime($r['created_at']))); ?>"><?php echo h(formatDate($r['created_at'], false)); ?></time></p>
						<?php if($r['reply'] !== null){ ?>
							<div class="review-reply"><p class="stock-note">Reply from <?php echo h($application_data['settings']['store_name']); ?></p><?php echo paragraphs($r['reply']); ?></div>
						<?php } ?>
					</li>
				<?php } ?>
			</ol>
		</div>
		<?php if($count > count($view_data['reviews'])){ ?><p class="stock-note">Showing the <?php echo count($view_data['reviews']); ?> newest of <?php echo $count; ?> reviews.</p><?php } ?>
	</section>
<?php } ?>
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
if($has_options){
	//A price range across the variants; in stock when any variant is
	$any_in_stock = !$p['track_inventory'] || (int)$p['inventory'] > 0;
	$structured['offers'] = array(
		'@type' => 'AggregateOffer',
		'lowPrice' => PouchMoney::toDecimalString($p['price_cents']),
		'highPrice' => PouchMoney::toDecimalString($p['max_price_cents'] ?? $p['price_cents']),
		'offerCount' => count($variants),
		'priceCurrency' => $application_data['settings']['currency'],
		'availability' => $any_in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
		'url' => appUrl('/products/'.$p['slug']),
	);
}
if($p['description']){ $structured['description'] = PouchText::excerpt($p['description'], 5000); }
if($p['sku']){ $structured['sku'] = $p['sku']; }
if($view_data['reviews_on'] && (int)$p['review_count'] > 0){
	$structured['aggregateRating'] = array('@type' => 'AggregateRating', 'ratingValue' => PouchReviews::average($p), 'reviewCount' => (int)$p['review_count'], 'bestRating' => 5, 'worstRating' => 1);
	$structured['review'] = array_map(function($r){
		$review = array('@type' => 'Review', 'reviewRating' => array('@type' => 'Rating', 'ratingValue' => (int)$r['rating'], 'bestRating' => 5), 'author' => array('@type' => 'Person', 'name' => $r['name']), 'datePublished' => date('Y-m-d', strtotime($r['created_at'])), 'reviewBody' => $r['body']);
		if($r['title'] !== null){ $review['name'] = $r['title']; }
		return $review;
	}, array_slice($view_data['reviews'], 0, 5));
}
if(count($images) > 0){ $structured['image'] = array_map(function($img){ return appUrl('/'.$img['path']); }, $images); }
?>
<script type="application/ld+json"><?php echo json_encode($structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
