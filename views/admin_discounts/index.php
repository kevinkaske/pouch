<?php $currency = $application_data['settings']['currency']; ?>
<div class="page-header">
	<h1>Discounts</h1>
	<a class="button" href="<?php echo appUrl('/admin/discounts/new'); ?>">Add discount code</a>
</div>
<div class="card card-flush">
	<?php if(count($view_data['discounts']) === 0){ ?>
		<div class="empty-state">
			<?php echo pouchIcon(); ?>
			<p>No discount codes yet. Shoppers enter a code in their cart to get a percentage or amount off, or free shipping.</p>
			<a class="button" href="<?php echo appUrl('/admin/discounts/new'); ?>">Add a discount code</a>
		</div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Code</th><th scope="col">Discount</th><th scope="col">Status</th><th scope="col">Dates</th><th scope="col" class="num">Used</th></tr></thead>
				<tbody>
					<?php foreach($view_data['discounts'] as $d){ $status = PouchDiscounts::status($d); ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/discounts/edit/'.$d['id']); ?>"><code><?php echo h($d['code']); ?></code></a></td>
							<td><?php echo h(PouchDiscounts::describe($d, $currency)); ?><?php if($d['min_subtotal_cents'] !== null){ ?> <span class="muted">on <?php echo h(money($d['min_subtotal_cents'])); ?>+</span><?php } ?></td>
							<td><span class="badge <?php echo h(array('Active' => 'badge-product-active', 'Scheduled' => 'badge-product-draft')[$status] ?? 'badge-cancelled'); ?>"><?php echo h($status); ?></span></td>
							<td class="muted"><?php
								$from = $d['starts_at'] ? formatDate($d['starts_at'], false) : null;
								$to = $d['ends_at'] ? formatDate($d['ends_at'], false) : null;
								echo h($from && $to ? $from.' – '.$to : ($from ? 'From '.$from : ($to ? 'Until '.$to : 'No end date')));
							?></td>
							<td class="num"><?php echo (int)$d['used_count']; ?><?php echo $d['usage_limit'] !== null ? ' / '.(int)$d['usage_limit'] : ''; ?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
