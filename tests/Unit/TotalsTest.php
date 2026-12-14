<?php
use PHPUnit\Framework\TestCase;

final class TotalsTest extends TestCase{
	private function settings(array $overrides = array()): array{
		return array_merge(PouchSettings::DEFAULTS, $overrides);
	}

	private function rate(int $price, ?int $free_over = null): array{
		return array('id' => 1, 'name' => 'Standard', 'price_cents' => $price, 'free_over_cents' => $free_over);
	}

	private function tax(int $bps): array{
		return array('name' => 'Sales tax', 'rate_bps' => $bps);
	}

	public function testAddsShippingAndTax(): void{
		$t = PouchTotals::calculate(10000, $this->settings(), null, $this->rate(500), $this->tax(825));
		$this->assertSame(array(
			'subtotal_cents' => 10000, 'discount_cents' => 0, 'shipping_cents' => 500, 'shipping_rate_name' => 'Standard',
			'tax_cents' => 825, 'tax_name' => 'Sales tax', 'tax_rate_bps' => 825, 'tax_included' => 0, 'total_cents' => 11325,
			'lines' => array(array('discount_cents' => 0, 'tax_cents' => 825, 'tax_rate_bps' => 825)),
		), $t);
	}

	public function testTaxClassesTaxEachLineAtItsRate(): void{
		$vat = array('name' => 'VAT', 'rate_bps' => 2000);
		$reduced = array('name' => 'VAT', 'rate_bps' => 500);
		$lines = array(array('cents' => 3000, 'tax_class_id' => null), array('cents' => 2000, 'tax_class_id' => 7), array('cents' => 1000, 'tax_class_id' => 9));
		//Class 9 has no rate here, so it pays the standard rate
		$t = PouchTotals::calculate(6000, $this->settings(), array('kind' => 'fixed', 'value' => 600), null, array(0 => $vat, 7 => $reduced), $lines);
		$this->assertSame(array(300, 200, 100), array_column($t['lines'], 'discount_cents'), 'the discount is shared by value');
		//(2700 + 900) × 20% + 1800 × 5%
		$this->assertSame(array(540, 90, 180), array_column($t['lines'], 'tax_cents'));
		$this->assertSame(810, $t['tax_cents']);
		$this->assertSame(array(2000, 500, 2000), array_column($t['lines'], 'tax_rate_bps'));
		$this->assertSame('VAT', $t['tax_name'], 'same name, so it stays');
		$this->assertSame(0, $t['tax_rate_bps'], 'several rates: no single percentage');
		$this->assertSame(5400 + 810, $t['total_cents']);

		//An exempt class: 0% everywhere
		$t = PouchTotals::calculate(5000, $this->settings(), null, null, array(0 => array('name' => 'Sales tax', 'rate_bps' => 1000), 3 => array('name' => 'Exempt', 'rate_bps' => 0)),
			array(array('cents' => 1000, 'tax_class_id' => null), array('cents' => 4000, 'tax_class_id' => 3)));
		$this->assertSame(100, $t['tax_cents']);
		$this->assertSame(array(100, 0), array_column($t['lines'], 'tax_cents'));
		$this->assertSame('Sales tax', $t['tax_name']);
		$this->assertSame(1000, $t['tax_rate_bps'], 'only one rate charged anything');
	}

	public function testShippingTaxStaysOffTheLinesAndPricesCanIncludeTax(): void{
		$settings = $this->settings(array('tax_shipping' => '1', 'prices_include_tax' => '1'));
		$vat = array('name' => 'VAT', 'rate_bps' => 2000);
		$t = PouchTotals::calculate(1200, $settings, null, array('name' => 'Post', 'price_cents' => 600, 'free_over_cents' => null), array(0 => $vat),
			array(array('cents' => 600, 'tax_class_id' => null), array('cents' => 600, 'tax_class_id' => null)));
		//1800 including 20% is 300 of tax: 100 on each line and 100 on shipping
		$this->assertSame(300, $t['tax_cents']);
		$this->assertSame(array(100, 100), array_column($t['lines'], 'tax_cents'));
		$this->assertSame(1800, $t['total_cents']);
	}

	public function testAllocateIsExact(): void{
		$this->assertSame(array(34, 33, 33), PouchTotals::allocate(100, array(1, 1, 1)));
		$this->assertSame(array(0, 1, 2), PouchTotals::allocate(3, array(0, 1, 2)));
		$this->assertSame(array(0, 0), PouchTotals::allocate(5, array(0, 0)));
		$this->assertSame(7, array_sum(PouchTotals::allocate(7, array(333, 333, 334))));
	}

	public function testWithoutAnAddressThereIsNoShippingOrTax(): void{
		$t = PouchTotals::calculate(10000, $this->settings());
		$this->assertSame(0, $t['shipping_cents']);
		$this->assertNull($t['shipping_rate_name']);
		$this->assertSame(0, $t['tax_cents']);
		$this->assertNull($t['tax_name']);
		$this->assertSame(10000, $t['total_cents']);
	}

	public function testRoundsTaxHalfUp(): void{
		//8.25% of 1.10 = 0.09075 -> 9 cents; 5% of 0.10 = 0.005 -> 1 cent
		$this->assertSame(9, PouchTotals::calculate(110, $this->settings(), null, null, $this->tax(825))['tax_cents']);
		$this->assertSame(1, PouchTotals::calculate(10, $this->settings(), null, null, $this->tax(500))['tax_cents']);
	}

	public function testShippingCanBeTaxed(): void{
		$t = PouchTotals::calculate(10000, $this->settings(array('tax_shipping' => '1')), null, $this->rate(1000), $this->tax(1000));
		$this->assertSame(1100, $t['tax_cents']);
		$this->assertSame(12100, $t['total_cents']);
	}

	public function testPricesThatIncludeTax(): void{
		//20% VAT inside 120.00 is 20.00, and the total stays 120.00 + shipping
		$t = PouchTotals::calculate(12000, $this->settings(array('prices_include_tax' => '1')), null, $this->rate(500), $this->tax(2000));
		$this->assertSame(2000, $t['tax_cents']);
		$this->assertSame(1, $t['tax_included']);
		$this->assertSame(12500, $t['total_cents']);
		//With shipping taxed too: 20% inside 125.00 = 20.83
		$t = PouchTotals::calculate(12000, $this->settings(array('prices_include_tax' => '1', 'tax_shipping' => '1')), null, $this->rate(500), $this->tax(2000));
		$this->assertSame(2083, $t['tax_cents']);
		$this->assertSame(12500, $t['total_cents']);
		//No rate: nothing is included
		$this->assertSame(0, PouchTotals::calculate(12000, $this->settings(array('prices_include_tax' => '1')))['tax_included']);
	}

	public function testFreeShippingThresholdCountsTheDiscountedSubtotal(): void{
		$rate = $this->rate(500, 5000);
		$this->assertSame(500, PouchTotals::calculate(4999, $this->settings(), null, $rate)['shipping_cents']);
		$this->assertSame(0, PouchTotals::calculate(5000, $this->settings(), null, $rate)['shipping_cents']);
		$this->assertSame(500, PouchTotals::calculate(5000, $this->settings(), array('kind' => 'fixed', 'value' => 100), $rate)['shipping_cents']);
	}

	public function testEmptyCartHasNoShipping(): void{
		$this->assertSame(0, PouchTotals::calculate(0, $this->settings(), null, $this->rate(500))['total_cents']);
		$this->assertSame(0, PouchTotals::calculate(0, $this->settings(), null, $this->rate(500), null, array())['total_cents']);
	}

	public function testAFreeItemStillPaysForShipping(): void{
		$totals = PouchTotals::calculate(0, $this->settings(), null, $this->rate(500), null, array(array('cents' => 0, 'tax_class_id' => null)));
		$this->assertSame(500, $totals['shipping_cents']);
		$this->assertSame(500, $totals['total_cents']);
	}
}
