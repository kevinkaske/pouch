<?php
$o = $view_data['order'];
$f = $view_data['fields'];
$e = $view_data['errors'];
$provider = $view_data['provider'];
$symbol = PouchMoney::CURRENCIES[$o['currency']]['symbol'] ?? $o['currency'];
$remaining = PouchRefunds::remaining($o);
$any_returnable = array_sum($view_data['returnable']) > 0;
?>
<div class="page-header">
	<div>
		<p class="breadcrumb"><a href="<?php echo appUrl('/admin/orders/'.$o['number']); ?>">Order #<?php echo h($o['number']); ?></a></p>
		<h1>Refund or return</h1>
	</div>
</div>
<form method="post" action="<?php echo appUrl('/admin/orders/refund/create/'.$o['number']); ?>" novalidate style="max-width: 820px" data-refund-form data-shipping="<?php echo (int)$o['shipping_cents']; ?>" data-remaining="<?php echo (int)$remaining; ?>">
	<?php echo csrfField(); ?>
	<?php if(!empty($f['return'])){ ?><input type="hidden" name="return" value="<?php echo (int)$f['return']; ?>"><p class="notice-box">Refunding the customer's approved return. The items and amount are filled in from their request: check them against what arrived.</p><?php } ?>
	<?php echo errorSummary($e); ?>
	<section class="card card-flush" aria-labelledby="returned-heading">
		<h2 id="returned-heading" class="card-title">Items returned</h2>
		<p class="muted card-intro">Choose what the customer is sending back, if anything. Leave everything at 0 to refund money only.</p>
		<?php echo fieldError($e, 'quantity'); ?>
		<div class="table-wrap">
			<table class="data">
				<thead><tr><th scope="col">Item</th><th scope="col" class="num">Paid each</th><th scope="col" class="num">Ordered</th><th scope="col" class="num">Return</th></tr></thead>
				<tbody>
					<?php foreach($view_data['items'] as $item){ $left = $view_data['returnable'][(int)$item['id']] ?? 0; $id = 'quantity-'.(int)$item['id']; ?>
						<tr>
							<td><label for="<?php echo h($id); ?>"><?php echo h($item['name']); ?></label><?php if($item['variant_name']){ ?><div class="muted"><?php echo h($item['variant_name']); ?></div><?php } ?></td>
							<td class="num"><?php echo h(money((int)round(PouchRefunds::unitPaid($o, $item)), $o['currency'])); ?></td>
							<td class="num"><?php echo (int)$item['quantity']; ?><?php if($left < (int)$item['quantity']){ ?><div class="muted"><?php echo (int)$item['quantity'] - $left; ?> returned</div><?php } ?></td>
							<td class="num">
								<?php if($left > 0){ ?>
									<input id="<?php echo h($id); ?>" class="qty-input" type="number" min="0" max="<?php echo (int)$left; ?>" name="quantity[<?php echo (int)$item['id']; ?>]" value="<?php echo h((string)($f['quantity'][$item['id']] ?? '0')); ?>" data-unit="<?php echo h((string)PouchRefunds::unitPaid($o, $item)); ?>">
								<?php }else{ ?>
									<span class="muted">All returned</span>
								<?php } ?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
		<?php if($any_returnable){ ?>
			<div class="field check card-intro">
				<input id="field-restock" type="checkbox" name="restock" value="1"<?php echo $f['restock'] ? ' checked' : ''; ?>>
				<label for="field-restock">Put returned items back in stock <span class="hint">Leave this off for damaged items.</span></label>
			</div>
		<?php } ?>
	</section>
	<section class="card" aria-labelledby="refund-heading">
		<h2 id="refund-heading">Refund</h2>
		<div class="field">
			<label for="field-amount">Amount to refund</label>
			<span class="hint" id="amount-hint">Up to <?php echo h(money($remaining, $o['currency'])); ?><?php echo (int)$o['refunded_cents'] > 0 ? ' (the rest was already refunded)' : ''; ?>. Choosing items fills in what the customer paid for them, including discount and tax. Enter 0 to record a return without a refund.</span>
			<div class="input-prefix" style="max-width: 200px"><span aria-hidden="true"><?php echo h($symbol); ?></span><input id="field-amount" type="text" inputmode="decimal" name="amount" value="<?php echo h($f['amount']); ?>" aria-describedby="amount-hint<?php echo isset($e['amount']) ? ' amount-error' : ''; ?>"<?php echo isset($e['amount']) ? ' aria-invalid="true"' : ''; ?>></div>
			<?php echo fieldError($e, 'amount'); ?>
		</div>
		<?php if((int)$o['shipping_cents'] > 0){ ?>
			<div class="field check">
				<input id="field-include_shipping" type="checkbox" data-include-shipping>
				<label for="field-include_shipping">Include shipping (<?php echo h(money($o['shipping_cents'], $o['currency'])); ?>) in the amount</label>
			</div>
		<?php } ?>
		<fieldset class="field">
			<legend>Refund to</legend>
			<?php if($view_data['to_original'] > 0){ ?>
				<div class="check">
					<input id="field-to-original" type="radio" name="to" value="original"<?php echo $f['to'] !== PouchRefunds::STORE_CREDIT ? ' checked' : ''; ?>>
					<label for="field-to-original">The original payment
						<span class="hint">
							<?php if($provider){ ?>
								The money goes back to the customer's card or account through <?php echo h($provider->name()); ?>.
							<?php }elseif($o['payment_method'] === 'manual'){ ?>
								This order was paid manually, so Pouch records the refund and you pay the money back yourself.
							<?php }else{ ?>
								Pouch can't refund this payment because its payment provider isn't set up. Refund it with the provider, and record any returned items here with an amount of 0.
							<?php } ?>
							<?php if((int)$o['gift_card_cents'] > 0){ ?>Up to <?php echo h(money($view_data['to_original'], $o['currency'])); ?>: a gift card paid the rest.<?php } ?>
						</span>
					</label>
				</div>
			<?php } ?>
			<div class="check">
				<input id="field-to-store_credit" type="radio" name="to" value="<?php echo h(PouchRefunds::STORE_CREDIT); ?>"<?php echo $f['to'] === PouchRefunds::STORE_CREDIT ? ' checked' : ''; ?>>
				<label for="field-to-store_credit">Store credit
					<span class="hint"><?php echo $o['gift_card_id'] !== null ? 'Added back to the gift card the customer paid with.' : 'Put on a new gift card for the customer to spend in the store.'; ?></span>
				</label>
			</div>
		</fieldset>
		<div class="field">
			<label for="field-reason">Reason <span class="muted">(optional)</span></label>
			<span class="hint">For your records. Shown on the order's timeline, not to the customer.</span>
			<textarea id="field-reason" class="short" name="reason" rows="2" maxlength="500"<?php echo fieldErrorAttrs($e, 'reason'); ?>><?php echo h($f['reason']); ?></textarea>
			<?php echo fieldError($e, 'reason'); ?>
		</div>
		<div class="field check">
			<input id="field-notify" type="checkbox" name="notify" value="1"<?php echo $f['notify'] ? ' checked' : ''; ?>>
			<label for="field-notify">Email the customer about it</label>
		</div>
	</section>
	<div class="actions">
		<button class="button" type="submit">Refund</button>
		<a class="button button-secondary" href="<?php echo appUrl('/admin/orders/'.$o['number']); ?>">Cancel</a>
	</div>
</form>
