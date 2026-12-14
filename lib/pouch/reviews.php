<?php
//Product reviews. Customers review what they bought from their order's review
//page (linked from the order page, and from an optional follow-up email). Each
//waits for the store to approve it; approved reviews show on the product page,
//with the average rating kept on the product (review_count, rating_total).
final class PouchReviews{
	const STATUSES = array(
		'pending' => 'Waiting',
		'approved' => 'Approved',
		'rejected' => 'Rejected',
	);
	const MAX_NAME = 60;
	const MAX_TITLE = 120;
	const MAX_BODY = 2000;
	const MAX_REPLY = 2000;
	//Shown on a product page; the rest are counted
	const SHOWN = 20;
	//Follow-up emails go only to orders fulfilled this many days before they're due,
	//so turning them on doesn't email every old order
	const REQUEST_WINDOW_DAYS = 14;

	public static function enabled(array $settings){
		return ($settings['reviews_enabled'] ?? '1') === '1';
	}

	//The average rating, such as 4.5, or null with no reviews
	public static function average(array $product){
		$count = (int)($product['review_count'] ?? 0);
		return $count > 0 ? round((int)$product['rating_total'] / $count, 1) : null;
	}

	//"Pat D." from "Pat Doe": what a review is shown under until the customer changes it
	public static function displayName($name){
		$words = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
		if(count($words) === 0){
			return '';
		}
		$shown = $words[0];
		if(count($words) > 1){
			$shown .= ' '.mb_strtoupper(mb_substr($words[count($words) - 1], 0, 1)).'.';
		}
		return mb_substr($shown, 0, self::MAX_NAME);
	}

	//What a customer can review on an order: each product on it (once), with
	//their review if they wrote one. Only fulfilled orders, and not gift cards.
	//Returns product_id => array('product' => row, 'review' => row or null).
	public static function reviewable($db, array $order){
		if($order['status'] !== 'fulfilled'){
			return array();
		}
		$rows = $db->rawQuery('SELECT p.id, p.name, p.slug, MIN(i.variant_name) AS variant_name, MIN(i.id) AS first_item FROM order_items i
			JOIN products p ON p.id = i.product_id
			WHERE i.order_id = ? AND i.is_gift_card = 0 AND p.is_gift_card = 0
			GROUP BY p.id, p.name, p.slug ORDER BY first_item', array((int)$order['id']));
		$reviewable = array();
		foreach($rows as $row){
			$reviewable[(int)$row['id']] = array('product' => $row, 'review' => null);
		}
		if(count($reviewable) > 0){
			$db->where('order_id', (int)$order['id']);
			foreach($db->get('reviews') as $review){
				if(isset($reviewable[(int)$review['product_id']])){
					$reviewable[(int)$review['product_id']]['review'] = $review;
				}
			}
		}
		return $reviewable;
	}

	//Products on the order still waiting for a review
	public static function unreviewed($db, array $order){
		return array_filter(self::reviewable($db, $order), function($entry){ return $entry['review'] === null; });
	}

	//Checks a review form: rating (1–5), title (optional), body and name.
	//Returns array($clean, $errors).
	public static function validate(array $input){
		$errors = array();
		$rating = PouchText::input((string)($input['rating'] ?? ''));
		$clean = array(
			'rating' => preg_match('/^[1-5]$/', $rating) === 1 ? (int)$rating : 0,
			'title' => PouchText::input($input['title'] ?? ''),
			'body' => PouchText::input($input['body'] ?? ''),
			'name' => PouchText::input($input['name'] ?? ''),
		);
		if($clean['rating'] === 0){
			$errors['rating'] = 'Choose a rating from 1 to 5 stars.';
		}
		if(PouchText::length($clean['title']) > self::MAX_TITLE){
			$errors['title'] = 'Keep the title to '.self::MAX_TITLE.' characters or fewer.';
		}
		if($clean['body'] === ''){
			$errors['body'] = 'Tell other shoppers what you thought.';
		}elseif(PouchText::length($clean['body']) > self::MAX_BODY){
			$errors['body'] = 'Keep your review to '.number_format(self::MAX_BODY).' characters or fewer.';
		}
		if($clean['name'] === ''){
			$errors['name'] = 'Enter a name to show with your review, such as your first name.';
		}elseif(PouchText::length($clean['name']) > self::MAX_NAME){
			$errors['name'] = 'Keep the name to '.self::MAX_NAME.' characters or fewer.';
		}
		if($clean['title'] === ''){
			$clean['title'] = null;
		}
		return array($clean, $errors);
	}

	//Saves a review for a product on the order, waiting for approval. Returns
	//its id, or null when the product can't be reviewed (or already was).
	public static function create($db, array $order, $product_id, array $clean){
		$reviewable = self::reviewable($db, $order);
		if(!isset($reviewable[(int)$product_id]) || $reviewable[(int)$product_id]['review'] !== null){
			return null;
		}
		$now = date('Y-m-d H:i:s');
		try{
			$id = $db->insert('reviews', array(
			'product_id' => (int)$product_id,
			'order_id' => (int)$order['id'],
			'customer_id' => $order['customer_id'] !== null ? (int)$order['customer_id'] : null,
			'name' => $clean['name'],
			'email' => $order['email'],
			'rating' => $clean['rating'],
			'title' => $clean['title'],
			'body' => $clean['body'],
			'status' => 'pending',
			'created_at' => $now,
			'updated_at' => $now,
			));
		}catch(mysqli_sql_exception $e){
			//The unique key stops a second review from a double submit.
			//MysqliDb keeps the failed insert's parts; a raw query clears them.
			$db->rawQuery('SELECT 1');
			if($e->getCode() === 1062){
				return null;
			}
			throw $e;
		}
		if(!$id){
			return null;
		}
		PouchWebhooks::reviewEvent($db, $id, 'review.created');
		return (int)$id;
	}

	public static function find($db, $id){
		$db->join('products p', 'p.id = r.product_id');
		$db->join('orders o', 'o.id = r.order_id', 'LEFT');
		$db->where('r.id', (int)$id);
		return $db->getOne('reviews r', array('r.*', 'p.name AS product_name', 'p.slug AS product_slug', 'o.number AS order_number')) ?: null;
	}

	//Approves or rejects a review. False for an unknown status.
	public static function moderate($db, array $review, $status){
		if(!in_array($status, array('approved', 'rejected'), true)){
			return false;
		}
		$now = date('Y-m-d H:i:s');
		$db->where('id', (int)$review['id']);
		$db->update('reviews', array(
			'status' => $status,
			'approved_at' => $status === 'approved' ? ($review['approved_at'] ?? $now) : null,
			'updated_at' => $now,
		));
		self::syncProduct($db, $review['product_id']);
		return true;
	}

	//The store's public reply, shown under the review; empty removes it.
	//Returns an error, or null.
	public static function reply($db, array $review, $reply){
		$reply = PouchText::input((string)$reply);
		if(PouchText::length($reply) > self::MAX_REPLY){
			return 'Keep your reply to '.number_format(self::MAX_REPLY).' characters or fewer.';
		}
		$db->where('id', (int)$review['id']);
		$db->update('reviews', array(
			'reply' => $reply !== '' ? $reply : null,
			'replied_at' => $reply !== '' ? date('Y-m-d H:i:s') : null,
			'updated_at' => date('Y-m-d H:i:s'),
		));
		return null;
	}

	public static function delete($db, array $review){
		$db->where('id', (int)$review['id']);
		$db->delete('reviews');
		self::syncProduct($db, $review['product_id']);
	}

	//Keeps the product's count and total of approved ratings
	public static function syncProduct($db, $product_id){
		$db->rawQuery('UPDATE products SET
			review_count = (SELECT COUNT(*) FROM reviews WHERE product_id = ? AND status = \'approved\'),
			rating_total = (SELECT COALESCE(SUM(rating), 0) FROM reviews WHERE product_id = ? AND status = \'approved\')
			WHERE id = ?', array((int)$product_id, (int)$product_id, (int)$product_id));
	}

	//A product's approved reviews, newest first
	public static function forProduct($db, $product_id, $limit = self::SHOWN){
		$db->where('product_id', (int)$product_id);
		$db->where('status', 'approved');
		$db->orderBy('created_at', 'desc');
		$db->orderBy('id', 'desc');
		return $db->get('reviews', (int)$limit);
	}

	//How many approved reviews have each rating: array(5 => n, ..., 1 => n)
	public static function breakdown($db, $product_id){
		$counts = array(5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0);
		foreach($db->rawQuery('SELECT rating, COUNT(*) AS n FROM reviews WHERE product_id = ? AND status = \'approved\' GROUP BY rating', array((int)$product_id)) as $row){
			$counts[(int)$row['rating']] = (int)$row['n'];
		}
		return $counts;
	}

	public static function countPending($db){
		$db->where('status', 'pending');
		return (int)$db->getValue('reviews', 'COUNT(*)');
	}

	//A page of reviews, newest first. $status is a status or 'all'.
	//Returns array($rows, $total_pages).
	public static function forAdmin($db, $status, $page = 1){
		if(isset(self::STATUSES[$status])){
			$db->where('r.status', $status);
		}
		$db->join('products p', 'p.id = r.product_id');
		$db->join('orders o', 'o.id = r.order_id', 'LEFT');
		$db->orderBy('r.id', 'desc');
		$db->pageLimit = 25;
		$rows = $db->paginate('reviews r', max(1, (int)$page), array('r.*', 'p.name AS product_name', 'p.slug AS product_slug', 'o.number AS order_number'));
		return array($rows, (int)$db->totalPages);
	}

	//Orders due a follow-up email: fulfilled at least review_request_days ago
	//(but not more than REQUEST_WINDOW_DAYS before that), not yet emailed
	public static function due($db, array $settings, $now = null){
		if(!self::enabled($settings) || ($settings['review_requests'] ?? '0') !== '1'){
			return array();
		}
		$now = strtotime($now ?? date('Y-m-d H:i:s'));
		$days = (int)($settings['review_request_days'] ?? 7);
		return $db->rawQuery('SELECT * FROM orders WHERE status = \'fulfilled\' AND review_requested_at IS NULL AND exchange_return_id IS NULL
			AND fulfilled_at <= ? AND fulfilled_at >= ? ORDER BY id LIMIT 200',
			array(date('Y-m-d H:i:s', $now - $days * 86400), date('Y-m-d H:i:s', $now - ($days + self::REQUEST_WINDOW_DAYS) * 86400)));
	}

	//Sends the follow-up emails that are due. Each order is claimed first, so
	//it's emailed once even if two jobs run at the same time. Returns how many were sent.
	public static function sendRequests($db, array $settings, array $config, $now = null){
		$sent = 0;
		foreach(self::due($db, $settings, $now) as $order){
			//The claim and the saved email commit together, so a run that stops
			//partway can't mark an order asked without asking
			$db->startTransaction();
			try{
				$db->rawQuery('UPDATE orders SET review_requested_at = ? WHERE id = ? AND review_requested_at IS NULL', array(date('Y-m-d H:i:s'), (int)$order['id']));
				if($db->count !== 1){
					$db->rollback();
					continue;
				}
				$products = self::unreviewed($db, $order);
				$message = count($products) === 0 ? null : PouchMail::queue($db, $order['email'], 'How was your '.$settings['store_name'].' order?', 'review_request', array(
					'order' => $order,
					'products' => array_column($products, 'product'),
					'review_url' => appUrl('/orders/reviews/'.$order['access_token']),
				), $settings, $config);
				$db->commit();
			}catch(Throwable $e){
				$db->rollback();
				throw $e;
			}
			if($message !== null){
				PouchMail::deliver($db, array($message), $settings, $config);
				$sent++;
			}
		}
		return $sent;
	}
}
?>
