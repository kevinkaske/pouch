<?php
$o = $view_data['order'];
$settings = $application_data['settings'];
?>
<?php if($view_data['just_placed'] && $view_data['pay_with'] === null){ ?>
	<p class="flash flash-notice" role="status">Thank you! Your order has been placed.</p>
<?php } ?>
<h1>Order <?php echo h($o['number']); ?></h1>
<p>Placed <?php echo h(formatDate($o['created_at'])); ?> · <?php echo orderStatusBadge($o['status']).refundBadge($o); ?></p>
<p class="muted">Bookmark this page to check on your order. Anyone with the link can see it, so keep it private.</p>

<div class="cart-layout">
	<div>
		<?php if($o['status'] === 'fulfilled'){ ?>
			<div class="notice-box">
				<strong><?php echo $o['requires_shipping'] ? 'Your order has shipped.' : 'Your order is complete.'; ?></strong>
				<?php if($o['tracking_number']){ ?>
					<p>
						<?php if($o['tracking_carrier']){ ?><?php echo h($o['tracking_carrier']); ?> tracking number:<?php }else{ ?>Tracking number:<?php } ?>
						<?php echo $o['tracking_url'] ? '<a href="'.h($o['tracking_url']).'" rel="noopener noreferrer" target="_blank">'.h($o['tracking_number']).'<span class="visually-hidden"> (opens in a new tab)</span></a>' : h($o['tracking_number']); ?>
					</p>
				<?php } ?>
			</div>
		<?php }elseif($o['status'] === 'paid' && PouchRefunds::label($o) === 'Refunded'){ ?>
			<div class="notice-box"><strong>This order was refunded.</strong> The full amount was refunded to you.</div>
		<?php }elseif($o['status'] === 'paid'){ ?>
			<div class="notice-box"><strong>Payment received.</strong> We're getting your order ready to ship.</div>
		<?php }elseif($o['status'] === 'cancelled'){ ?>
			<div class="notice-box"><strong>This order was cancelled.</strong></div>
		<?php } ?>
		<?php if($view_data['confirming_payment']){ ?>
			<div class="notice-box" role="status">
				<strong>Thanks! We're confirming your payment.</strong>
				<p>This usually takes a few seconds. <a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Refresh this page</a> to see your order's status. You'll also get a confirmation email.</p>
			</div>
		<?php }elseif($view_data['pay_with'] !== null){ ?>
			<div class="notice-box">
				<strong>This order isn't paid yet.</strong>
				<p>Pay securely with <?php echo h($view_data['pay_with']); ?> to complete your order.</p>
				<form method="post" action="<?php echo appUrl('/orders/pay/'.$o['access_token']); ?>">
					<?php echo csrfField(); ?>
					<button class="button" type="submit">Pay <?php echo h(money(PouchOrders::due($o), $o['currency'])); ?></button>
				</form>
			</div>
		<?php }elseif($o['status'] === 'pending'){ ?>
			<div class="notice-box">
				<strong>Payment</strong>
				<?php echo paragraphs($settings['payment_instructions']); ?>
			</div>
		<?php } ?>
		<?php if(count($view_data['gift_cards']) > 0){ ?>
			<section class="downloads" aria-labelledby="gift-cards-heading">
				<h2 id="gift-cards-heading">Gift cards</h2>
				<ul class="download-list">
					<?php foreach($view_data['gift_cards'] as $g){ $to = $g['recipient_name'] !== null ? $g['recipient_name'].' ('.$g['recipient_email'].')' : $g['recipient_email']; ?>
						<li>
							<span><?php echo (int)$g['quantity'] > 1 ? (int)$g['quantity'].' × ' : ''; ?><?php echo h(money($g['amount_cents'], $o['currency'])); ?> for <?php echo h($to); ?></span>
							<span class="stock-note"><?php
								$all_disabled = count($g['cards']) > 0 && count(array_filter($g['cards'], function($c){ return $c['disabled_at'] === null; })) === 0;
								if($g['status'] === 'sent' && $all_disabled){
									echo 'Sent '.h(formatDate($g['sent_at'], false)).', then cancelled';
								}elseif($g['status'] === 'sent'){
									echo 'Sent '.h(formatDate($g['sent_at'], false));
								}elseif($g['status'] === 'cancelled'){
									echo 'Cancelled';
								}elseif($o['paid_at'] === null){
									echo 'Sent once your payment is confirmed'.($g['send_on'] !== null ? ', on '.h(formatDate($g['send_on'].' 12:00:00', false)) : '');
								}else{
									echo 'Will be sent '.($g['send_on'] !== null ? 'on '.h(formatDate($g['send_on'].' 12:00:00', false)) : 'shortly');
								}
							?></span>
						</li>
					<?php } ?>
				</ul>
				<p class="stock-note">The codes go only to the recipients.</p>
			</section>
		<?php } ?>
		<?php global $software; foreach($view_data['software'] as $n => $software){ ?>
			<section class="downloads" aria-labelledby="software-<?php echo (int)$n; ?>">
				<h2 id="software-<?php echo (int)$n; ?>"><?php echo h($software['name']); ?></h2>
				<?php storePartial('library/_software'); ?>
			</section>
		<?php } ?>
		<?php if(in_array(null, array_column($view_data['software'], 'problem'), true)){ ?><p class="stock-note">Every version you've bought is also in <a href="<?php echo appUrl('/library'); ?>">your library</a>. Sign in with the email address on this order.</p><?php } ?>
		<?php if($view_data['has_downloads']){ ?>
			<section class="downloads" aria-labelledby="downloads-heading">
				<h2 id="downloads-heading">Downloads</h2>
				<?php if($view_data['downloads_problem'] !== null){ ?>
					<p class="muted"><?php echo h($view_data['downloads_problem']); ?></p>
				<?php }elseif(count($view_data['downloads']) === 0){ ?>
					<p class="muted">The files aren't ready yet. We'll email you when they are.</p>
				<?php }else{ ?>
					<ul class="download-list">
						<?php foreach($view_data['downloads'] as $file){ ?>
							<li>
								<?php if($file['remaining'] === 0){ ?>
									<span><?php echo h($file['name']); ?></span> <span class="stock-note">Downloaded the most times allowed</span>
								<?php }else{ ?>
									<a class="button button-secondary" href="<?php echo h($file['url']); ?>" download>Download <?php echo h($file['name']); ?></a>
									<span class="stock-note"><?php echo h(PouchDownloads::size($file['size_bytes'])); ?><?php echo $file['remaining'] !== null ? ' · '.(int)$file['remaining'].' '.($file['remaining'] === 1 ? 'download' : 'downloads').' left' : ''; ?></span>
								<?php } ?>
							</li>
						<?php } ?>
					</ul>
					<?php $expires = PouchDownloads::expiresAt($o, $settings); if($expires !== null){ ?><p class="stock-note">Links work until <?php echo h(formatDate($expires, false)); ?>.</p><?php } ?>
				<?php } ?>
			</section>
		<?php } ?>
		<?php foreach($view_data['returns'] as $r){ if(!in_array($r['status'], array('requested', 'approved', 'declined'), true)){ continue; } ?>
			<div class="notice-box return-status">
				<?php if($r['status'] === 'requested'){ ?>
					<strong>Return requested.</strong>
					<p>You asked to return <?php echo h(PouchReturns::describeItems($r['items'])); ?> on <?php echo h(formatDate($r['created_at'], false)); ?>. We'll email you once we've looked at it.</p>
				<?php }elseif($r['status'] === 'approved'){ ?>
					<?php if($r['refund_to'] === PouchReturns::EXCHANGE){ ?>
						<strong>Your exchange is approved.</strong>
						<p>We'll send <?php echo $r['exchange_token'] !== null ? '<a href="'.appUrl('/orders/'.$r['exchange_token']).'">order '.h($r['exchange_number']).'</a>' : 'your replacement'; ?> at no charge. Please send back <?php echo h(PouchReturns::describeItems($r['items'])); ?>.<?php echo (int)$r['exchange_refund_cents'] > 0 ? ' We\'ll refund the '.h(money($r['exchange_refund_cents'], $o['currency'])).' difference once we\'ve received them.' : ''; ?></p>
					<?php }else{ ?>
						<strong>Your return is approved.</strong>
						<p>Please send back <?php echo h(PouchReturns::describeItems($r['items'])); ?>. We'll send <?php echo h(PouchReturns::refundToLabel($r['refund_to'])); ?> once we've received them.</p>
					<?php } ?>
					<?php if($r['response'] !== null){ ?><?php echo paragraphs($r['response']); ?><?php } ?>
					<?php echo paragraphs($settings['return_instructions']); ?>
				<?php }else{ ?>
					<strong>We couldn't accept your return request.</strong>
					<?php if($r['response'] !== null){ ?><?php echo paragraphs($r['response']); ?><?php } ?>
				<?php } ?>
			</div>
			<?php break; ?>
		<?php } ?>
		<table class="cart-table">
			<thead><tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Total</th></tr></thead>
			<tbody>
				<?php foreach($view_data['items'] as $item){ ?>
					<tr>
						<td class="item"><?php echo h($item['name']); ?><?php if($item['variant_name']){ ?> <span class="variant-name"><?php echo h($item['variant_name']); ?></span><?php } ?> <span class="stock-note tabular"><?php echo h(money($item['unit_price_cents'], $o['currency'])); ?> each</span></td>
						<td class="num"><?php echo (int)$item['quantity']; ?></td>
						<td class="num"><?php echo h(money($item['line_total_cents'], $o['currency'])); ?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
		<h2 style="margin-top: 32px"><?php echo $o['requires_shipping'] ? 'Shipping to' : 'Your details'; ?></h2>
		<address class="address"><?php echo orderAddress($o); ?></address>
	</div>
	<aside class="summary" aria-label="Order total">
		<table>
			<tr><td>Subtotal</td><td><?php echo h(money($o['subtotal_cents'], $o['currency'])); ?></td></tr>
			<?php if((int)$o['discount_cents'] > 0){ ?><tr><td><?php if($o['exchange_return_id'] !== null){ ?>Exchange credit<?php }else{ ?>Discount <span class="tag"><?php echo h($o['discount_code']); ?></span><?php } ?></td><td>−<?php echo h(money($o['discount_cents'], $o['currency'])); ?></td></tr><?php } ?>
			<?php if($o['requires_shipping']){ ?><tr><td><?php echo h(PouchOrders::shippingLabel($o)); ?></td><td><?php echo (int)$o['shipping_cents'] === 0 ? 'Free' : h(money($o['shipping_cents'], $o['currency'])); ?></td></tr><?php } ?>
			<?php if((int)$o['tax_cents'] > 0 && !$o['tax_included']){ ?><tr><td><?php echo h(PouchOrders::taxLabel($o)); ?></td><td><?php echo h(money($o['tax_cents'], $o['currency'])); ?></td></tr><?php } ?>
			<tr class="grand"><td>Total</td><td><?php echo h(money($o['total_cents'], $o['currency'])); ?></td></tr>
			<?php if((int)$o['tax_cents'] > 0 && $o['tax_included']){ ?><tr class="included"><td><?php echo h(PouchOrders::taxLabel($o)); ?></td><td><?php echo h(money($o['tax_cents'], $o['currency'])); ?></td></tr><?php } ?>
			<?php if((int)$o['gift_card_cents'] > 0){ ?>
				<tr><td>Gift card</td><td>−<?php echo h(money($o['gift_card_cents'], $o['currency'])); ?></td></tr>
				<?php if(PouchOrders::due($o) > 0){ ?><tr class="grand"><td><?php echo $o['status'] === 'pending' ? 'Left to pay' : 'Paid'; ?></td><td><?php echo h(money(PouchOrders::due($o), $o['currency'])); ?></td></tr><?php } ?>
			<?php } ?>
			<?php if((int)$o['refunded_cents'] > 0){ ?>
				<tr><td>Refunded</td><td>−<?php echo h(money($o['refunded_cents'], $o['currency'])); ?></td></tr>
				<tr class="grand"><td>You paid</td><td><?php echo h(money((int)$o['total_cents'] - (int)$o['refunded_cents'], $o['currency'])); ?></td></tr>
			<?php } ?>
		</table>
		<?php if($view_data['to_review'] > 0){ ?>
			<p><a class="button" href="<?php echo appUrl('/orders/reviews/'.$o['access_token']); ?>">Review your <?php echo $view_data['to_review'] === 1 ? 'item' : 'items'; ?></a></p>
		<?php } ?>
		<?php if($view_data['can_return']){ ?>
			<p><a class="button button-secondary" href="<?php echo appUrl('/orders/return/'.$o['access_token']); ?>">Return items</a></p>
			<p class="stock-note">Returns are open until <?php echo h(formatDate($view_data['return_ends'], false)); ?>.</p>
		<?php } ?>
		<p><a href="<?php echo appUrl('/products'); ?>">Continue shopping</a></p>
	</aside>
</div>
