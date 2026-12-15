<?php
require_once __DIR__.'/DatabaseTestCase.php';
require_once __DIR__.'/MemoryTransport.php';

final class ReviewsTest extends DatabaseTestCase{
	private MemoryTransport $transport;
	private array $settings;
	private array $config = array('mail' => array('from' => 'shop@example.com', 'dsn' => ''), 'env' => 'test');
	private int $mug;
	private int $cup;

	protected function setUp(): void{
		parent::setUp();
		$this->settings = PouchSettings::DEFAULTS;
		$this->transport = new MemoryTransport();
		PouchMail::$transport = $this->transport;
		$this->mug = $this->product(array('name' => 'Mug'));
		$this->cup = $this->product(array('name' => 'Cup'));
	}

	protected function tearDown(): void{
		PouchMail::$transport = null;
	}

	private function order(string $status = 'fulfilled', ?string $fulfilled = null): array{
		$items = array((string)$this->mug => 2, (string)$this->cup => 1);
		$placed = PouchOrders::place($this->db, new PouchCart($items), $this->customer(), $this->settings);
		if($status !== 'pending'){
			PouchOrders::changeStatus($this->db, $this->reload($placed['id']), 'paid');
		}
		if($status === 'fulfilled'){
			PouchOrders::changeStatus($this->db, $this->reload($placed['id']), 'fulfilled');
		}
		if($fulfilled !== null){
			$this->db->where('id', $placed['id']);
			$this->db->update('orders', array('fulfilled_at' => $fulfilled));
		}
		return $this->reload($placed['id']);
	}

	private function reload(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('orders');
	}

	private function review(array $order, int $product, int $rating = 5): int{
		list($clean, $errors) = PouchReviews::validate(array('rating' => (string)$rating, 'title' => 'Lovely', 'body' => 'Holds a lot of tea.', 'name' => 'Pat D.'));
		$this->assertSame(array(), $errors);
		$id = PouchReviews::create($this->db, $order, $product, $clean);
		$this->assertNotNull($id);
		return $id;
	}

	private function product_row(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('products');
	}

	public function testValidation(): void{
		list($clean, $errors) = PouchReviews::validate(array('rating' => '6', 'title' => str_repeat('a', 121), 'body' => '', 'name' => ''));
		$this->assertSame(array('rating', 'title', 'body', 'name'), array_keys($errors));
		list($clean, $errors) = PouchReviews::validate(array('rating' => '4', 'title' => ' ', 'body' => 'Good', 'name' => 'Pat'));
		$this->assertSame(array(), $errors);
		$this->assertSame(4, $clean['rating']);
		$this->assertNull($clean['title']);
		$this->assertSame('Pat D.', PouchReviews::displayName('Pat  van doe'));
		$this->assertSame('Pat D.', PouchReviews::displayName('Pat Doe'));
		$this->assertSame('Cher', PouchReviews::displayName('Cher'));
	}

	public function testOnlyFulfilledOrdersCanBeReviewedOncePerProduct(): void{
		$this->assertSame(array(), PouchReviews::reviewable($this->db, $this->order('paid')));
		$gift = $this->product(array('name' => 'Gift card', 'is_gift_card' => 1, 'track_inventory' => 0));
		$order = $this->order();
		$this->db->insert('order_items', array('order_id' => $order['id'], 'product_id' => $gift, 'name' => 'Gift card', 'is_gift_card' => 1, 'unit_price_cents' => 1000, 'quantity' => 1, 'line_total_cents' => 1000));
		$this->assertSame(array($this->mug, $this->cup), array_keys(PouchReviews::reviewable($this->db, $order)), 'each product once, no gift cards');

		$this->review($order, $this->mug);
		list($clean) = PouchReviews::validate(array('rating' => '1', 'body' => 'Again', 'name' => 'Pat'));
		$this->assertNull(PouchReviews::create($this->db, $order, $this->mug, $clean), 'once per product');
		$this->assertNull(PouchReviews::create($this->db, $order, $gift, $clean));
		$this->assertSame(array($this->cup), array_keys(PouchReviews::unreviewed($this->db, $order)));
	}

	public function testApprovedReviewsCountTowardTheRating(): void{
		$first = $this->review($this->order(), $this->mug, 5);
		$second = $this->review($this->order(), $this->mug, 4);
		$third = $this->review($this->order(), $this->mug, 1);
		$this->assertSame(0, (int)$this->product_row($this->mug)['review_count'], 'waiting reviews don\'t count');
		$this->assertSame(array(), PouchReviews::forProduct($this->db, $this->mug));

		foreach(array($first, $second, $third) as $id){
			PouchReviews::moderate($this->db, PouchReviews::find($this->db, $id), 'approved');
		}
		PouchReviews::moderate($this->db, PouchReviews::find($this->db, $third), 'rejected');
		$mug = $this->product_row($this->mug);
		$this->assertSame(2, (int)$mug['review_count']);
		$this->assertSame(4.5, PouchReviews::average($mug));
		$this->assertSame(array(5 => 1, 4 => 1, 3 => 0, 2 => 0, 1 => 0), PouchReviews::breakdown($this->db, $this->mug));
		$this->assertCount(2, PouchReviews::forProduct($this->db, $this->mug));

		$this->assertNull(PouchReviews::reply($this->db, PouchReviews::find($this->db, $first), 'Thank you!'));
		$this->assertSame('Thank you!', PouchReviews::find($this->db, $first)['reply']);
		PouchReviews::delete($this->db, PouchReviews::find($this->db, $first));
		$this->assertSame(1, (int)$this->product_row($this->mug)['review_count']);
		$this->assertNull(PouchReviews::average($this->product_row($this->cup)));
	}

	public function testRatingStars(): void{
		$this->assertStringContainsString('aria-label="4.5 out of 5 stars"', ratingStars(4.5));
		$this->assertStringContainsString('<span class="rating-on">★★★★★</span>', ratingStars(4.8));
		$this->assertStringContainsString('<span class="rating-on">★★★★</span>', ratingStars(4.2));
		$this->assertStringContainsString('aria-label="3 out of 5 stars"', ratingStars(3));
	}

	public function testRequestEmails(): void{
		$now = '2026-12-20 12:00:00';
		$due = $this->order('fulfilled', '2026-12-12 09:00:00');
		$this->order('fulfilled', '2026-12-18 09:00:00');
		$this->order('fulfilled', '2026-11-01 09:00:00');
		$this->assertSame(array(), PouchReviews::due($this->db, $this->settings, $now), 'off by default');

		$settings = array('review_requests' => '1') + $this->settings;
		$this->assertSame(array($due['id']), array_map('intval', array_column(PouchReviews::due($this->db, $settings, $now), 'id')), 'only one fulfilled 7 to 21 days ago');
		$this->assertSame(1, PouchReviews::sendRequests($this->db, $settings, $this->config, $now));
		$this->assertSame(0, PouchReviews::sendRequests($this->db, $settings, $this->config, $now), 'once per order');
		$email = end($this->transport->sent);
		$this->assertSame('How was your My Pouch Store order?', $email->getSubject());
		$this->assertStringContainsString('/orders/reviews/'.$due['access_token'], $email->getTextBody());
		$this->assertSame(array(), PouchReviews::due($this->db, array('reviews_enabled' => '0') + $settings, $now), 'not with reviews off');
	}

	public function testStoreIsToldAndWebhookQueued(): void{
		PouchWebhooks::create($this->db, array('url' => 'https://hooks.example.com/pouch', 'events' => array('review.created')), null);
		$id = $this->review($this->order(), $this->cup, 3);
		$delivery = $this->db->getOne('webhook_deliveries');
		$this->assertSame('review.created', $delivery['event']);
		$data = json_decode($delivery['payload'], true)['data'];
		$this->assertSame(array('Cup', 3, 'pending'), array($data['product_name'], $data['rating'], $data['status']));

		PouchNotifications::reviewSubmitted($this->db, $id, array('contact_email' => 'owner@example.com') + $this->settings, $this->config);
		$this->db->orderBy('id', 'desc');
		$this->assertSame('New 3-star review of Cup', $this->db->getOne('email_messages')['subject']);
	}

	public function testSettings(): void{
		$input = array('store_name' => 'Shop', 'currency' => 'USD', 'reviews_enabled' => '1', 'review_requests' => '1', 'review_request_days' => '61');
		list(, $errors) = PouchSettings::validate($input + PouchSettings::DEFAULTS);
		$this->assertArrayHasKey('review_request_days', $errors);
		list($clean, $errors) = PouchSettings::validate(array('review_request_days' => '10') + $input + PouchSettings::DEFAULTS);
		$this->assertArrayNotHasKey('review_request_days', $errors);
		$this->assertSame(array('1', '1', '10'), array($clean['reviews_enabled'], $clean['review_requests'], $clean['review_request_days']));
	}
}
