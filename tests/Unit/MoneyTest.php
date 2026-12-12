<?php
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase{
	public function testFormatsCentsWithCurrencySymbol(): void{
		$this->assertSame('$19.99', PouchMoney::format(1999, 'USD'));
		$this->assertSame('€0.05', PouchMoney::format(5, 'EUR'));
		$this->assertSame('£1,234,567.00', PouchMoney::format(123456700, 'GBP'));
		$this->assertSame('-$3.50', PouchMoney::format(-350, 'USD'));
	}

	public function testParsesDecimalInputToCents(): void{
		$this->assertSame(1999, PouchMoney::parse('19.99'));
		$this->assertSame(1990, PouchMoney::parse('19.9'));
		$this->assertSame(1900, PouchMoney::parse('19'));
		$this->assertSame(129900, PouchMoney::parse('1,299.00'));
		$this->assertSame(500, PouchMoney::parse(' $5 '));
		$this->assertSame(0, PouchMoney::parse('0'));
	}

	public function testRejectsInvalidAmounts(): void{
		foreach(array('', 'abc', '-5', '1.999', '1e3', '.5', '19.', null) as $bad){
			$this->assertNull(PouchMoney::parse($bad), var_export($bad, true));
		}
	}

	public function testDecimalStringRoundTrips(): void{
		foreach(array(0, 5, 99, 100, 1999, 123456) as $cents){
			$this->assertSame($cents, PouchMoney::parse(PouchMoney::toDecimalString($cents)));
		}
		$this->assertSame('', PouchMoney::toDecimalString(null));
	}
}
