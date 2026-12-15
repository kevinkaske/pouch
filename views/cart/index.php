<h1>Your cart</h1>
<?php foreach($view_data['notices'] as $notice){ ?>
	<p class="notice-box" role="status"><?php echo h($notice); ?></p>
<?php } ?>

<?php if(count($view_data['lines']) === 0){ ?>
	<div class="empty">
		<?php echo bagIcon(); ?>
		<p>Your cart is empty.</p>
		<p><a class="button" href="<?php echo appUrl('/products'); ?>">Continue shopping</a></p>
	</div>
<?php }else{ ?>
	<div class="cart-layout">
		<div>
			<form id="cart-update" method="post" action="<?php echo appUrl('/cart/update'); ?>">
				<?php echo csrfField(); ?>
			</form>
			<table class="cart-table">
				<thead>
					<tr><th scope="col">Item</th><th scope="col">Quantity</th><th scope="col" class="num">Total</th><th scope="col"><span class="visually-hidden">Remove</span></th></tr>
				</thead>
				<tbody>
					<?php foreach($view_data['lines'] as $n => $line){ $p = $line['product']; $image = productImageUrl($p, $line['variant'], 'small'); $label = $p['name'].($line['variant_name'] ? ', '.$line['variant_name'] : ''); ?>
						<tr>
							<td class="item">
								<div class="cart-item">
									<?php if($image){ ?><img class="product-image" src="<?php echo h($image); ?>" alt=""><?php }else{ ?><div class="product-image product-image-empty"><?php echo bagIcon(); ?></div><?php } ?>
									<div>
										<a href="<?php echo appUrl('/products/'.$p['slug'].($line['variant'] ? '?variant='.(int)$line['variant']['id'] : '')); ?>"><?php echo h($p['name']); ?></a>
										<?php if($line['variant_name']){ ?><div class="variant-name"><?php echo h($line['variant_name']); ?></div><?php } ?>
										<?php if(!empty($line['gift'])){ ?><span class="gift-for"><?php echo h(PouchGiftCardSales::describe($line['gift'])); ?></span><?php } ?>
										<div class="stock-note tabular"><?php echo h(money($line['unit_price_cents'])); ?> each</div>
									</div>
								</div>
							</td>
							<td>
								<label class="visually-hidden" for="qty-<?php echo (int)$n; ?>">Quantity of <?php echo h($label); ?></label>
								<input form="cart-update" id="qty-<?php echo (int)$n; ?>" type="number" name="quantities[<?php echo h($line['key']); ?>]" value="<?php echo (int)$line['quantity']; ?>" min="0" max="<?php echo $p['is_software'] ? 1 : PouchCart::MAX_QUANTITY; ?>" inputmode="numeric">
							</td>
							<td class="num"><?php echo h(money($line['line_total_cents'])); ?></td>
							<td>
								<form method="post" action="<?php echo appUrl('/cart/remove'); ?>">
									<?php echo csrfField(); ?>
									<input type="hidden" name="key" value="<?php echo h($line['key']); ?>">
									<button class="button-link" type="submit">Remove<span class="visually-hidden"> <?php echo h($label); ?></span></button>
								</form>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
			<p class="actions"><button class="button button-secondary" type="submit" form="cart-update">Update cart</button> <a href="<?php echo appUrl('/products'); ?>">Continue shopping</a></p>
		</div>
		<aside class="summary" aria-label="Order summary">
			<?php storePartial('cart/_summary'); ?>
			<?php if(!empty($view_data['discount'])){ ?>
				<form class="discount-form" method="post" action="<?php echo appUrl('/cart/discount/remove'); ?>">
					<?php echo csrfField(); ?>
					<p><?php echo h($view_data['discount']['code']); ?>: <?php echo h(PouchDiscounts::describe($view_data['discount'], $application_data['settings']['currency'])); ?>. <button class="button-link" type="submit">Remove<span class="visually-hidden"> discount code</span></button></p>
				</form>
			<?php } ?>
			<?php if(!empty($view_data['gift_card'])){ ?>
				<form class="discount-form" method="post" action="<?php echo appUrl('/cart/gift-card/remove'); ?>">
					<?php echo csrfField(); ?>
					<p>Gift card <?php echo h(PouchGiftCards::label($view_data['gift_card'])); ?>: <?php echo h(money($view_data['gift_card']['balance_cents'])); ?> to spend at checkout. <button class="button-link" type="submit">Remove<span class="visually-hidden"> gift card</span></button></p>
				</form>
			<?php } ?>
			<?php $code_discount = empty($view_data['discount']) && $view_data['has_discounts']; ?>
			<?php if($code_discount || $view_data['has_gift_cards']){ ?>
				<form class="discount-form" method="post" action="<?php echo appUrl('/cart/discount'); ?>">
					<?php echo csrfField(); ?>
					<label for="discount-code"><?php echo $code_discount && $view_data['has_gift_cards'] ? 'Discount or gift card code' : ($code_discount ? 'Discount code' : 'Gift card code'); ?></label>
					<div class="discount-row">
						<input id="discount-code" type="text" name="code" autocomplete="off" autocapitalize="characters" spellcheck="false">
						<button class="button button-secondary" type="submit">Apply</button>
					</div>
				</form>
			<?php } ?>
			<a class="button" href="<?php echo appUrl('/checkout'); ?>">Check out</a>
		</aside>
	</div>
<?php } ?>
