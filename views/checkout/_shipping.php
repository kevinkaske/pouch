<?php
//Shipping choices for the address on the checkout form. Replaced by the
//checkout script when the country or state changes.
$rates = $view_data['rates'];
$chosen = $view_data['rate'];
$e = $view_data['errors'] ?? array();
$currency = $application_data['settings']['currency'];
?>
<?php if(!($view_data['needs_shipping'] ?? true)){ ?>
<div id="shipping-options" hidden></div>
<?php return; } ?>
<fieldset id="shipping-options" class="shipping-options" aria-live="polite">
	<legend>Shipping method</legend>
	<?php if(!$view_data['ships_to']){ ?>
		<p class="notice-inline">Sorry, we don't ship to <?php echo h($view_data['country_name']); ?> yet.</p>
	<?php }elseif(!empty($view_data['too_heavy'])){ ?>
		<p class="notice-inline"><?php echo h(PouchShipping::tooHeavyMessage($view_data['country_name'])); ?></p>
	<?php }else{ ?>
		<?php echo fieldError($e, 'shipping_rate'); ?>
		<?php foreach($rates as $rate){ $price = PouchShipping::price($rate, $view_data['goods_cents']); ?>
			<label class="rate-option">
				<input type="radio" name="shipping_rate" value="<?php echo (int)$rate['id']; ?>"<?php echo $chosen && (int)$chosen['id'] === (int)$rate['id'] ? ' checked' : ''; ?>>
				<span class="rate-name"><?php echo h($rate['name']); ?>
					<?php if($rate['free_over_cents'] !== null && $price > 0){ ?><span class="hint">Free on orders of <?php echo h(PouchMoney::format($rate['free_over_cents'], $currency)); ?> or more</span><?php } ?>
				</span>
				<span class="rate-price"><?php echo $price === 0 ? 'Free' : h(PouchMoney::format($price, $currency)); ?></span>
			</label>
		<?php } ?>
	<?php } ?>
</fieldset>
