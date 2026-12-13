<?php
$filters = array('pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All');
$settings = $application_data['settings'];
?>
<div class="page-header"><h1>Reviews</h1></div>
<p class="muted page-intro">
	<?php if(PouchReviews::enabled($settings)){ ?>
		Customers review products from their order page once it's fulfilled. Approved reviews show on the product page, with your reply under them.
	<?php }else{ ?>
		Reviews are turned off, so customers can't write them and none are shown. Turn them on in <a href="<?php echo appUrl('/admin/settings#reviews-heading'); ?>">Settings</a>.
	<?php } ?>
</p>
<form class="filters" method="get" action="<?php echo appUrl('/admin/reviews'); ?>">
	<div class="field">
		<label for="status">Show</label>
		<select id="status" name="status" data-autosubmit>
			<?php foreach($filters as $key => $label){ ?>
				<option value="<?php echo h($key); ?>"<?php echo $view_data['status'] === $key ? ' selected' : ''; ?>><?php echo h($label); ?></option>
			<?php } ?>
		</select>
	</div>
	<button class="button button-secondary" type="submit">Filter</button>
</form>
<?php if(count($view_data['reviews']) === 0){ ?>
	<div class="card card-flush"><div class="empty-state"><?php echo pouchIcon(); ?><p><?php echo $view_data['status'] === 'pending' ? 'No reviews waiting. New reviews from customers show up here.' : 'No reviews here.'; ?></p></div></div>
<?php } ?>
<?php foreach($view_data['reviews'] as $r){ $id = (int)$r['id']; ?>
	<section class="card review-admin" aria-labelledby="review-<?php echo $id; ?>-heading">
		<div class="review-admin-head">
			<h2 id="review-<?php echo $id; ?>-heading"><a href="<?php echo appUrl('/products/'.$r['product_slug']); ?>#reviews"><?php echo h($r['product_name']); ?></a></h2>
			<?php echo reviewStatusBadge($r['status']); ?>
		</div>
		<p><?php echo ratingStars((int)$r['rating']); ?> <span class="muted"><?php echo (int)$r['rating']; ?> of 5</span><?php if($r['title'] !== null){ ?> · <strong><?php echo h($r['title']); ?></strong><?php } ?></p>
		<?php echo paragraphs($r['body']); ?>
		<p class="muted">Shown as <?php echo h($r['name']); ?> · <?php echo h($r['email']); ?><?php if($r['order_number'] !== null){ ?> · Order <a href="<?php echo appUrl('/admin/orders/'.$r['order_number']); ?>">#<?php echo h($r['order_number']); ?></a><?php } ?> · <?php echo h(formatDate($r['created_at'])); ?></p>
		<?php if($r['reply'] !== null){ ?><div class="review-reply"><p class="muted">Your reply</p><?php echo paragraphs($r['reply']); ?></div><?php } ?>
		<div class="actions">
			<?php foreach(array('approved' => 'Approve', 'rejected' => 'Reject') as $status => $label){ if($r['status'] === $status){ continue; } ?>
				<form method="post" action="<?php echo appUrl('/admin/reviews/moderate/'.$id); ?>">
					<?php echo csrfField(); ?>
					<input type="hidden" name="status" value="<?php echo h($status); ?>">
					<input type="hidden" name="return_status" value="<?php echo h($view_data['status']); ?>">
					<button class="button<?php echo $status === 'approved' ? '' : ' button-secondary'; ?>" type="submit"><?php echo h($label); ?><span class="visually-hidden"> the review of <?php echo h($r['product_name']); ?> by <?php echo h($r['name']); ?></span></button>
				</form>
			<?php } ?>
			<form method="post" action="<?php echo appUrl('/admin/reviews/delete/'.$id); ?>" data-confirm="Delete this review? It can't be undone.">
				<?php echo csrfField(); ?>
				<input type="hidden" name="return_status" value="<?php echo h($view_data['status']); ?>">
				<button class="button button-secondary" type="submit">Delete<span class="visually-hidden"> the review of <?php echo h($r['product_name']); ?> by <?php echo h($r['name']); ?></span></button>
			</form>
		</div>
		<details class="review-reply-form">
			<summary><?php echo $r['reply'] !== null ? 'Edit your reply' : 'Reply'; ?></summary>
			<form method="post" action="<?php echo appUrl('/admin/reviews/reply/'.$id); ?>">
				<?php echo csrfField(); ?>
				<input type="hidden" name="return_status" value="<?php echo h($view_data['status']); ?>">
				<div class="field">
					<label for="reply-<?php echo $id; ?>">Public reply</label>
					<span class="hint">Shown under the review on the product page. Leave it empty to remove it.</span>
					<textarea id="reply-<?php echo $id; ?>" class="short" name="reply" rows="3" maxlength="<?php echo PouchReviews::MAX_REPLY; ?>"><?php echo h((string)$r['reply']); ?></textarea>
				</div>
				<button class="button button-secondary" type="submit">Save reply</button>
			</form>
		</details>
	</section>
<?php } ?>
<?php includePartial('products/_pagination'); ?>
