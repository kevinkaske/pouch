<?php
$o = $view_data['order'];
$next = array_values(array_diff(PouchOrders::TRANSITIONS[$o['status']] ?? array(), array('fulfilled')));
$can_fulfill = PouchOrders::canMove($o['status'], 'fulfilled');
$e = $view_data['errors'];
$t = $view_data['tracking'];
$tracking_fields = function() use ($t, $e){
	$html = errorSummary(array_intersect_key($e, array_flip(array('tracking_carrier', 'tracking_number', 'tracking_url'))));
	$html .= '<div class="field-row">';
	foreach(array('tracking_carrier' => array('Carrier', 'UPS, USPS, DHL…'), 'tracking_number' => array('Tracking number', '')) as $name => list($label, $placeholder)){
		$html .= '<div class="field"><label for="field-'.$name.'">'.h($label).' <span class="muted">(optional)</span></label>'
			.'<input id="field-'.$name.'" type="text" name="'.$name.'" value="'.h($t[$name]).'"'.($placeholder !== '' ? ' placeholder="'.h($placeholder).'"' : '').fieldErrorAttrs($e, $name).'>'
			.fieldError($e, $name).'</div>';
	}
	$html .= '</div><div class="field"><label for="field-tracking_url">Tracking link <span class="muted">(optional)</span></label>'
		.'<input id="field-tracking_url" type="url" name="tracking_url" value="'.h($t['tracking_url']).'" placeholder="https://"'.fieldErrorAttrs($e, 'tracking_url').'>'
		.fieldError($e, 'tracking_url').'</div>';
	return $html;
};
$button_labels = array('paid' => 'Mark as paid', 'fulfilled' => 'Mark as fulfilled', 'cancelled' => 'Cancel order');
$can_refund = PouchRefunds::canRefund($o) && PouchRoles::can($application_data['admin']['role'], 'admin_orders', 'refund');
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/orders'); ?>">Orders</a></p>
		<h1>Order #<?php echo h($o['number']); ?> <?php echo orderStatusBadge($o['status']).refundBadge($o).disputeBadge($o); ?></h1>
		<p class="muted" style="margin: 4px 0 0">Placed <?php echo h(formatDate($o['created_at'])); ?><?php if($view_data['exchange_of'] !== null){ ?> · Replacement for an exchange on order <a href="<?php echo appUrl('/admin/orders/'.$view_data['exchange_of']); ?>">#<?php echo h($view_data['exchange_of']); ?></a><?php } ?></p>
	</div>
	<?php if(count($next) > 0 || $can_refund){ ?>
		<div class="actions" style="margin: 0">
			<?php if($can_refund){ ?><a class="button button-secondary" href="<?php echo appUrl('/admin/orders/refund/'.$o['number']); ?>">Refund</a><?php } ?>
			<?php foreach($next as $status){ ?>
				<form method="post" action="<?php echo appUrl('/admin/orders/status/'.$o['number']); ?>"<?php echo $status === 'cancelled' ? ' data-confirm="Cancel order #'.h($o['number']).'? Tracked stock will be returned to inventory."' : ''; ?>>
					<?php echo csrfField(); ?>
					<input type="hidden" name="status" value="<?php echo h($status); ?>">
					<button class="button<?php echo $status === 'cancelled' ? ' button-secondary' : ''; ?>" type="submit"><?php echo h($button_labels[$status]); ?></button>
				</form>
			<?php } ?>
		</div>
	<?php } ?>
</div>

<div class="grid-2">
	<div>
		<section class="card card-flush" aria-labelledby="items-heading">
			<h2 id="items-heading">Items</h2>
			<div class="table-wrap">
				<table class="data">
					<thead><tr><th scope="col">Product</th><th scope="col">SKU</th><th scope="col" class="num">Price</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Total</th></tr></thead>
					<tbody>
						<?php foreach($view_data['items'] as $item){ ?>
							<tr>
								<td><?php if($item['product_id']){ ?><a href="<?php echo appUrl('/admin/products/edit/'.$item['product_id']); ?>"><?php echo h($item['name']); ?></a><?php }else{ echo h($item['name']); } ?><?php if($item['variant_name']){ ?><div class="muted"><?php echo h($item['variant_name']); ?></div><?php } ?></td>
								<td><?php echo $item['sku'] ? '<code>'.h($item['sku']).'</code>' : ''; ?></td>
								<td class="num"><?php echo h(money($item['unit_price_cents'], $o['currency'])); ?></td>
								<td class="num"><?php echo (int)$item['quantity']; ?></td>
								<td class="num"><?php echo h(money($item['line_total_cents'], $o['currency'])); ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
			<div style="padding: 16px 24px">
				<table class="totals">
					<tr><td>Subtotal</td><td><?php echo h(money($o['subtotal_cents'], $o['currency'])); ?></td></tr>
					<?php if($o['exchange_return_id'] !== null && (int)$o['discount_cents'] > 0){ ?><tr><td>Exchange credit</td><td>−<?php echo h(money($o['discount_cents'], $o['currency'])); ?></td></tr><?php } ?>
					<?php if($o['discount_code'] !== null){ ?><tr><td>Discount <code><?php echo h($o['discount_code']); ?></code></td><td><?php echo (int)$o['discount_cents'] > 0 ? '−'.h(money($o['discount_cents'], $o['currency'])) : 'Free shipping'; ?></td></tr><?php } ?>
					<?php if($o['requires_shipping']){ ?><tr><td><?php echo h(PouchOrders::shippingLabel($o)); ?></td><td><?php echo h(money($o['shipping_cents'], $o['currency'])); ?></td></tr><?php } ?>
					<?php if(!$o['tax_included']){ ?><tr><td><?php echo h(PouchOrders::taxLabel($o)); ?></td><td><?php echo h(money($o['tax_cents'], $o['currency'])); ?></td></tr><?php } ?>
					<tr class="grand"><td>Total</td><td><?php echo h(money($o['total_cents'], $o['currency'])); ?></td></tr>
					<?php if($o['tax_included']){ ?><tr><td class="muted"><?php echo h(PouchOrders::taxLabel($o)); ?></td><td class="muted"><?php echo h(money($o['tax_cents'], $o['currency'])); ?></td></tr><?php } ?>
					<?php if((int)$o['gift_card_cents'] > 0){ ?>
						<tr><td>Paid with gift card <?php echo $o['gift_card_id'] !== null ? '<a href="'.appUrl('/admin/gift-cards/'.(int)$o['gift_card_id']).'">'.h(PouchGiftCards::label($view_data['gift_card'])).'</a>' : ''; ?></td><td><?php echo h(money($o['gift_card_cents'], $o['currency'])); ?></td></tr>
						<?php if(PouchOrders::due($o) > 0){ ?><tr><td><?php echo $o['payment_method'] === 'manual' ? 'Paid otherwise' : 'Paid online'; ?></td><td><?php echo h(money(PouchOrders::due($o), $o['currency'])); ?></td></tr><?php } ?>
					<?php } ?>
					<?php if((int)$o['refunded_cents'] > 0){ ?>
						<tr><td>Refunded</td><td>−<?php echo h(money($o['refunded_cents'], $o['currency'])); ?></td></tr>
						<tr class="grand"><td>Net</td><td><?php echo h(money((int)$o['total_cents'] - (int)$o['refunded_cents'], $o['currency'])); ?></td></tr>
					<?php } ?>
				</table>
			</div>
		</section>
		<?php foreach($view_data['returns'] as $r){ if(!in_array($r['status'], PouchReturns::OPEN, true)){ continue; } ?>
			<section class="card" aria-labelledby="return-heading-<?php echo (int)$r['id']; ?>">
				<h2 id="return-heading-<?php echo (int)$r['id']; ?>">Return request <?php echo returnStatusBadge($r['status']); ?></h2>
				<p>The customer asked to return <strong><?php echo h(PouchReturns::describeItems($r['items'])); ?></strong> on <?php echo h(formatDate($r['created_at'])); ?>, and would like <?php echo h(PouchReturns::refundToLabel($r['refund_to'])); ?>.</p>
				<p class="muted">Reason: <?php echo h($r['reason']); ?></p>
				<?php if($r['status'] === 'requested'){ ?>
					<form method="post" action="<?php echo appUrl('/admin/returns/decide/'.(int)$r['id']); ?>">
						<?php echo csrfField(); ?>
						<div class="field">
							<label for="field-response-<?php echo (int)$r['id']; ?>">Message to the customer <span class="muted">(optional)</span></label>
							<span class="hint">Emailed with your decision. Approving also sends your <a href="<?php echo appUrl('/admin/settings#returns-heading'); ?>">return instructions</a><?php echo $r['refund_to'] === PouchReturns::EXCHANGE ? ', and makes a free replacement order to ship, holding its stock' : ''; ?>.</span>
							<textarea id="field-response-<?php echo (int)$r['id']; ?>" class="short" name="response" rows="2" maxlength="500"></textarea>
						</div>
						<div class="actions">
							<button class="button" type="submit" name="decision" value="approved"><?php echo $r['refund_to'] === PouchReturns::EXCHANGE ? 'Approve exchange' : 'Approve return'; ?></button>
							<button class="button button-secondary" type="submit" name="decision" value="declined">Decline</button>
						</div>
					</form>
				<?php }else{ ?>
					<?php if($r['response'] !== null){ ?><p class="muted">Your message: <?php echo h($r['response']); ?></p><?php } ?>
					<?php if($r['refund_to'] === PouchReturns::EXCHANGE){ ?>
						<p>Approved <?php echo h(formatDate($r['decided_at'])); ?><?php echo $r['admin_name'] !== null ? ' by '.h($r['admin_name']) : ''; ?>. Ship replacement order <a href="<?php echo appUrl('/admin/orders/'.$r['exchange_number']); ?>">#<?php echo h($r['exchange_number']); ?></a>, and record the return once the items arrive<?php echo (int)$r['exchange_refund_cents'] > 0 ? ', refunding the '.h(PouchMoney::format((int)$r['exchange_refund_cents'], $o['currency'])).' difference' : ''; ?>.</p>
						<a class="button" href="<?php echo appUrl('/admin/orders/refund/'.$o['number'].'?return='.(int)$r['id']); ?>">Record the return</a>
					<?php }else{ ?>
						<p>Approved <?php echo h(formatDate($r['decided_at'])); ?><?php echo $r['admin_name'] !== null ? ' by '.h($r['admin_name']) : ''; ?>. Refund it once the items arrive.</p>
						<?php if($can_refund){ ?><a class="button" href="<?php echo appUrl('/admin/orders/refund/'.$o['number'].'?return='.(int)$r['id']); ?>">Refund this return</a><?php } ?>
					<?php } ?>
				<?php } ?>
			</section>
		<?php } ?>
		<?php if(count($view_data['refunds']) > 0){ ?>
			<section class="card" aria-labelledby="refunds-heading">
				<h2 id="refunds-heading">Refunds and returns</h2>
				<ul class="refund-list">
					<?php foreach($view_data['refunds'] as $r){ ?>
						<li>
							<strong><?php echo (int)$r['amount_cents'] > 0 ? h(money($r['amount_cents'], $o['currency'])) : 'Return, no refund'; ?></strong>
							<?php if($r['status'] === 'pending'){ ?> <span class="badge badge-pending">Processing</span><?php } ?>
							<div class="muted"><?php echo h(formatDate($r['created_at'])); ?> · <?php echo (int)$r['amount_cents'] === 0 && $r['method'] === 'manual' ? 'No money moved' : ($r['method'] === 'manual' ? 'Paid back outside Pouch' : ($r['method'] === PouchRefunds::STORE_CREDIT ? 'Store credit on gift card <a href="'.appUrl('/admin/gift-cards/'.(int)$r['gift_card_id']).'">…'.h($r['gift_card_last4']).'</a>' : h((PouchPayments::provider($r['method'], $config) ? PouchPayments::provider($r['method'], $config)->name() : $r['method'])).($r['provider_reference'] ? ' <code>'.h($r['provider_reference']).'</code>' : ''))); ?><?php if($r['admin_name'] !== null){ ?> · <?php echo h($r['admin_name']); ?><?php } ?></div>
							<?php if(count($r['items']) > 0){ ?><div>Returned <?php echo h(implode(', ', array_map(function($i){ return $i['quantity'].' × '.$i['name'].($i['variant_name'] ? ' ('.$i['variant_name'].')' : ''); }, $r['items']))); ?><?php echo $r['restocked'] ? ', back in stock' : ''; ?></div><?php } ?>
							<?php if($r['reason'] !== null){ ?><div class="muted"><?php echo h($r['reason']); ?></div><?php } ?>
							<?php if(PouchRoles::can($application_data['admin']['role'], 'admin_orders', 'resolve_refund') && $r['resend_stopped_at'] !== null && PouchRefunds::awaitingProvider($r)){ ?>
								<form class="refund-resolve" method="post" action="<?php echo appUrl('/admin/orders/resolve-refund/'.(int)$r['id']); ?>">
									<?php echo csrfField(); ?>
									<p>Pouch didn't hear back about this refund and can't safely send it again. Check the payment with the provider, then say what happened:</p>
									<button class="button" type="submit" name="went_through" value="1">It went through</button>
									<button class="button button-secondary" type="submit" name="went_through" value="0">It didn't go through</button>
								</form>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
			</section>
		<?php } ?>
		<?php if($can_fulfill){ ?>
			<section class="card" aria-labelledby="fulfill-heading">
				<h2 id="fulfill-heading">Fulfill order</h2>
				<p class="muted">Ship the items, then mark the order fulfilled. The customer gets a shipping email, and the tracking details also appear on their order page.</p>
				<form method="post" action="<?php echo appUrl('/admin/orders/status/'.$o['number']); ?>" novalidate>
					<?php echo csrfField(); ?>
					<input type="hidden" name="status" value="fulfilled">
					<?php echo $tracking_fields(); ?>
					<button class="button" type="submit">Mark as fulfilled</button>
				</form>
			</section>
		<?php } ?>
		<?php if(count($view_data['gift_cards']) > 0){ ?>
			<section class="card" aria-labelledby="order-gift-cards-heading">
				<h2 id="order-gift-cards-heading">Gift cards bought</h2>
				<div class="table-wrap">
					<table class="data">
						<thead><tr><th scope="col">For</th><th scope="col" class="num">Value</th><th scope="col">Status</th></tr></thead>
						<tbody>
							<?php foreach($view_data['gift_cards'] as $g){ ?>
								<tr>
									<td><?php echo h($g['recipient_name'] !== null ? $g['recipient_name'].' ' : ''); ?><span class="muted"><?php echo h($g['recipient_email']); ?></span><?php if($g['message'] !== null){ ?><div class="muted">“<?php echo h($g['message']); ?>”</div><?php } ?></td>
									<td class="num"><?php echo (int)$g['quantity'] > 1 ? (int)$g['quantity'].' × ' : ''; ?><?php echo h(money($g['amount_cents'], $o['currency'])); ?></td>
									<td>
										<?php if($g['status'] === 'sent'){ ?>
											Sent <?php echo h(formatDate($g['sent_at'], false)); ?>:
											<?php echo implode(', ', array_map(function($card){ return '<a href="'.appUrl('/admin/gift-cards/'.(int)$card['id']).'">'.h(PouchGiftCards::label($card)).'</a> ('.h(PouchGiftCards::status($card)).')'; }, $g['cards'])); ?>
										<?php }elseif($g['status'] === 'cancelled'){ ?>
											Cancelled
										<?php }else{ ?>
											<?php echo $o['paid_at'] === null ? 'Sent once paid' : 'Scheduled'; ?><?php echo $g['send_on'] !== null ? ' for '.h(formatDate($g['send_on'].' 12:00:00', false)) : ''; ?>
										<?php } ?>
									</td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
				</div>
				<p class="hint">Refunding a gift card on this order cancels it, or disables it if it was already sent.</p>
			</section>
		<?php } ?>
		<?php if(count($view_data['software']) > 0){ ?>
			<section class="card" aria-labelledby="software-heading">
				<h2 id="software-heading">Software</h2>
				<?php foreach($view_data['software'] as $s){ list($n, $last) = $view_data['software_downloads'][$s['item_id']] ?? array(0, null); ?>
					<h3><?php echo h($s['name'].($s['variant_name'] ? ' ('.$s['variant_name'].')' : '')); ?></h3>
					<dl class="details">
						<dt>Access</dt><dd><?php echo $s['problem'] === null ? 'On: '.count($s['releases']).' '.(count($s['releases']) === 1 ? 'version' : 'versions') : 'Off. The buyer sees: &ldquo;'.h($s['problem']).'&rdquo;'; ?></dd>
						<dt>Updates</dt><dd><?php echo $o['paid_at'] === null ? 'Start once paid' : ($s['updates_until'] === null ? 'All future updates' : 'Until '.h(formatDate($s['updates_until']))); ?></dd>
						<dt>Downloads</dt><dd><?php echo $n; ?><?php echo $last !== null ? ', last '.h(formatDate($last)) : ''; ?></dd>
						<?php foreach($s['details'] ?? array() as $d){ ?>
							<dt><?php echo h($d['label']); ?></dt><dd><?php echo h($d['value']); ?></dd>
						<?php } ?>
					</dl>
					<?php if(PouchRoles::can($application_data['admin']['role'], 'admin_orders', 'access')){ ?>
						<form method="post" action="<?php echo appUrl('/admin/orders/access/'.$s['item_id']); ?>" style="margin-top: 12px"<?php echo $s['revoked'] ? '' : ' data-confirm="Turn off this buyer\'s downloads of '.h($s['name']).'?"'; ?>>
							<?php echo csrfField(); ?>
							<input type="hidden" name="allow" value="<?php echo $s['revoked'] ? 1 : 0; ?>">
							<button class="button-link<?php echo $s['revoked'] ? '' : ' danger'; ?>" type="submit"><?php echo $s['revoked'] ? 'Turn downloads back on' : 'Turn downloads off'; ?><span class="visually-hidden"> for <?php echo h($s['name']); ?></span></button>
						</form>
					<?php } ?>
				<?php } ?>
			</section>
		<?php } ?>
		<?php if(count($view_data['downloads']) > 0){ ?>
			<section class="card" aria-labelledby="order-downloads-heading">
				<h2 id="order-downloads-heading">Downloads</h2>
				<?php if($view_data['downloads_problem'] !== null){ ?><p class="muted"><?php echo h($view_data['downloads_problem']); ?></p><?php } ?>
				<div class="table-wrap">
					<table class="data">
						<thead><tr><th scope="col">File</th><th scope="col" class="num">Downloads</th></tr></thead>
						<tbody>
							<?php foreach($view_data['downloads'] as $file){ ?>
								<tr><td><?php echo h($file['name']); ?></td><td class="num"><?php echo (int)$file['download_count']; ?><?php echo $file['remaining'] !== null ? ' of '.(int)$application_data['settings']['download_limit'] : ''; ?></td></tr>
							<?php } ?>
						</tbody>
					</table>
				</div>
			</section>
		<?php } ?>
		<?php if($o['status'] === 'fulfilled' && $o['requires_shipping']){ ?>
			<section class="card" aria-labelledby="tracking-heading">
				<h2 id="tracking-heading">Shipment</h2>
				<?php if($o['tracking_number']){ ?>
					<dl class="details" style="margin-bottom: 16px">
						<?php if($o['tracking_carrier']){ ?><dt>Carrier</dt><dd><?php echo h($o['tracking_carrier']); ?></dd><?php } ?>
						<dt>Tracking</dt><dd><?php echo $o['tracking_url'] ? '<a href="'.h($o['tracking_url']).'" rel="noopener noreferrer" target="_blank">'.h($o['tracking_number']).'</a>' : h($o['tracking_number']); ?></dd>
					</dl>
				<?php }else{ ?>
					<p class="muted">Fulfilled without tracking details.</p>
				<?php } ?>
				<details<?php echo count(array_intersect_key($e, $t)) > 0 ? ' open' : ''; ?>>
					<summary><?php echo $o['tracking_number'] ? 'Edit tracking' : 'Add tracking'; ?></summary>
					<form method="post" action="<?php echo appUrl('/admin/orders/tracking/'.$o['number']); ?>" novalidate style="margin-top: 16px">
						<?php echo csrfField(); ?>
						<?php echo $tracking_fields(); ?>
						<button class="button button-secondary" type="submit">Save tracking</button>
					</form>
				</details>
			</section>
		<?php } ?>
		<?php if($o['notes']){ ?>
			<section class="card" aria-labelledby="notes-heading">
				<h2 id="notes-heading">Notes from the customer</h2>
				<?php echo paragraphs($o['notes']); ?>
			</section>
		<?php } ?>
		<section class="card" id="timeline" aria-labelledby="timeline-heading">
			<h2 id="timeline-heading">Timeline</h2>
			<form method="post" action="<?php echo appUrl('/admin/orders/note/'.$o['number']); ?>" novalidate>
				<?php echo csrfField(); ?>
				<div class="field">
					<label for="field-note">Add a note</label>
					<span class="hint" id="note-hint">Only admins see notes.</span>
					<textarea id="field-note" class="short" name="note" rows="2" aria-describedby="note-hint<?php echo isset($e['note']) ? ' note-error' : ''; ?>"<?php echo isset($e['note']) ? ' aria-invalid="true"' : ''; ?>><?php echo h($view_data['note']); ?></textarea>
					<?php echo fieldError($e, 'note'); ?>
				</div>
				<button class="button button-secondary" type="submit">Add note</button>
			</form>
			<ol class="timeline">
				<?php foreach($view_data['events'] as $event){ ?>
					<li class="timeline-<?php echo h($event['kind']); ?>">
						<div class="timeline-meta"><time datetime="<?php echo h(date('c', strtotime($event['created_at']))); ?>"><?php echo h(formatDate($event['created_at'])); ?></time><?php if($event['admin_name'] !== null){ ?> · <?php echo h($event['admin_name']); ?><?php } ?><?php if($event['kind'] === 'note'){ ?> · <span class="badge">Note</span><?php } ?></div>
						<div><?php echo $event['kind'] === 'note' ? paragraphs($event['message']) : h($event['message']); ?></div>
					</li>
				<?php } ?>
			</ol>
		</section>
	</div>
	<div>
		<section class="card" aria-labelledby="customer-heading">
			<h2 id="customer-heading">Customer</h2>
			<dl class="details">
				<dt>Name</dt><dd><?php echo h($o['customer_name']); ?></dd>
				<dt>Email</dt><dd><a href="mailto:<?php echo h($o['email']); ?>"><?php echo h($o['email']); ?></a></dd>
				<?php if($o['phone']){ ?><dt>Phone</dt><dd><?php echo h($o['phone']); ?></dd><?php } ?>
			</dl>
		</section>
		<section class="card" aria-labelledby="ship-heading">
			<h2 id="ship-heading"><?php echo $o['requires_shipping'] ? 'Ship to' : 'Address'; ?></h2>
			<?php if(!$o['requires_shipping']){ ?><p class="hint">Nothing on this order ships.</p><?php } ?>
			<address class="address"><?php echo orderAddress($o); ?></address>
			<?php if($o['shipping_rate_name'] !== null || $o['weight_grams'] !== null){ ?>
				<p class="muted"><?php echo h(implode(' · ', array_filter(array($o['shipping_rate_name'], $o['weight_grams'] !== null ? PouchWeight::format($o['weight_grams'], $application_data['settings']['weight_unit']) : null)))); ?></p>
			<?php } ?>
		</section>
		<section class="card" aria-labelledby="payment-heading">
			<h2 id="payment-heading">Payment</h2>
			<?php if($o['payment_method'] === 'manual'){ ?>
				<p>Manual payment. <?php echo $o['status'] === 'pending' ? 'Mark the order as paid once you have received payment.' : ''; ?></p>
			<?php }else{ ?>
				<?php
				$provider = PouchPayments::provider($o['payment_method'], $config);
				$provider_name = $provider ? $provider->name() : $o['payment_method'];
				$dashboard = $provider && $o['payment_reference'] ? $provider->dashboardUrl($o['payment_reference']) : null;
				?>
				<?php if($o['status'] === 'pending'){ ?>
					<p>Paid online with <?php echo h($provider_name); ?>. The customer hasn't finished paying yet. The order is marked paid automatically when they do.</p>
				<?php }elseif($o['paid_at'] !== null){ ?>
					<p>Paid online with <?php echo h($provider_name); ?>.<?php if($dashboard){ ?> <a href="<?php echo h($dashboard); ?>" rel="noopener noreferrer" target="_blank">View the payment in <?php echo h($provider_name); ?><span class="visually-hidden"> (opens in a new tab)</span></a><?php } ?></p>
					<?php if($o['status'] !== 'cancelled' && PouchRefunds::canRefund($o)){ ?><p class="muted">Cancelling the order doesn't refund the payment. Use <strong>Refund</strong> to give money back.</p><?php } ?>
				<?php }else{ ?>
					<p>Online payment with <?php echo h($provider_name); ?> wasn't completed.</p>
				<?php } ?>
			<?php } ?>
			<p class="muted"><a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Customer's order page</a> — share this link with the customer only.</p>
		</section>
	</div>
</div>
