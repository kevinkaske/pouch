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
		'api' => 'Changed through the API',
		'returned' => 'Returned',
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
		PouchWebhooks::stockEvent($db, $product_id, $variant, $change, $after, $reason, $order_id);
	}

	//Newest first, with the order number and admin name when there is one
	public static function history($db, $product_id, $limit = 50){
		$db->join('orders o', 'o.id = m.order_id', 'LEFT');
		$db->join('admin_users a', 'a.id = m.admin_user_id', 'LEFT');
		$db->where('m.product_id', (int)$product_id);
		$db->orderBy('m.id', 'desc');
		return $db->get('inventory_movements m', $limit, array('m.*', 'o.number AS order_number', 'a.name AS admin_name'));
	}

	//Sets ($set) or changes ($adjust) the stock of a product without variants, or
	//of one variant, and records why. Locks the row so concurrent orders can't be
	//lost. Returns array($after, $error): $error says why nothing changed.
	public static function change($db, array $product, ?array $variant, $set, $adjust, $reason, ?array $admin = null){
		if(!$product['track_inventory']){
			return array(null, 'This product doesn\'t track stock. Turn on stock tracking for it first.');
		}
		$table = $variant ? 'product_variants' : 'products';
		$row_id = (int)($variant ? $variant['id'] : $product['id']);
		$db->startTransaction();
		try{
			$rows = $db->rawQuery('SELECT inventory FROM '.$table.' WHERE id = ? FOR UPDATE', array($row_id));
			if(count($rows) !== 1){
				$db->rollback();
				return array(null, 'This product or variant no longer exists.');
			}
			$before = (int)$rows[0]['inventory'];
			$after = $set !== null ? (int)$set : $before + (int)$adjust;
			if($after < 0 || $after > 9999999){
				$db->rollback();
				return array(null, 'Stock would be '.$after.'. It must stay between 0 and 9,999,999.');
			}
			$db->where('id', $row_id);
			$db->update($table, array('inventory' => $after, 'updated_at' => date('Y-m-d H:i:s')));
			if($variant){
				PouchVariants::syncProduct($db, $product['id']);
			}
			self::record($db, $product['id'], $variant, $after - $before, $reason, null, $admin, $after);
			$db->commit();
		}catch(Throwable $e){
			$db->rollback();
			throw $e;
		}
		return array($after, null);
	}

	//True when stock just fell to the low-stock level or below
	public static function crossedThreshold($before, $after, $threshold){
		return (int)$before > (int)$threshold && (int)$after <= (int)$threshold;
	}
}
?>
