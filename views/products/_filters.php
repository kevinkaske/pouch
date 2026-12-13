<?php
//Filter and sort for a product listing. A GET form for sort, price and stock,
//and links for option choices, so it all works without JavaScript.
$filters = $view_data['filters'];
$facets = $view_data['facets'];
$path = appUrl($view_data['listing_path']);
//Only the filters this page understands, so links don't carry junk
$query = array('q' => $filters['q'], 'sort' => in_array($filters['sort'], array('name', 'relevance'), true) ? '' : $filters['sort'],
	'min' => $filters['min'] !== null ? PouchMoney::toDecimalString($filters['min']) : '', 'max' => $filters['max'] !== null ? PouchMoney::toDecimalString($filters['max']) : '',
	'in_stock' => $filters['in_stock'] ? '1' : '');
foreach($filters['options'] as $key => $values){
	if(isset($facets['options'][$key])){
		$query[$key] = implode(',', $values);
	}
}
$active = count(array_filter($query, function($v, $k){ return $v !== '' && $k !== 'q' && $k !== 'sort'; }, ARRAY_FILTER_USE_BOTH));
$sorts = PouchListing::SORTS;
if($filters['q'] === ''){ unset($sorts['relevance']); }
$total = (int)$view_data['total'];
?>
<div class="listing-bar">
	<p class="listing-count" role="status"><?php echo $total; ?> <?php echo $total === 1 ? 'product' : 'products'; ?></p>
	<details class="listing-filters"<?php echo PouchListing::filtered($filters) ? ' open' : ''; ?>>
		<summary>Filter and sort<?php echo $active > 0 ? ' <span class="filter-count">'.$active.'<span class="visually-hidden"> active</span></span>' : ''; ?></summary>
		<div class="listing-filters-body">
			<form method="get" action="<?php echo h($path); ?>" class="filter-form">
				<?php if($filters['q'] !== ''){ ?><input type="hidden" name="q" value="<?php echo h($filters['q']); ?>"><?php } ?>
				<?php foreach($facets['options'] as $key => $facet){ if(($query[$key] ?? '') !== ''){ ?><input type="hidden" name="<?php echo h($key); ?>" value="<?php echo h($query[$key]); ?>"><?php } } ?>
				<div class="field">
					<label for="filter-sort">Sort by</label>
					<select id="filter-sort" name="sort">
						<?php foreach($sorts as $key => $label){ ?><option value="<?php echo h($key); ?>"<?php echo $filters['sort'] === $key ? ' selected' : ''; ?>><?php echo h($label); ?></option><?php } ?>
					</select>
				</div>
				<fieldset class="price-range">
					<legend>Price</legend>
					<label class="visually-hidden" for="filter-min">Lowest price</label>
					<input id="filter-min" type="text" name="min" inputmode="decimal" value="<?php echo h($query['min']); ?>" placeholder="<?php echo h(money($facets['min'])); ?>">
					<span aria-hidden="true">to</span>
					<label class="visually-hidden" for="filter-max">Highest price</label>
					<input id="filter-max" type="text" name="max" inputmode="decimal" value="<?php echo h($query['max']); ?>" placeholder="<?php echo h(money($facets['max'])); ?>">
				</fieldset>
				<div class="check">
					<input id="filter-in_stock" type="checkbox" name="in_stock" value="1"<?php echo $filters['in_stock'] ? ' checked' : ''; ?>>
					<label for="filter-in_stock">In stock only</label>
				</div>
				<button class="button button-secondary" type="submit">Apply</button>
			</form>
			<?php foreach($facets['options'] as $key => $facet){ $selected = $filters['options'][$key] ?? array(); ?>
				<div class="filter-group" role="group" aria-labelledby="filter-<?php echo h($key); ?>">
					<p class="filter-label" id="filter-<?php echo h($key); ?>"><?php echo h($facet['name']); ?></p>
					<ul class="filter-choices">
						<?php foreach($facet['values'] as $value => $count){ $value = (string)$value; $on = in_array($value, $selected, true); ?>
							<li><a href="<?php echo h($path.PouchListing::toggle($query, $key, $value, $selected)); ?>"<?php echo $on ? ' aria-current="true"' : ''; ?> rel="nofollow"><?php echo h($value); ?><span class="visually-hidden"><?php echo $on ? ', selected' : ''; ?></span> <span class="choice-count">(<?php echo (int)$count; ?>)</span></a></li>
						<?php } ?>
					</ul>
				</div>
			<?php } ?>
			<?php if($active > 0 || !in_array($filters['sort'], array('name', 'relevance'), true)){ ?>
				<p><a href="<?php echo h($path.PouchListing::link(array('q' => $filters['q']), array())); ?>">Clear filters</a></p>
			<?php } ?>
		</div>
	</details>
</div>
