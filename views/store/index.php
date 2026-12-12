<?php $settings = $application_data['settings']; ?>
<section class="store-hero">
	<h1><?php echo h($settings['store_name']); ?></h1>
	<?php if($settings['store_tagline'] !== ''){ ?><p><?php echo h($settings['store_tagline']); ?></p><?php } ?>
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
	<?php includePartial('products/_grid'); ?>
<?php } ?>
