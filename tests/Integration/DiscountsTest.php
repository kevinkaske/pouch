<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class DiscountsTest extends DatabaseTestCase{
	private function discount(array $overrides = array()): array{
		$row = array_merge(array('code' => 'SAVE10', 'kind' => 'percent', 'value' => 1000, 'active' => 1, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')), $overrides);
		$row['id'] = $this->db->insert('discounts', $row);
		return $row;
	}

	private function place(array $cart, ?string $code, string $email = 'shopper@example.com'): array{
		$customer = array_merge($this->customer(), array('email' => $email));
		return PouchOrders::place($this->db, new PouchCart($cart), $customer, PouchSettings::DEFAULTS, 'manual', $code);
	}

	private function used(string $code): int{
		$this->db->where('code', $code);
		return (int)$this->db->getValue('discounts', 'used_count');
	}

	public function testTotalsApplyEachKind(): void{
		$settings = PouchSettings::DEFAULTS;
		$rate = array('name' => 'Standard', 'price_cents' => 500, 'free_over_cents' => null);
		$tax = array('name' => 'Tax', 'rate_bps' => 1000);
		$t = PouchTotals::calculate(3333, $settings, array('kind' => 'percent', 'value' => 1500), $rate, $tax);
		$this->assertSame(500, $t['discount_cents'], '15% of 33.33, rounded');
		$this->assertSame(283, $t['tax_cents'], 'tax on the discounted subtotal');
		$this->assertSame(3333 - 500 + 500 + 283, $t['total_cents']);

		$t = PouchTotals::calculate(1000, $settings, array('kind' => 'fixed', 'value' => 2500), $rate, $tax);
		$this->assertSame(1000, $t['discount_cents'], 'never more than the subtotal');
		$this->assertSame(500, $t['total_cents']);

		$t = PouchTotals::calculate(1000, $settings, array('kind' => 'free_shipping', 'value' => 0), $rate, $tax);
		$this->assertSame(0, $t['shipping_cents']);
		$this->assertSame(0, $t['discount_cents']);
	}

	public function testCheckExplainsWhyACodeDoesNotApply(): void{
		$this->discount(array('code' => 'OFF', 'active' => 0));
		$this->discount(array('code' => 'LATER', 'starts_at' => '2099-01-01 00:00:00'));
		$this->discount(array('code' => 'OLD', 'ends_at' => '2000-01-01 23:59:59'));
		$this->discount(array('code' => 'GONE', 'usage_limit' => 2, 'used_count' => 2));
		$this->discount(array('code' => 'BIG', 'min_subtotal_cents' => 5000));
		$cases = array('NOPE' => 'isn\'t valid', 'OFF' => 'isn\'t valid', 'LATER' => 'isn\'t active yet', 'OLD' => 'has expired', 'GONE' => 'used up', 'BIG' => 'Spend $50.00 or more');
		foreach($cases as $code => $reason){
			list($discount, $why) = PouchDiscounts::check($this->db, $code, 1000, 'USD');
			$this->assertNull($discount, $code);
			$this->assertStringContainsString($reason, $why, $code);
		}
		list($discount) = PouchDiscounts::check($this->db, ' big ', 5000, 'USD');
		$this->assertSame('BIG', $discount['code'], 'codes ignore case and spaces');
	}

	public function testPlacingAnOrderRedeemsTheCodeAndCancellingGivesItBack(): void{
		$this->discount(array('usage_limit' => 1));
		$product = $this->product(array('price_cents' => 2000));
		$placed = $this->place(array($product => 2), 'save10');
		$this->db->where('id', $placed['id']);
		$order = $this->db->getOne('orders');
		$this->assertSame('SAVE10', $order['discount_code']);
		$this->assertSame(400, (int)$order['discount_cents']);
		$this->assertSame(4000 - 400 + 500, (int)$order['total_cents']);
		$this->assertSame(1, $this->used('SAVE10'));

		try{
			$this->place(array($product => 1), 'SAVE10', 'other@example.com');
			$this->fail('The code is used up.');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('used up', $e->getMessage());
		}

		PouchOrders::changeStatus($this->db, $order, 'cancelled');
		$this->assertSame(0, $this->used('SAVE10'));
		$this->place(array($product => 1), 'SAVE10', 'other@example.com');
		$this->assertSame(1, $this->used('SAVE10'));
	}

	public function testOncePerCustomerIsCheckedByEmail(): void{
		$this->discount(array('code' => 'WELCOME', 'once_per_customer' => 1));
		$product = $this->product();
		$this->place(array($product => 1), 'WELCOME', 'pat@example.com');
		try{
			$this->place(array($product => 1), 'WELCOME', 'PAT@example.com');
			$this->fail('Pat already used it.');
		}catch(PouchCheckoutException $e){
			$this->assertStringContainsString('already used WELCOME', $e->getMessage());
		}
		$this->place(array($product => 1), 'WELCOME', 'sam@example.com');
		$this->assertSame(2, $this->used('WELCOME'));
	}

	public function testAdminFormIsValidated(): void{
		$this->discount(array('code' => 'TAKEN'));
		list($clean, $errors) = PouchDiscounts::validate($this->db, array('code' => ' spring-15 ', 'kind' => 'percent', 'percent' => '12.5', 'min_subtotal' => '40', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31', 'usage_limit' => '100', 'active' => '1'));
		$this->assertSame(array(), $errors);
		$this->assertSame('SPRING-15', $clean['code']);
		$this->assertSame(1250, $clean['value']);
		$this->assertSame(4000, $clean['min_subtotal_cents']);
		$this->assertSame('2026-03-31 23:59:59', $clean['ends_at']);

		list(, $errors) = PouchDiscounts::validate($this->db, array('code' => 'taken', 'kind' => 'percent', 'percent' => '150', 'starts_on' => '2026-03-10', 'ends_on' => '2026-03-01', 'usage_limit' => '0'));
		$this->assertSame(array('code', 'percent', 'ends_on', 'usage_limit'), array_keys($errors));
		list(, $errors) = PouchDiscounts::validate($this->db, array('code' => 'FIVE', 'kind' => 'fixed', 'amount' => '0'));
		$this->assertSame(array('amount'), array_keys($errors));
		list($clean, $errors) = PouchDiscounts::validate($this->db, array('code' => 'SHIP', 'kind' => 'free_shipping'));
		$this->assertSame(array(), $errors);
		$this->assertSame(0, $clean['active'], 'unchecked means off');
	}

	public function testStatusAndDescription(): void{
		$this->assertSame('15% off', PouchDiscounts::describe(array('kind' => 'percent', 'value' => 1500), 'USD'));
		$this->assertSame('12.5% off', PouchDiscounts::describe(array('kind' => 'percent', 'value' => 1250), 'USD'));
		$this->assertSame('$5.00 off', PouchDiscounts::describe(array('kind' => 'fixed', 'value' => 500), 'USD'));
		$base = array('active' => 1, 'starts_at' => null, 'ends_at' => null, 'usage_limit' => null, 'used_count' => 0);
		$this->assertSame('Active', PouchDiscounts::status($base));
		$this->assertSame('Scheduled', PouchDiscounts::status(array('starts_at' => '2099-01-01 00:00:00') + $base));
		$this->assertSame('Expired', PouchDiscounts::status(array('ends_at' => '2000-01-01 00:00:00') + $base));
		$this->assertSame('Used up', PouchDiscounts::status(array('usage_limit' => 1, 'used_count' => 1) + $base));
		$this->assertSame('Off', PouchDiscounts::status(array('active' => 0) + $base));
	}
}
