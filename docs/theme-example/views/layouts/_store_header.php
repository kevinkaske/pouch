<?php
//Replaces Pouch's views/layouts/_store_header.php with a copy that adds an
//announcement bar. Copy Pouch's file and change it, rather than starting over.
$settings = $application_data['settings'];
?>
<div class="example-announcement">Free shipping on orders over $75</div>
	<header class="store-header">
		<div class="wrap">
			<a class="store-name" href="<?php echo appUrl('/'); ?>"><?php if($settings['store_logo'] !== ''){ ?><img class="store-logo" src="<?php echo h(appUrl('/'.$settings['store_logo'])); ?>" alt="<?php echo h($settings['store_name']); ?>"><?php }else{ echo h($settings['store_name']); } ?></a>
			<nav class="store-nav" aria-label="Shop">
				<ul>
					<li><a href="<?php echo appUrl('/products'); ?>"<?php echo currentAttr($controller === 'products' && $action === 'index'); ?>>Shop all</a></li>
				</ul>
			</nav>
			<div class="store-tools">
				<form class="store-search" role="search" method="get" action="<?php echo appUrl('/products'); ?>">
					<label class="visually-hidden" for="store-search">Search products</label>
					<input id="store-search" type="search" name="q" placeholder="Search" value="<?php echo h($query_string['q'] ?? ''); ?>">
				</form>
				<a class="account-link" href="<?php echo appUrl($application_data['customer'] ? '/account' : '/account/sign-in'); ?>"<?php echo currentAttr($controller === 'account'); ?>><?php echo $application_data['customer'] ? 'Account' : 'Sign in'; ?></a>
				<a class="cart-link" href="<?php echo appUrl('/cart'); ?>"<?php echo currentAttr($controller === 'cart'); ?>>
					<?php echo bagIcon('cart-icon'); ?>
					Cart
					<span class="cart-count"><span class="visually-hidden">items: </span><?php echo (int)$application_data['cart_count']; ?></span>
				</a>
			</div>
		</div>
	</header>
