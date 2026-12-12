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
		), $t);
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
	}
}
