<?php
global $card_product;
?>
<ul class="product-grid">
	<?php foreach($view_data['products'] as $card_product){ storePartial('products/_card'); } ?>
</ul>
