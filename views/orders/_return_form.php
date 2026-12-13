<?php
$o = $view_data['order'];
$f = $view_data['fields'];
$e = $view_data['errors'];
?>
<p class="breadcrumb"><a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Order <?php echo h($o['number']); ?></a></p>
<h1>Return items</h1>
<p class="muted">You can ask for a return until <?php echo h(formatDate($view_data['return_ends'], false)); ?>. We'll look at your request and email you, usually within a couple of days.</p>
<form class="return-form" method="post" action="<?php echo appUrl('/orders/return/create/'.$o['access_token']); ?>" novalidate>
	<?php echo csrfField(); ?>
	<?php echo errorSummary($e); ?>
	<fieldset id="field-quantity">
		<legend>What would you like to return?</legend>
		<?php echo fieldError($e, 'quantity'); ?>
		<table class="cart-table">
			<thead><tr><th scope="col">Item</th><th scope="col" class="num">Ordered</th><th scope="col" class="num">Return</th><?php if(count($view_data['exchange_choices']) > 0){ ?><th scope="col">Exchange for</th><?php } ?></tr></thead>
			<tbody>
				<?php foreach($view_data['items'] as $item){ $left = $view_data['returnable'][(int)$item['id']] ?? 0; if($left === 0){ continue; } $id = 'quantity-'.(int)$item['id']; ?>
					<tr>
						<td class="item"><label for="<?php echo h($id); ?>"><?php echo h($item['name']); ?></label><?php if($item['variant_name']){ ?> <span class="variant-name"><?php echo h($item['variant_name']); ?></span><?php } ?></td>
						<td class="num"><?php echo (int)$item['quantity']; ?><?php if($left < (int)$item['quantity']){ ?><div class="stock-note"><?php echo (int)$item['quantity'] - $left; ?> returned</div><?php } ?></td>
						<td class="num"><input id="<?php echo h($id); ?>" type="number" min="0" max="<?php echo (int)$left; ?>" inputmode="numeric" name="quantity[<?php echo (int)$item['id']; ?>]" value="<?php echo h((string)($f['quantity'][$item['id']] ?? '0')); ?>"></td>
						<?php if(count($view_data['exchange_choices']) > 0){ $options = $view_data['exchange_choices'][(int)$item['id']] ?? null; ?>
							<td class="exchange-choice">
								<?php if($options === null){ ?>
									<span class="stock-note">Can't be exchanged</span>
								<?php }elseif(isset($options[0])){ ?>
									<span class="stock-note"><?php echo $options[0]['allowed'] ? 'Exchange for the same item' : 'Out of stock to exchange'; ?></span>
								<?php }else{ $chosen = (int)($f['exchange'][$item['id']] ?? $item['variant_id']); ?>
									<label class="exchange-label" for="exchange-<?php echo (int)$item['id']; ?>">Exchange for<span class="visually-hidden"> (<?php echo h($item['name']); ?>)</span></label>
									<select id="exchange-<?php echo (int)$item['id']; ?>" name="exchange[<?php echo (int)$item['id']; ?>]">
										<?php foreach($options as $variant_id => $option){ ?>
											<option value="<?php echo (int)$variant_id; ?>"<?php echo $variant_id === $chosen ? ' selected' : ''; ?><?php echo $option['allowed'] ? '' : ' disabled'; ?>><?php echo h($option['label']); ?><?php echo !$option['in_stock'] ? ' (out of stock)' : (!$option['allowed'] ? ' (costs more)' : ''); ?></option>
										<?php } ?>
									</select>
								<?php } ?>
							</td>
						<?php } ?>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</fieldset>
	<div class="field">
		<label for="field-reason">Why are you returning them?</label>
		<textarea id="field-reason" name="reason" rows="3" maxlength="500"<?php echo fieldErrorAttrs($e, 'reason'); ?>><?php echo h($f['reason']); ?></textarea>
		<?php echo fieldError($e, 'reason'); ?>
	</div>
	<fieldset>
		<legend>What would you like back?</legend>
		<div class="check">
			<input id="field-refund_to-original" type="radio" name="refund_to" value="original"<?php echo $f['refund_to'] !== PouchRefunds::STORE_CREDIT ? ' checked' : ''; ?>>
			<label for="field-refund_to-original">A refund <span class="hint">To the way you paid.</span></label>
		</div>
		<div class="check">
			<input id="field-refund_to-store_credit" type="radio" name="refund_to" value="<?php echo h(PouchRefunds::STORE_CREDIT); ?>"<?php echo $f['refund_to'] === PouchRefunds::STORE_CREDIT ? ' checked' : ''; ?>>
			<label for="field-refund_to-store_credit">Store credit <span class="hint">On a gift card to spend in the store.</span></label>
		</div>
		<?php if(count($view_data['exchange_choices']) > 0){ ?>
			<div class="check" id="field-exchange">
				<input id="field-refund_to-exchange" type="radio" name="refund_to" value="<?php echo h(PouchReturns::EXCHANGE); ?>"<?php echo $f['refund_to'] === PouchReturns::EXCHANGE ? ' checked' : ''; ?>>
				<label for="field-refund_to-exchange">An exchange <span class="hint">We'll send what you chose for each item, at no charge. If it costs less, we'll refund the difference.</span></label>
			</div>
			<?php echo fieldError($e, 'exchange'); ?>
		<?php } ?>
	</fieldset>
	<p class="actions"><button class="button" type="submit">Request return</button> <a href="<?php echo appUrl('/orders/'.$o['access_token']); ?>">Cancel</a></p>
</form>
