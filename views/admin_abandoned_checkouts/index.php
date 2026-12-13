<?php $s = $view_data['stats']; ?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/orders'); ?>">Orders</a></p>
		<h1>Abandoned checkouts</h1>
	</div>
</div>
<?php if(!$view_data['enabled']){ ?>
	<p class="notice-box">Cart reminders are off, so no checkouts are being saved. Turn them on in <a href="<?php echo appUrl('/admin/settings#reminders-heading'); ?>">Settings</a> to email shoppers who start checking out but don't finish.</p>
<?php }else{ ?>
	<p class="muted page-intro">Shoppers who gave their email at checkout but didn't order. Each gets one reminder <?php echo (int)$application_data['settings']['cart_reminder_hours']; ?> hours after they leave, from the <code>send_cart_reminders</code> job. Saved checkouts are deleted after 30 days.</p>
<?php } ?>
<dl class="stats">
	<div class="stat"><dt>Reminders sent, last 30 days</dt><dd><?php echo (int)$s['reminded']; ?></dd></div>
	<div class="stat"><dt>Carts recovered</dt><dd><?php echo (int)$s['recovered']; ?></dd></div>
	<div class="stat"><dt>Paid recovered orders</dt><dd><?php echo h(money($s['recovered_cents'])); ?></dd></div>
</dl>
<form class="filters" method="get" action="<?php echo appUrl('/admin/abandoned-checkouts'); ?>">
	<div class="field">
		<label for="status">Show</label>
		<select id="status" name="status" data-autosubmit>
			<option value="">All</option>
			<?php foreach(PouchCartReminders::STATUSES as $key => $label){ ?>
				<option value="<?php echo h($key); ?>"<?php echo $view_data['status'] === $key ? ' selected' : ''; ?>><?php echo h($label); ?></option>
			<?php } ?>
		</select>
	</div>
	<button class="button button-secondary" type="submit">Filter</button>
</form>
<div class="card card-flush">
	<?php if(count($view_data['checkouts']) === 0){ ?>
		<div class="empty-state"><?php echo pouchIcon(); ?><p>No abandoned checkouts<?php echo $view_data['status'] !== '' ? ' here' : ' yet'; ?>.</p></div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Email</th><th scope="col">Cart</th><th scope="col">Last active</th><th scope="col">Status</th><th scope="col" class="num">Subtotal</th></tr></thead>
				<tbody>
					<?php foreach($view_data['checkouts'] as $c){ ?>
						<tr>
							<td><?php echo h($c['email']); ?></td>
							<td><?php echo $c['cart_text'] !== '' ? h($c['cart_text']) : '<span class="muted">No longer for sale</span>'; ?></td>
							<td class="tabular"><?php echo h(formatDate($c['updated_at'])); ?></td>
							<td>
								<span class="badge <?php echo h(array('open' => 'badge-pending', 'reminded' => 'badge-paid', 'recovered' => 'badge-fulfilled')[$c['status']] ?? 'badge-cancelled'); ?>"><?php echo h(PouchCartReminders::STATUSES[$c['status']]); ?></span>
								<?php if($c['order_number'] !== null){ ?><div><a href="<?php echo appUrl('/admin/orders/'.$c['order_number']); ?>">Order #<?php echo h($c['order_number']); ?></a></div><?php } ?>
							</td>
							<td class="num"><?php echo h(money($c['subtotal_cents'], $c['currency'])); ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
<?php includePartial('products/_pagination'); ?>
