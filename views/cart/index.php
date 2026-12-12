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
					<?php foreach($view_data['lines'] as $line){ $p = $line['product']; $image = productImageUrl($p); ?>
						<tr>
							<td class="item">
								<div class="cart-item">
									<?php if($image){ ?><img class="product-image" src="<?php echo h($image); ?>" alt=""><?php }else{ ?><div class="product-image product-image-empty"><?php echo bagIcon(); ?></div><?php } ?>
									<div>
										<a href="<?php echo appUrl('/products/'.$p['slug']); ?>"><?php echo h($p['name']); ?></a>
										<div class="stock-note tabular"><?php echo h(money($p['price_cents'])); ?> each</div>
									</div>
								</div>
							</td>
							<td>
								<label class="visually-hidden" for="qty-<?php echo (int)$p['id']; ?>">Quantity of <?php echo h($p['name']); ?></label>
								<input form="cart-update" id="qty-<?php echo (int)$p['id']; ?>" type="number" name="quantities[<?php echo (int)$p['id']; ?>]" value="<?php echo (int)$line['quantity']; ?>" min="0" max="<?php echo PouchCart::MAX_QUANTITY; ?>" inputmode="numeric">
							</td>
							<td class="num"><?php echo h(money($line['line_total_cents'])); ?></td>
							<td>
								<form method="post" action="<?php echo appUrl('/cart/remove'); ?>">
									<?php echo csrfField(); ?>
									<input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
									<button class="button-link" type="submit">Remove<span class="visually-hidden"> <?php echo h($p['name']); ?></span></button>
								</form>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
			<p class="actions"><button class="button button-secondary" type="submit" form="cart-update">Update cart</button> <a href="<?php echo appUrl('/products'); ?>">Continue shopping</a></p>
		</div>
		<aside class="summary" aria-label="Order summary">
			<?php includePartial('cart/_summary'); ?>
			<a class="button" href="<?php echo appUrl('/checkout'); ?>">Check out</a>
		</aside>
	</div>
<?php } ?>
