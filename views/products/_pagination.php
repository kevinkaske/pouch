<?php
//Previous / next links that keep the current query string
$page = $view_data['page'];
$total = $view_data['total_pages'];
if($total > 1){
	$link = function($p) use ($query_string){
		$params = $query_string;
		unset($params['page']);
		$params['page'] = $p;
		return '?'.http_build_query($params);
	};
?>
<nav class="pagination" aria-label="Pages">
	<?php if($page > 1){ ?><a class="button button-secondary" href="<?php echo h($link($page - 1)); ?>">Previous</a><?php } ?>
	<span class="tabular">Page <?php echo (int)$page; ?> of <?php echo (int)$total; ?></span>
	<?php if($page < $total){ ?><a class="button button-secondary" href="<?php echo h($link($page + 1)); ?>">Next</a><?php } ?>
</nav>
<?php } ?>
