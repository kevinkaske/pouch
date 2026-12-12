<?php
//Countries offered at checkout. Shipping and tax are flat for now, so this is
//only an address field; trim it to the places you ship to.
final class PouchCountries{
	const LIST = array(
		'US' => 'United States', 'CA' => 'Canada', 'MX' => 'Mexico', 'GB' => 'United Kingdom', 'IE' => 'Ireland',
		'AU' => 'Australia', 'NZ' => 'New Zealand', 'AT' => 'Austria', 'BE' => 'Belgium', 'DK' => 'Denmark',
		'FI' => 'Finland', 'FR' => 'France', 'DE' => 'Germany', 'IT' => 'Italy', 'NL' => 'Netherlands',
		'NO' => 'Norway', 'PL' => 'Poland', 'PT' => 'Portugal', 'ES' => 'Spain', 'SE' => 'Sweden',
		'CH' => 'Switzerland', 'JP' => 'Japan', 'SG' => 'Singapore',
	);
}
?>
