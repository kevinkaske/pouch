<?php
$settings = $application_data['settings'];
//The Theme page's banner, or the store name and tagline
$heading = $settings['hero_heading'] !== '' ? $settings['hero_heading'] : $settings['store_name'];
$text = $settings['hero_text'] !== '' ? $settings['hero_text'] : $settings['store_tagline'];
$has_image = $settings['hero_image'] !== '';
?>
<section class="store-hero<?php echo $has_image ? ' store-hero-with-image' : ''; ?>">
	<div class="store-hero-text">
		<h1><?php echo h($heading); ?></h1>
		<?php if($text !== ''){ ?><p><?php echo h($text); ?></p><?php } ?>
		<?php if($settings['hero_button'] !== ''){ ?><a class="button" href="<?php echo appUrl('/products'); ?>"><?php echo h($settings['hero_button']); ?></a><?php } ?>
	</div>
	<?php if($has_image){ ?>
		<img class="store-hero-image" src="<?php echo h(appUrl('/'.$settings['hero_image'])); ?>" alt="">
	<?php } ?>
</section>

<?php if(count($view_data['categories']) > 0){ ?>
	<nav aria-label="Categories">
		<ul class="category-pills">
			<?php foreach($view_data['categories'] as $category){ ?>
				<li><a href="<?php echo appUrl('/category/'.$category['slug']); ?>"><?php echo h($category['name']); ?></a></li>
			<?php } ?>
		</ul>
	</nav>
<?php } ?>

<div class="section-head">
	<h2>New arrivals</h2>
	<a href="<?php echo appUrl('/products'); ?>">Shop all</a>
</div>
<?php if(count($view_data['products']) === 0){ ?>
	<div class="empty">
		<?php echo bagIcon(); ?>
		<p>There's nothing for sale yet. Check back soon.</p>
	</div>
<?php }else{ ?>
	<?php storePartial('products/_grid'); ?>
<?php } ?>
