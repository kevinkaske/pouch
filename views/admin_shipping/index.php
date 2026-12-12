<?php $currency = $application_data['settings']['currency']; $zones = $view_data['zones']; ?>
<div class="page-header">
	<h1>Shipping</h1>
	<a class="button" href="<?php echo appUrl('/admin/shipping/new'); ?>">Add zone</a>
</div>
<p class="muted page-intro">Group the places you ship to into zones, and give each zone the rates shoppers choose from at checkout. Shoppers outside every zone can't check out. A state or province in its own zone uses that zone instead of its country's.</p>
<div class="card card-flush">
	<?php if(count($zones) === 0){ ?>
		<div class="empty-state">
			<?php echo pouchIcon(); ?>
			<p>No shipping zones, so nobody can check out. Add a zone for the places you ship to.</p>
			<a class="button" href="<?php echo appUrl('/admin/shipping/new'); ?>">Add a zone</a>
		</div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Zone</th><th scope="col">Places</th><th scope="col">Rates</th></tr></thead>
				<tbody>
					<?php foreach($zones as $zone){ ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/shipping/edit/'.$zone['id']); ?>"><?php echo h($zone['name']); ?></a></td>
							<td><?php echo h(implode(', ', array_map(array('PouchPlaces', 'name'), $zone['places']))); ?></td>
							<td>
								<?php if(count($zone['rates']) === 0){ ?><span class="badge badge-cancelled">No rates</span><?php } ?>
								<?php foreach($zone['rates'] as $rate){ ?>
									<div><?php echo h($rate['name']); ?> <span class="muted"><?php echo h(PouchShipping::describe($rate, $currency, $application_data['settings']['weight_unit'])); ?></span></div>
								<?php } ?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
