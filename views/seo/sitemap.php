<?php
$url = function($path, $updated_at = null){
	$xml = '<url><loc>'.h(appUrl($path)).'</loc>';
	if($updated_at){
		$xml .= '<lastmod>'.h(date('Y-m-d', strtotime($updated_at))).'</lastmod>';
	}
	return $xml."</url>\n";
};
echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
echo $url('/');
echo $url('/products');
foreach($view_data['categories'] as $category){ echo $url('/category/'.$category['slug'], $category['updated_at']); }
foreach($view_data['products'] as $product){ echo $url('/products/'.$product['slug'], $product['updated_at']); }
echo "</urlset>\n";
