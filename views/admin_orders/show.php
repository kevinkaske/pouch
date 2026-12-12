<?php
$o = $view_data['order'];
$next = PouchOrders::TRANSITIONS[$o['status']] ?? array();
$button_labels = array('paid' => 'Mark as paid', 'fulfilled' => 'Mark as fulfilled', 'cancelled' => 'Cancel order');
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/orders'); ?>">Orders</a></p>
		<h1>Order #<?php echo h($o['number']); ?> <?php echo orderStatusBadge($o['status']); ?></h1>
		<p class="muted" style="margin: 4px 0 0">Placed <?php echo h(formatDate($o['created_at'])); ?></p>
	</div>
	<?php if(count($next) > 0){ ?>
		<div class="actions" style="margin: 0">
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
								<td><?php if($item['product_id']){ ?><a href="<?php echo appUrl('/admin/products/edit/'.$item['product_id']); ?>"><?php echo h($item['name']); ?></a><?php }else{ echo h($item['name']); } ?></td>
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
					<tr><td>Shipping</td><td><?php echo h(money($o['shipping_cents'], $o['currency'])); ?></td></tr>
					<tr><td>Tax</td><td><?php echo h(money($o['tax_cents'], $o['currency'])); ?></td></tr>
					<tr class="grand"><td>Total</td><td><?php echo h(money($o['total_cents'], $o['currency'])); ?></td></tr>
				</table>
			</div>
		</section>
		<?php if($o['notes']){ ?>
			<section class="card" aria-labelledby="notes-heading">
				<h2 id="notes-heading">Customer notes</h2>
				<?php echo paragraphs($o['notes']); ?>
			</section>
		<?php } ?>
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
			<h2 id="ship-heading">Ship to</h2>
			<address class="address">
				<?php echo h($o['customer_name']); ?><br>
				<?php echo h($o['address_line1']); ?><br>
				<?php if($o['address_line2']){ ?><?php echo h($o['address_line2']); ?><br><?php } ?>
				<?php echo h($o['city']); ?><?php if($o['region']){ ?>, <?php echo h($o['region']); ?><?php } ?> <?php echo h($o['postal_code']); ?><br>
				<?php echo h(PouchCountries::LIST[$o['country']] ?? $o['country']); ?>
			</address>
		</section>
		<section class="card" aria-labelledby="payment-heading">
			<h2 id="payment-heading">Payment</h2>
			<p>Manual payment. <?php echo $o['status'] === 'pending' ? 'Mark the order as paid once you have received payment.' : ''; ?></p>
			<p class="muted"><a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Customer's order page</a> — share this link with the customer only.</p>
		</section>
	</div>
</div>
