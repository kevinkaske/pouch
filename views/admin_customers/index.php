<div class="page-header"><h1>Customers</h1></div>
<p class="muted page-intro">Shoppers who signed in to your store. Accounts are optional: guest orders are listed under <a href="<?php echo appUrl('/admin/orders'); ?>">Orders</a>, and join an account when the shopper signs in with the same email.</p>
<form class="filters" method="get" action="<?php echo appUrl('/admin/customers'); ?>" role="search">
	<div class="field">
		<label for="q">Search</label>
		<input id="q" type="search" name="q" value="<?php echo h($view_data['q']); ?>" placeholder="Name or email">
	</div>
	<button class="button button-secondary" type="submit">Search</button>
</form>
<div class="card card-flush">
	<?php if(count($view_data['customers']) === 0){ ?>
		<div class="empty-state"><?php echo pouchIcon(); ?><p><?php echo $view_data['q'] !== '' ? 'No customers match that search.' : 'No customer accounts yet. Shoppers can sign in from your store\'s header to see their orders and save an address.'; ?></p></div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Customer</th><th scope="col">Joined</th><th scope="col">Last order</th><th scope="col" class="num">Orders</th><th scope="col" class="num">Paid</th></tr></thead>
				<tbody>
					<?php foreach($view_data['customers'] as $c){ ?>
						<tr>
							<td>
								<?php if((int)$c['order_count'] > 0){ ?><a href="<?php echo appUrl('/admin/orders?customer='.(int)$c['id']); ?>"><?php echo h($c['customer_name'] ?: $c['email']); ?></a><?php }else{ echo h($c['customer_name'] ?: $c['email']); } ?>
								<?php if($c['customer_name']){ ?><div class="muted"><?php echo h($c['email']); ?></div><?php } ?>
							</td>
							<td class="tabular"><?php echo h(formatDate($c['created_at'], false)); ?></td>
							<td class="tabular"><?php echo $c['last_order_at'] ? h(formatDate($c['last_order_at'], false)) : '<span class="muted">None</span>'; ?></td>
							<td class="num"><?php echo (int)$c['order_count']; ?></td>
							<td class="num"><?php echo h(money($c['spent_cents'])); ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
<?php includePartial('products/_pagination'); ?>
