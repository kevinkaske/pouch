<?php
//Storefront header: store name or logo, navigation, search, account and cart
$settings = $application_data['settings'];
list($color_mode, $color_switch) = PouchThemes::mode($settings);
?>
	<header class="store-header">
		<div class="wrap">
			<a class="store-name" href="<?php echo appUrl('/'); ?>"><?php if($settings['store_logo'] !== ''){ ?><img class="store-logo<?php echo $settings['store_logo_dark'] !== '' ? ' store-logo-light' : ''; ?>" src="<?php echo h(appUrl('/'.$settings['store_logo'])); ?>" alt="<?php echo h($settings['store_name']); ?>"><?php if($settings['store_logo_dark'] !== ''){ ?><img class="store-logo store-logo-dark" src="<?php echo h(appUrl('/'.$settings['store_logo_dark'])); ?>" alt="<?php echo h($settings['store_name']); ?>"><?php } ?><?php }else{ echo h($settings['store_name']); } ?></a>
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
				<?php if($color_switch){ ?>
					<button class="color-mode-switch" type="button" aria-pressed="false" data-color-mode-switch="<?php echo h($color_mode); ?>" hidden>
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
						<span class="visually-hidden">Dark mode</span>
					</button>
				<?php } ?>
				<a class="cart-link" href="<?php echo appUrl('/cart'); ?>"<?php echo currentAttr($controller === 'cart'); ?>>
					<?php echo bagIcon('cart-icon'); ?>
					Cart
					<span class="cart-count"><span class="visually-hidden">items: </span><?php echo (int)$application_data['cart_count']; ?></span>
				</a>
			</div>
		</div>
	</header>
