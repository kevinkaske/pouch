<?php
$o = $view_data['order'];
$e = $view_data['errors'];
$ratings = array(5 => 'Love it', 4 => 'Like it', 3 => 'It\'s OK', 2 => 'Not great', 1 => 'Didn\'t like it');
?>
<p class="breadcrumb"><a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Order <?php echo h($o['number']); ?></a></p>
<h1>Review your order</h1>
<p class="muted">Tell other shoppers what you thought. Your review shows on the product page with the name you choose, once we've checked it. We don't show your email address.</p>
<?php foreach($view_data['reviewable'] as $product_id => $entry){ $p = $entry['product']; $r = $entry['review']; $failed = (int)$view_data['failed_product'] === (int)$product_id; $f = $failed ? $view_data['fields'] : array('rating' => 0, 'title' => '', 'body' => '', 'name' => $view_data['fields']['name']); $pe = $failed ? $e : array(); $id = 'review-'.(int)$product_id;
	//The form sent back with errors uses field-{name} ids, which its error summary links to
	$fid = function($name) use ($failed, $id){ return $failed ? 'field-'.$name : $id.'-'.$name; }; ?>
	<section class="review-card" aria-labelledby="<?php echo h($id); ?>-heading">
		<h2 id="<?php echo h($id); ?>-heading"><?php echo h($p['name']); ?></h2>
		<?php if($r !== null){ ?>
			<p><?php echo ratingStars((int)$r['rating']); ?><?php if($r['title'] !== null){ ?> <strong><?php echo h($r['title']); ?></strong><?php } ?></p>
			<?php echo paragraphs($r['body']); ?>
			<p class="stock-note"><?php echo $r['status'] === 'approved' ? 'Thanks! Your review is on the <a href="'.appUrl('/products/'.$p['slug']).'#reviews">product page</a>.' : ($r['status'] === 'pending' ? 'Thanks! Your review shows once we\'ve checked it.' : 'Thanks for your review.'); ?></p>
		<?php }else{ ?>
			<form method="post" action="<?php echo appUrl('/orders/review/create/'.$o['access_token']); ?>" novalidate>
				<?php echo csrfField(); ?>
				<input type="hidden" name="product_id" value="<?php echo (int)$product_id; ?>">
				<?php if($failed){ echo errorSummary($pe); } ?>
				<fieldset class="rating-choice" id="<?php echo h($fid('rating')); ?>"<?php echo isset($pe['rating']) ? ' aria-describedby="rating-error"' : ''; ?>>
					<legend>Your rating</legend>
					<?php echo fieldError($pe, 'rating'); ?>
					<?php foreach($ratings as $stars => $label){ ?>
						<div class="check">
							<input id="<?php echo h($id); ?>-rating-<?php echo $stars; ?>" type="radio" name="rating" value="<?php echo $stars; ?>"<?php echo (int)$f['rating'] === $stars ? ' checked' : ''; ?>>
							<label for="<?php echo h($id); ?>-rating-<?php echo $stars; ?>"><span class="stars" aria-hidden="true"><?php echo str_repeat('★', $stars).str_repeat('☆', 5 - $stars); ?></span> <?php echo $stars; ?> <?php echo $stars === 1 ? 'star' : 'stars'; ?>: <?php echo h($label); ?></label>
						</div>
					<?php } ?>
				</fieldset>
				<div class="field">
					<label for="<?php echo h($fid('title')); ?>">Title <span class="muted">(optional)</span></label>
					<input id="<?php echo h($fid('title')); ?>" type="text" name="title" maxlength="<?php echo PouchReviews::MAX_TITLE; ?>" value="<?php echo h((string)$f['title']); ?>"<?php echo fieldErrorAttrs($pe, 'title'); ?>>
					<?php echo fieldError($pe, 'title'); ?>
				</div>
				<div class="field">
					<label for="<?php echo h($fid('body')); ?>">Your review</label>
					<textarea id="<?php echo h($fid('body')); ?>" name="body" rows="4" maxlength="<?php echo PouchReviews::MAX_BODY; ?>"<?php echo fieldErrorAttrs($pe, 'body'); ?>><?php echo h($f['body']); ?></textarea>
					<?php echo fieldError($pe, 'body'); ?>
				</div>
				<div class="field">
					<label for="<?php echo h($fid('name')); ?>">Show my review as</label>
					<input id="<?php echo h($fid('name')); ?>" type="text" name="name" maxlength="<?php echo PouchReviews::MAX_NAME; ?>" autocomplete="nickname" value="<?php echo h($f['name']); ?>"<?php echo fieldErrorAttrs($pe, 'name'); ?>>
					<?php echo fieldError($pe, 'name'); ?>
				</div>
				<p class="actions"><button class="button" type="submit">Post review</button></p>
			</form>
		<?php } ?>
	</section>
<?php } ?>
