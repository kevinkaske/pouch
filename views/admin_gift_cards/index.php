<div class="page-header">
	<h1>Gift cards</h1>
	<a class="button" href="<?php echo appUrl('/admin/gift-cards/new'); ?>">Issue gift card</a>
</div>
<p class="muted page-intro">Gift cards hold a balance that shoppers spend by entering the card's code in their cart. Store credit from refunds is a gift card too.</p>
<?php if(count($view_data['undelivered']) > 0){ ?>
	<div class="notice-box">
		<p><strong>These gift cards' emails couldn't be sent, so their codes probably haven't arrived.</strong> Open a card to send its email again or issue a replacement code.</p>
		<ul>
			<?php foreach($view_data['undelivered'] as $c){ ?>
				<li><a href="<?php echo appUrl('/admin/gift-cards/'.(int)$c['id']); ?>"><code><?php echo h(PouchGiftCards::label($c)); ?></code></a> to <?php echo h($c['email'] ?? ''); ?>, <?php echo h(money($c['balance_cents'], $c['currency'])); ?></li>
			<?php } ?>
		</ul>
	</div>
<?php } ?>
<form class="filters" method="get" action="<?php echo appUrl('/admin/gift-cards'); ?>" role="search">
	<div class="field">
		<label for="q">Search</label>
		<input id="q" type="search" name="q" value="<?php echo h($view_data['q']); ?>" placeholder="Email or last 4 of the code">
	</div>
	<button class="button button-secondary" type="submit">Search</button>
</form>
<div class="card card-flush">
	<?php if(count($view_data['cards']) === 0){ ?>
		<div class="empty-state">
			<?php echo pouchIcon(); ?>
			<p><?php echo $view_data['q'] !== '' ? 'No gift cards match that search.' : 'No gift cards yet. Issue one to send to a customer, or refund an order as store credit.'; ?></p>
			<?php if($view_data['q'] === ''){ ?><a class="button" href="<?php echo appUrl('/admin/gift-cards/new'); ?>">Issue a gift card</a><?php } ?>
		</div>
	<?php }else{ ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Code</th><th scope="col">Customer</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Issued</th><th scope="col" class="num">Balance</th></tr></thead>
				<tbody>
					<?php foreach($view_data['cards'] as $c){ $status = PouchGiftCards::status($c); ?>
						<tr>
							<td><a href="<?php echo appUrl('/admin/gift-cards/'.(int)$c['id']); ?>"><code><?php echo h(PouchGiftCards::label($c)); ?></code></a></td>
							<td><?php echo $c['email'] !== null ? h($c['email']) : '<span class="muted">None</span>'; ?></td>
							<td><?php echo array('refund' => 'Store credit', 'purchase' => 'Bought in store', 'api' => 'Gift card (API)')[$c['source']] ?? 'Gift card'; ?></td>
							<td><span class="badge <?php echo h(array('Active' => 'badge-product-active', 'Used up' => 'badge-product-draft')[$status] ?? 'badge-cancelled'); ?>"><?php echo h($status); ?></span></td>
							<td class="tabular"><?php echo h(formatDate($c['created_at'], false)); ?></td>
							<td class="num"><?php echo h(money($c['balance_cents'], $c['currency'])); ?> <span class="muted">of <?php echo h(money($c['initial_cents'], $c['currency'])); ?></span></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</div>
<?php includePartial('products/_pagination'); ?>
