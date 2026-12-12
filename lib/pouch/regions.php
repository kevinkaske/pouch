<?php
//States and provinces for the countries where shipping and tax often differ by
//region. At checkout these countries get a list instead of a text field, so
//addresses carry a code (CA, ON, NSW) that zones and tax rates can match.
final class PouchRegions{
	const LIST = array(
		'US' => array(
			'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado',
			'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia',
			'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
			'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts',
			'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana',
			'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico',
			'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
			'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota',
			'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington',
			'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming', 'PR' => 'Puerto Rico', 'GU' => 'Guam',
			'VI' => 'U.S. Virgin Islands', 'AS' => 'American Samoa', 'MP' => 'Northern Mariana Islands',
			'AA' => 'Armed Forces Americas', 'AE' => 'Armed Forces Europe', 'AP' => 'Armed Forces Pacific',
		),
		'CA' => array(
			'AB' => 'Alberta', 'BC' => 'British Columbia', 'MB' => 'Manitoba', 'NB' => 'New Brunswick', 'NL' => 'Newfoundland and Labrador',
			'NS' => 'Nova Scotia', 'NT' => 'Northwest Territories', 'NU' => 'Nunavut', 'ON' => 'Ontario', 'PE' => 'Prince Edward Island',
			'QC' => 'Quebec', 'SK' => 'Saskatchewan', 'YT' => 'Yukon',
		),
		'AU' => array(
			'ACT' => 'Australian Capital Territory', 'NSW' => 'New South Wales', 'NT' => 'Northern Territory', 'QLD' => 'Queensland',
			'SA' => 'South Australia', 'TAS' => 'Tasmania', 'VIC' => 'Victoria', 'WA' => 'Western Australia',
		),
	);

	const LABELS = array('US' => 'State', 'CA' => 'Province or territory', 'AU' => 'State or territory');

	public static function has($country){
		return isset(self::LIST[$country]);
	}

	public static function label($country){
		return self::LABELS[$country] ?? 'State / province / region';
	}

	//The region code for a code or name ("ca", "California"), or null
	public static function find($country, $value){
		if(!isset(self::LIST[$country])){
			return null;
		}
		$value = trim((string)$value);
		$upper = strtoupper($value);
		if(isset(self::LIST[$country][$upper])){
			return $upper;
		}
		foreach(self::LIST[$country] as $code => $name){
			if(strcasecmp($name, $value) === 0){
				return $code;
			}
		}
		return null;
	}

	public static function name($country, $code){
		return self::LIST[$country][$code] ?? (string)$code;
	}
}
?>
