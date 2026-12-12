<?php
//Stock history: every change to a product's or variant's stock, with why it
//happened, and the low-stock check used for alerts.
final class PouchInventory{
	const REASONS = array(
		'order' => 'Ordered',
		'cancelled' => 'Order cancelled',
		'adjusted' => 'Adjusted',
		'created' => 'Product added',
		'imported' => 'Imported',
	);

	//Records a change. $after is the stock level afterwards; when null it's read
	//from the database. $variant is the variant row, or null.
	public static function record($db, $product_id, ?array $variant, $change, $reason, $order_id = null, ?array $admin = null, $after = null){
		if((int)$change === 0){
			return;
		}
		if($after === null){
			$db->where('id', $variant ? (int)$variant['id'] : (int)$product_id);
			$after = (int)$db->getValue($variant ? 'product_variants' : 'products', 'inventory');
		}
		$db->insert('inventory_movements', array(
			'product_id' => (int)$product_id,
			'variant_id' => $variant ? (int)$variant['id'] : null,
			'variant_name' => $variant ? PouchVariants::label($variant) : null,
			'change' => (int)$change,
			'quantity_after' => (int)$after,
			'reason' => $reason,
			'order_id' => $order_id,
			'admin_user_id' => $admin ? (int)$admin['id'] : null,
			'created_at' => date('Y-m-d H:i:s'),
		));
	}

	//Newest first, with the order number and admin name when there is one
	public static function history($db, $product_id, $limit = 50){
		$db->join('orders o', 'o.id = m.order_id', 'LEFT');
		$db->join('admin_users a', 'a.id = m.admin_user_id', 'LEFT');
		$db->where('m.product_id', (int)$product_id);
		$db->orderBy('m.id', 'desc');
		return $db->get('inventory_movements m', $limit, array('m.*', 'o.number AS order_number', 'a.name AS admin_name'));
	}

	//True when stock just fell to the low-stock level or below
	public static function crossedThreshold($before, $after, $threshold){
		return (int)$before > (int)$threshold && (int)$after <= (int)$threshold;
	}
}
?>
