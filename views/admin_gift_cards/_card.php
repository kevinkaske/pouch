<?php
$c = $view_data['card'];
$f = $view_data['fields'];
$e = $view_data['errors'];
$issued = $view_data['issued'];
$status = PouchGiftCards::status($c);
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/gift-cards'); ?>">Gift cards</a></p>
		<h1><?php echo $c['source'] === 'refund' ? 'Store credit' : 'Gift card'; ?> <code><?php echo h(PouchGiftCards::label($c)); ?></code></h1>
	</div>
</div>
<?php if($view_data['undelivered'] !== null && $issued === null){ $u = $view_data['undelivered']; ?>
	<div class="notice-box">
		<p><strong>The email with this card's code couldn't be sent to <?php echo h($c['email']); ?>.</strong> <?php echo $u['can_resend'] ? 'Check the address, then send it again. If the address is wrong, issue a replacement code and pass it on yourself.' : 'It can\'t be sent again, so issue a replacement code.'; ?></p>
		<?php if($u['email_error'] !== null){ ?><p class="muted">The last problem: <?php echo h(strip_tags($u['email_error'])); ?></p><?php } ?>
		<?php if($u['can_resend']){ ?>
			<form method="post" action="<?php echo appUrl('/admin/gift-cards/resend/'.(int)$c['id']); ?>">
				<?php echo csrfField(); ?>
				<button class="button button-secondary" type="submit">Resend</button>
			</form>
		<?php } ?>
	</div>
<?php } ?>
<?php if($issued !== null){ ?>
	<div class="notice-box" role="status">
		<strong><?php echo $issued['replaced'] ? 'The old code no longer works. The new code is:' : 'Gift card issued. Its code is:'; ?></strong>
		<p class="gift-card-code"><code><?php echo h($issued['code']); ?></code></p>
		<p><?php echo $issued['sent'] ? 'Pouch is emailing it to '.h($c['email']).'. ' : ''; ?>This is the only time Pouch shows the code. Copy it now if you're giving it out yourself.</p>
	</div>
<?php } ?>
<div class="grid-2">
	<div>
		<section class="card card-flush" aria-labelledby="history-heading">
			<h2 id="history-heading" class="card-title">History</h2>
			<div class="table-wrap">
				<table class="data">
					<thead><tr><th scope="col">Date</th><th scope="col">What happened</th><th scope="col" class="num">Amount</th></tr></thead>
					<tbody>
						<?php foreach($view_data['history'] as $t){ ?>
							<tr>
								<td class="tabular"><?php echo h(formatDate($t['created_at'])); ?></td>
								<td>
									<?php echo h(PouchGiftCards::KINDS[$t['kind']] ?? $t['kind']); ?>
									<?php if($t['order_number'] !== null){ ?> · <a href="<?php echo appUrl('/admin/orders/'.$t['order_number']); ?>">Order <?php echo h($t['order_number']); ?></a><?php } ?>
									<?php if($t['admin_name'] !== null){ ?> · <?php echo h($t['admin_name']); ?><?php } ?>
									<?php if($t['note'] !== null){ ?><div class="muted"><?php echo h($t['note']); ?></div><?php } ?>
								</td>
								<td class="num"><?php if((int)$t['amount_cents'] !== 0){ ?><?php echo (int)$t['amount_cents'] > 0 ? '+' : '−'; ?><?php echo h(money(abs((int)$t['amount_cents']), $c['currency'])); ?><?php } ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		</section>
		<section class="card" aria-labelledby="adjust-heading">
			<h2 id="adjust-heading">Change the balance</h2>
			<form method="post" action="<?php echo appUrl('/admin/gift-cards/adjust/'.(int)$c['id']); ?>" novalidate>
				<?php echo csrfField(); ?>
				<?php echo errorSummary($e); ?>
				<div class="field">
					<label for="field-adjust">Amount</label>
					<span class="hint" id="adjust-hint">To add, such as 10.00, or to take off, such as -10.00.</span>
					<input id="field-adjust" type="text" inputmode="decimal" name="adjust" value="<?php echo h($f['adjust']); ?>" style="max-width: 200px" aria-describedby="adjust-hint<?php echo isset($e['adjust']) ? ' adjust-error' : ''; ?>"<?php echo isset($e['adjust']) ? ' aria-invalid="true"' : ''; ?>>
					<?php echo fieldError($e, 'adjust'); ?>
				</div>
				<div class="field">
					<label for="field-note">Reason</label>
					<input id="field-note" type="text" name="note" value="<?php echo h($f['note']); ?>" maxlength="255"<?php echo fieldErrorAttrs($e, 'note'); ?>>
					<?php echo fieldError($e, 'note'); ?>
				</div>
				<button class="button button-secondary" type="submit">Change balance</button>
			</form>
		</section>
	</div>
	<aside>
		<section class="card" aria-labelledby="card-heading">
			<h2 id="card-heading">Balance</h2>
			<p class="gift-card-balance"><?php echo h(money($c['balance_cents'], $c['currency'])); ?></p>
			<p class="muted">of <?php echo h(money($c['initial_cents'], $c['currency'])); ?> · <span class="badge <?php echo h(array('Active' => 'badge-product-active', 'Used up' => 'badge-product-draft')[$status] ?? 'badge-cancelled'); ?>"><?php echo h($status); ?></span></p>
			<dl class="details">
				<dt>Customer</dt><dd><?php echo $c['email'] !== null ? h($c['email']) : '<span class="muted">None</span>'; ?></dd>
				<dt>Issued</dt><dd><?php echo h(formatDate($c['created_at'])); ?></dd>
				<?php if($view_data['order_number'] !== null){ ?><dt>For order</dt><dd><a href="<?php echo appUrl('/admin/orders/'.$view_data['order_number']); ?>"><?php echo h($view_data['order_number']); ?></a></dd><?php } ?>
				<?php if($c['note'] !== null){ ?><dt>Note</dt><dd><?php echo h($c['note']); ?></dd><?php } ?>
			</dl>
			<form method="post" action="<?php echo appUrl('/admin/gift-cards/'.($c['disabled_at'] === null ? 'disable' : 'enable').'/'.(int)$c['id']); ?>">
				<?php echo csrfField(); ?>
				<?php if($c['disabled_at'] === null){ ?>
					<p class="muted">Disable a card that was lost or shared by mistake. Its balance is kept.</p>
					<button class="button button-secondary" type="submit">Disable card</button>
				<?php }else{ ?>
					<p class="muted">Disabled <?php echo h(formatDate($c['disabled_at'])); ?>. It can't be spent.</p>
					<button class="button button-secondary" type="submit">Enable card</button>
				<?php } ?>
			</form>
		</section>
		<?php if($c['disabled_at'] === null){ ?>
			<section class="card" aria-labelledby="replace-heading">
				<h2 id="replace-heading">Replace the code</h2>
				<p class="muted">For a code that was lost, never arrived, or was seen by someone else. The balance and history stay. <?php echo $c['email'] !== null ? 'The new code is emailed to '.h($c['email']).'.' : 'This card has no email address, so you\'ll need to pass the new code on yourself.'; ?></p>
				<form method="post" action="<?php echo appUrl('/admin/gift-cards/replace/'.(int)$c['id']); ?>" data-confirm="Replace the code ending in <?php echo h($c['last4']); ?>? It will stop working right away, and this can't be undone.">
					<?php echo csrfField(); ?>
					<input type="hidden" name="last4" value="<?php echo h($c['last4']); ?>">
					<button class="button button-secondary" type="submit">Issue a replacement code</button>
				</form>
			</section>
		<?php } ?>
	</aside>
</div>
