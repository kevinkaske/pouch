<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class ReportsTest extends DatabaseTestCase{
	//Places an order and moves it to $status, dated $date
	private function order(array $items, string $status, string $date, ?string $discount = null): int{
		$cart = $items;
		$placed = PouchOrders::place($this->db, new PouchCart($cart), $this->customer(), PouchSettings::DEFAULTS, 'manual', $discount);
		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		if($status !== 'pending'){
			PouchOrders::changeStatus($this->db, $order, $status === 'fulfilled' ? 'paid' : $status);
			if($status === 'fulfilled'){
				$this->db->where('id', $placed['id']);
				PouchOrders::changeStatus($this->db, $this->db->getOne('orders'), 'fulfilled');
			}
		}
		$this->db->where('id', $placed['id']);
		$this->db->update('orders', array('created_at' => $date.' 12:00:00'));
		return (int)$placed['id'];
	}

	public function testRanges(): void{
		$r = PouchReports::range('7d', '2026-12-12');
		$this->assertSame(array('2026-12-06', '2026-12-13', '2026-11-29', '2026-12-06'), array($r['from'], $r['to'], $r['previous_from'], $r['previous_to']));
		$r = PouchReports::range('12m', '2026-12-12');
		$this->assertSame(array('2026-01-01', '2026-12-13', 'month'), array($r['from'], $r['to'], $r['grain']));
		$this->assertSame('2025-01-01', $r['previous_from']);
		$this->assertSame('30d', PouchReports::range('nonsense', '2026-12-12')['period']);
	}

	public function testSummarySeriesAndBestSellers(): void{
		$mug = $this->product(array('name' => 'Mug', 'price_cents' => 1000, 'inventory' => 100));
		$tote = $this->product(array('name' => 'Tote', 'price_cents' => 3000, 'inventory' => 100));
		$now = date('Y-m-d H:i:s');
		$this->db->insert('discounts', array('code' => 'TEN', 'kind' => 'fixed', 'value' => 1000, 'active' => 1, 'used_count' => 0, 'once_per_customer' => 0, 'created_at' => $now, 'updated_at' => $now));

		$this->order(array($mug => 3), 'paid', '2026-12-10');
		$this->order(array($tote => 1, $mug => 1), 'fulfilled', '2026-12-10', 'TEN');
		$this->order(array($tote => 2), 'paid', '2026-12-12');
		$this->order(array($tote => 5), 'pending', '2026-12-11');
		$this->order(array($tote => 5), 'cancelled', '2026-12-11');
		$this->order(array($mug => 1), 'paid', '2026-12-01');
		$this->db->rawQuery("UPDATE orders SET currency = 'EUR' WHERE created_at = '2026-12-01 12:00:00'");

		$s = PouchReports::summary($this->db, '2026-12-06', '2026-12-13', 'USD');
		$this->assertSame(3, $s['orders'], 'pending, cancelled, other currencies and other dates are left out');
		$this->assertSame(3000 + 4000 + 6000, $s['gross_cents']);
		$this->assertSame(1000, $s['discount_cents']);
		$this->assertSame(12000, $s['sales_cents']);
		$this->assertSame(4000, $s['average_cents']);
		$this->assertSame(1500, $s['shipping_cents']);
		$this->assertSame(12000 + 1500, $s['total_cents']);
		$this->assertSame(7, $s['units']);

		$series = PouchReports::series($this->db, '2026-12-06', '2026-12-13', 'day', 'USD');
		$this->assertCount(7, $series, 'every day, zero-filled');
		$by_day = array_column($series, null, 'key');
		$this->assertSame(array('key' => '2026-12-10', 'sales_cents' => 6000, 'orders' => 2), $by_day['2026-12-10']);
		$this->assertSame(0, $by_day['2026-12-11']['sales_cents']);
		$this->assertSame(6000, $by_day['2026-12-12']['sales_cents']);
		$months = PouchReports::series($this->db, '2026-01-01', '2026-12-13', 'month', 'USD');
		$this->assertCount(12, $months);
		$this->assertSame(12000, end($months)['sales_cents']);

		$best = PouchReports::bestSellers($this->db, '2026-12-06', '2026-12-13', 'USD');
		$this->assertSame(array('Mug', 'Tote'), array_column($best, 'name'));
		$this->assertSame(array(4, 3), array_column($best, 'units'));
		$this->assertSame(array(4000, 9000), array_column($best, 'sales_cents'));
	}

	public function testTicksAndChange(): void{
		$this->assertSame(array(0, 2500, 5000, 7500, 10000), PouchReports::ticks(9100));
		$this->assertSame(array(0, 50000, 100000, 150000), PouchReports::ticks(123400));
		$this->assertSame(array(0, 1), PouchReports::ticks(0));
		$this->assertSame(25, PouchReports::change(125, 100));
		$this->assertSame(-50, PouchReports::change(50, 100));
		$this->assertNull(PouchReports::change(50, 0));
	}
}
