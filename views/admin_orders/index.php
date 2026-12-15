<div class="page-header">
	<h1>Orders</h1>
	<div class="actions" style="margin: 0">
		<?php if(PouchRoles::can($application_data['admin']['role'], 'admin_abandoned_checkouts')){ ?><a class="button button-secondary" href="<?php echo appUrl('/admin/abandoned-checkouts'); ?>">Abandoned checkouts</a><?php } ?>
		<a class="button button-secondary" href="<?php echo appUrl('/admin/orders/export'.($view_data['status'] !== '' ? '?status='.urlencode($view_data['status']) : '')); ?>">Export<?php echo $view_data['status'] !== '' ? ' '.h(strtolower(PouchOrders::label($view_data['status']))) : ''; ?> orders</a>
	</div>
</div>
<?php if($view_data['customer'] !== null){ ?>
	<p class="filter-note">Orders from the account <strong><?php echo h($view_data['customer']['email']); ?></strong> · <a href="<?php echo appUrl('/admin/orders'); ?>">Show all orders</a></p>
<?php } ?>
<form class="filters" method="get" action="<?php echo appUrl('/admin/orders'); ?>" role="search">
	<?php if($view_data['customer'] !== null){ ?><input type="hidden" name="customer" value="<?php echo (int)$view_data['customer']['id']; ?>"><?php } ?>
	<div class="field">
		<label for="q">Search</label>
		<input id="q" type="search" name="q" value="<?php echo h($view_data['q']); ?>" placeholder="Order number, name or email">
	</div>
	<div class="field">
		<label for="status">Status</label>
		<select id="status" name="status" data-autosubmit>
			<option value="">All</option>
			<?php foreach(PouchOrders::STATUSES as $value => $label){ ?>
				<option value="<?php echo h($value); ?>"<?php echo $view_data['status'] === $value ? ' selected' : ''; ?>><?php echo h($label); ?></option>
			<?php } ?>
		</select>
	</div>
	<button class="button button-secondary" type="submit">Filter</button>
</form>
<div class="card card-flush">
	<?php if(count($view_data['orders']) === 0){ ?>
		<div class="empty-state"><?php echo pouchIcon(); ?><p><?php echo $view_data['q'] !== '' || $view_data['status'] !== '' ? 'No orders match these filters.' : 'No orders yet.'; ?></p></div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Customer</th><th scope="col">Status</th><th scope="col" class="num">Total</th></tr></thead>
				<tbody>
					<?php foreach($view_data['orders'] as $o){ ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/orders/'.$o['number']); ?>">#<?php echo h($o['number']); ?></a></td>
							<td class="tabular"><?php echo h(formatDate($o['created_at'])); ?></td>
							<td><?php echo h($o['customer_name']); ?><div class="muted"><?php echo h($o['email']); ?></div></td>
							<td><?php echo orderStatusBadge($o['status']).refundBadge($o).disputeBadge($o); ?></td>
							<td class="num"><?php echo h(money($o['total_cents'], $o['currency'])); ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
<?php includePartial('products/_pagination'); ?>
