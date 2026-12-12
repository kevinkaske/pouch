<?php
use PHPUnit\Framework\TestCase;

final class ShippingTest extends TestCase{
	public function testPlacesAreReadFromWhatMerchantsType(): void{
		$this->assertSame('US', PouchPlaces::parse('united states'));
		$this->assertSame('CA', PouchPlaces::parse('ca'), 'two letters are a country');
		$this->assertSame('US-CA', PouchPlaces::parse('California'));
		$this->assertSame('US-CA', PouchPlaces::parse('California (US)'));
		$this->assertSame('US-HI', PouchPlaces::parse('us-hi'));
		$this->assertSame('CA-ON', PouchPlaces::parse('Ontario'));
		$this->assertSame('AU-NSW', PouchPlaces::parse('New South Wales'));
		$this->assertSame('*', PouchPlaces::parse('Everywhere else'));
		$this->assertNull(PouchPlaces::parse('Atlantis'));
		$this->assertNull(PouchPlaces::parse('US-ZZ'));

		list($codes, $unknown) = PouchPlaces::parseList("United States, Canada\nAlaska; Hawaii, Narnia, canada");
		$this->assertSame(array('US', 'CA', 'US-AK', 'US-HI'), $codes);
		$this->assertSame(array('Narnia'), $unknown);

		foreach(array('US', 'US-CA', 'CA-QC', '*') as $code){
			$this->assertSame($code, PouchPlaces::parse(PouchPlaces::name($code)), 'names read back as the same place');
		}
	}

	public function testAnAddressMatchesItsMostSpecificPlace(): void{
		$this->assertSame(array('US-CA', 'US', '*'), PouchPlaces::forAddress('US', 'CA'));
		$this->assertSame(array('GB', '*'), PouchPlaces::forAddress('GB', 'Kent'), 'free-text regions are not places');
	}

	public function testTaxRatesValidate(): void{
		list($rates, $errors) = PouchTaxes::validate(array(
			array('place' => 'United States', 'name' => 'Sales tax', 'rate' => '0'),
			array('place' => 'California', 'name' => 'Sales tax', 'rate' => '7.25%'),
			array('place' => '', 'name' => '', 'rate' => ''),
			array('place' => 'Everywhere else', 'name' => 'VAT', 'rate' => '8.125'),
		));
		$this->assertSame(array(), $errors);
		$this->assertSame(array('US', 'US', '*'), array_column($rates, 'country'));
		$this->assertSame(array(null, 'CA', null), array_column($rates, 'region'));
		$this->assertSame(array(0, 725, 813), array_column($rates, 'rate_bps'));

		list(, $errors) = PouchTaxes::validate(array(
			array('place' => 'Texas', 'name' => 'Sales tax', 'rate' => '6.25'),
			array('place' => 'TX (US)', 'name' => '', 'rate' => 'lots'),
			array('place' => 'Mordor', 'name' => 'Tax', 'rate' => '5'),
		));
		$this->assertSame(array('tax_1_place', 'tax_1_name', 'tax_1_rate', 'tax_2_place'), array_keys($errors));
	}
}
