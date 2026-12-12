<?php $current = $view_data['current_category']; ?>
<h1><?php echo h($view_data['heading']); ?></h1>
<?php if($current && $current['description']){ ?><p class="muted"><?php echo h($current['description']); ?></p><?php } ?>

<?php if(count($view_data['categories']) > 0){ ?>
	<nav aria-label="Categories">
		<ul class="category-pills">
			<li><a href="<?php echo appUrl('/products'); ?>"<?php echo currentAttr(!$current && $view_data['q'] === ''); ?>>All</a></li>
			<?php foreach($view_data['categories'] as $category){ ?>
				<li><a href="<?php echo appUrl('/category/'.$category['slug']); ?>"<?php echo currentAttr($current && $current['id'] === $category['id']); ?>><?php echo h($category['name']); ?></a></li>
			<?php } ?>
		</ul>
	</nav>
<?php } ?>

<?php if(count($view_data['products']) === 0){ ?>
	<div class="empty">
		<?php echo bagIcon(); ?>
		<p><?php echo $view_data['q'] !== '' ? 'No products match your search.' : 'There are no products here yet.'; ?></p>
	</div>
<?php }else{ ?>
	<?php includePartial('products/_grid'); ?>
	<?php includePartial('products/_pagination'); ?>
<?php } ?>
