<?php
use PHPUnit\Framework\TestCase;

final class TotalsTest extends TestCase{
	private function settings(array $overrides = array()): array{
		return array_merge(PouchSettings::DEFAULTS, $overrides);
	}

	public function testAddsFlatShippingAndTax(): void{
		$t = PouchTotals::calculate(10000, $this->settings(array('shipping_flat_cents' => '500', 'tax_rate_bps' => '825')));
		$this->assertSame(array('subtotal_cents' => 10000, 'discount_cents' => 0, 'shipping_cents' => 500, 'tax_cents' => 825, 'total_cents' => 11325), $t);
	}

	public function testRoundsTaxHalfUp(): void{
		//8.25% of 1.10 = 0.09075 -> 9 cents; 5% of 0.10 = 0.005 -> 1 cent
		$this->assertSame(9, PouchTotals::calculate(110, $this->settings(array('tax_rate_bps' => '825')))['tax_cents']);
		$this->assertSame(1, PouchTotals::calculate(10, $this->settings(array('tax_rate_bps' => '500')))['tax_cents']);
	}

	public function testFreeShippingThreshold(): void{
		$s = $this->settings(array('shipping_flat_cents' => '500', 'free_shipping_over_cents' => '5000'));
		$this->assertSame(500, PouchTotals::calculate(4999, $s)['shipping_cents']);
		$this->assertSame(0, PouchTotals::calculate(5000, $s)['shipping_cents']);
	}

	public function testEmptyCartHasNoShipping(): void{
		$this->assertSame(0, PouchTotals::calculate(0, $this->settings())['total_cents']);
	}
}
