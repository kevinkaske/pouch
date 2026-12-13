<?php
$filters = array('open' => 'Waiting', 'requested' => 'To review', 'approved' => 'To refund', 'refunded' => 'Refunded', 'exchanged' => 'Exchanged', 'declined' => 'Declined', 'all' => 'All');
?>
<div class="page-header"><h1>Returns</h1></div>
<p class="muted page-intro">Customers ask for returns from their order page within <?php echo (int)$application_data['settings']['return_window_days']; ?> days (change this in <a href="<?php echo appUrl('/admin/settings#returns-heading'); ?>">Settings</a>). Approve or decline each one on its order, then refund it once the items arrive.</p>
<form class="filters" method="get" action="<?php echo appUrl('/admin/returns'); ?>">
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
<div class="card card-flush">
	<?php if(count($view_data['requests']) === 0){ ?>
		<div class="empty-state"><?php echo pouchIcon(); ?><p><?php echo $view_data['status'] === 'open' ? 'No returns waiting. Return requests from customers show up here.' : 'No returns here.'; ?></p></div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Items</th><th scope="col">Wants</th><th scope="col">Requested</th><th scope="col">Status</th></tr></thead>
				<tbody>
					<?php foreach($view_data['requests'] as $r){ ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/orders/'.$r['number']); ?>">#<?php echo h($r['number']); ?></a></td>
							<td><?php echo h($r['customer_name']); ?><div class="muted"><?php echo h($r['email']); ?></div></td>
							<td><?php echo h(PouchReturns::describeItems($r['items'])); ?></td>
							<td><?php echo ucfirst(str_replace(array('a refund', 'an exchange'), array('refund', 'exchange'), PouchReturns::refundToLabel($r['refund_to']))); ?></td>
							<td class="tabular"><?php echo h(formatDate($r['created_at'], false)); ?></td>
							<td><?php echo returnStatusBadge($r['status']); ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
<?php includePartial('products/_pagination'); ?>
