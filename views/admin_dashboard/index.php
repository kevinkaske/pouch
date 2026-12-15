<div class="page-header">
	<div>
		<p class="breadcrumb muted"><?php echo h($application_data['settings']['store_name']); ?></p>
		<h1>Dashboard</h1>
	</div>
	<a class="button" href="<?php echo appUrl('/admin/products/new'); ?>">Add product</a>
</div>

<?php if($view_data['has_sample_data'] && PouchRoles::can($application_data['admin']['role'], 'admin_dashboard', 'delete_sample_data')){ ?>
	<div class="notice-box">
		<p><strong>Your store includes sample data.</strong> Sample products and categories are labelled “Sample” in your store. Delete them when you're ready to add your own.</p>
		<form method="post" action="<?php echo appUrl('/admin/sample-data/delete'); ?>" data-confirm="Delete all sample products and categories? Sample products that appear on orders will be archived instead.">
			<?php echo csrfField(); ?>
			<button class="button button-secondary" type="submit">Delete sample data</button>
		</form>
	</div>
<?php } ?>

<?php if(count($view_data['disputed_orders']) > 0){ ?>
	<p class="notice-box"><strong><?php echo count($view_data['disputed_orders']) === 1 ? 'A customer has disputed a payment.' : 'Customers have disputed '.count($view_data['disputed_orders']).' payments.'; ?></strong> Answer before the deadline: <?php echo implode(', ', array_map(function($o){ return '<a href="'.appUrl('/admin/orders/'.$o['number']).'">order '.h($o['number']).'</a>'; }, $view_data['disputed_orders'])); ?></p>
<?php } ?>

<?php if($view_data['returns_to_review'] > 0){ ?>
	<p class="notice-box"><strong><?php echo (int)$view_data['returns_to_review']; ?> return <?php echo $view_data['returns_to_review'] === 1 ? 'request is' : 'requests are'; ?> waiting for you.</strong> <a href="<?php echo appUrl('/admin/returns?status=requested'); ?>">Review returns</a></p>
<?php } ?>

<?php if($view_data['email_off']){ ?>
	<p class="notice-box"><strong>Email isn't set up.</strong> Customers won't get order emails, and can't sign in, until <code>MAIL_DSN</code> and <code>MAIL_FROM</code> are set in the server's .env file.</p>
<?php }elseif($view_data['failing_emails'] > 0){ ?>
	<p class="notice-box"><strong><?php echo (int)$view_data['failing_emails']; ?> <?php echo $view_data['failing_emails'] === 1 ? 'email' : 'emails'; ?> from the last day couldn't be sent.</strong> Customers sign in by email, so check the email service if this keeps growing. Store owners can send a test from Settings.</p>
<?php } ?>

<?php if($view_data['undelivered_gift_cards'] > 0){ ?>
	<p class="notice-box"><strong><?php echo (int)$view_data['undelivered_gift_cards']; ?> gift card <?php echo $view_data['undelivered_gift_cards'] === 1 ? 'email' : 'emails'; ?> couldn't be sent.</strong> <a href="<?php echo appUrl('/admin/gift-cards'); ?>">See which gift cards</a></p>
<?php } ?>

<dl class="stats">
	<div class="stat"><dt>Awaiting payment</dt><dd><a href="<?php echo appUrl('/admin/orders?status=pending'); ?>"><?php echo (int)$view_data['pending_count']; ?></a></dd></div>
	<div class="stat"><dt>Ready to fulfill</dt><dd><a href="<?php echo appUrl('/admin/orders?status=paid'); ?>"><?php echo (int)$view_data['to_fulfil_count']; ?></a></dd></div>
	<div class="stat"><dt>Paid sales, last 30 days</dt><dd><?php echo h(money($view_data['sales_30d_cents'])); ?></dd></div>
	<div class="stat"><dt>Active products</dt><dd><a href="<?php echo appUrl('/admin/products?status=active'); ?>"><?php echo (int)$view_data['active_products']; ?></a></dd></div>
</dl>

<div class="grid-2">
	<section class="card card-flush" aria-labelledby="recent-orders">
		<h2 id="recent-orders">Recent orders</h2>
		<?php if(count($view_data['recent_orders']) === 0){ ?>
			<p class="empty-state">No orders yet. They'll show up here as soon as customers check out.</p>
		<?php }else{ ?>
			<div class="table-wrap">
				<table class="data">
					<thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Status</th><th scope="col" class="num">Total</th></tr></thead>
					<tbody>
						<?php foreach($view_data['recent_orders'] as $o){ ?>
							<tr>
								<td><a href="<?php echo appUrl('/admin/orders/'.$o['number']); ?>">#<?php echo h($o['number']); ?></a></td>
								<td><?php echo h($o['customer_name']); ?></td>
								<td><?php echo orderStatusBadge($o['status']).refundBadge($o).disputeBadge($o); ?></td>
								<td class="num"><?php echo h(money($o['total_cents'], $o['currency'])); ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		<?php } ?>
	</section>
	<section class="card" aria-labelledby="low-stock">
		<h2 id="low-stock">Low stock</h2>
		<?php if(count($view_data['low_stock']) === 0){ ?>
			<p class="muted">Every active product and variant has more than <?php echo (int)$application_data['settings']['low_stock_threshold']; ?> in stock.</p>
		<?php }else{ ?>
			<ul>
				<?php foreach($view_data['low_stock'] as $p){ ?>
					<li><a href="<?php echo appUrl('/admin/products/edit/'.$p['id']); ?>"><?php echo h($p['name']); ?></a><?php if($p['variant_name'] !== null){ ?> <span class="muted">(<?php echo h($p['variant_name']); ?>)</span><?php } ?> — <span class="tabular"><?php echo (int)$p['inventory'] <= 0 ? 'Sold out' : (int)$p['inventory'].' left'; ?></span></li>
				<?php } ?>
			</ul>
		<?php } ?>
	</section>
</div>
