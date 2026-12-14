<?php
//CSV reading and writing. Text cells that a spreadsheet would run as a formula
//(starting with = + - @) are written with a leading apostrophe, and read back
//without it.
final class PouchCsvException extends RuntimeException{}

final class PouchCsv{
	const MAX_BYTES = 5242880;
	const MAX_ROWS = 10000;

	//The rows as one CSV string, with a byte order mark so Excel reads UTF-8
	public static function build(array $header, array $rows){
		$out = fopen('php://temp', 'r+');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, $header, ',', '"', '');
		foreach($rows as $row){
			fputcsv($out, array_map(array(self::class, 'guard'), $row), ',', '"', '');
		}
		rewind($out);
		$csv = stream_get_contents($out);
		fclose($out);
		return $csv;
	}

	//Characters that make a spreadsheet read a cell as a formula
	const FORMULA_STARTS = "=+-@\t\r";

	public static function guard($value){
		if(is_string($value) && $value !== '' && strpos(self::FORMULA_STARTS, $value[0]) !== false){
			return "'".$value;
		}
		return $value;
	}

	public static function unguard($value){
		return strlen($value) > 1 && $value[0] === "'" && strpos(self::FORMULA_STARTS, $value[1]) !== false ? substr($value, 1) : $value;
	}

	//Reads a CSV file. Returns array($header, $rows), where each row is the list
	//of cells. Handles a byte order mark, Windows-1252 text from older Excel, and
	//files separated by semicolons. Throws PouchCsvException for unusable files.
	public static function read($path){
		$size = @filesize($path);
		if($size === false || $size === 0){
			throw new PouchCsvException('The file is empty.');
		}
		if($size > self::MAX_BYTES){
			throw new PouchCsvException('The file is larger than 5 MB. Split it into smaller files.');
		}
		$text = file_get_contents($path);
		if(strncmp($text, "\xEF\xBB\xBF", 3) === 0){
			$text = substr($text, 3);
		}
		if(!mb_check_encoding($text, 'UTF-8')){
			$text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		}
		$first_line = strtok($text, "\r\n");
		$delimiter = substr_count((string)$first_line, ';') > substr_count((string)$first_line, ',') ? ';' : ',';

		$in = fopen('php://temp', 'r+');
		fwrite($in, $text);
		rewind($in);
		$header = fgetcsv($in, null, $delimiter, '"', '');
		if(!is_array($header) || count(array_filter($header, function($h){ return trim((string)$h) !== ''; })) === 0){
			fclose($in);
			throw new PouchCsvException('The first row should hold the column names.');
		}
		$rows = array();
		while(($row = fgetcsv($in, null, $delimiter, '"', '')) !== false){
			if(count($rows) >= self::MAX_ROWS){
				fclose($in);
				throw new PouchCsvException('The file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
			}
			$rows[] = array_map(function($cell){ return self::unguard(trim((string)$cell)); }, $row);
		}
		fclose($in);
		return array(array_map(function($h){ return trim((string)$h); }, $header), $rows);
	}

	//"Compare-at price" → "compareatprice"
	public static function key($name){
		return preg_replace('/[^a-z0-9]/', '', strtolower($name));
	}
}

//Orders as CSV: one row per order
final class PouchOrderCsv{
	const HEADER = array('Order', 'Date', 'Status', 'Paid', 'Fulfilled', 'Email', 'Customer', 'Phone', 'Address line 1', 'Address line 2',
		'City', 'State or region', 'Postal code', 'Country', 'Items', 'Item count', 'Subtotal', 'Discount code', 'Discount', 'Shipping method', 'Shipping',
		'Tax', 'Tax rate', 'Tax included', 'Total', 'Refunded', 'Currency', 'Payment', 'Payment reference', 'Tracking carrier', 'Tracking number', 'Customer notes');

	public static function rows($db, $status = ''){
		if(isset(PouchOrders::STATUSES[$status])){
			$db->where('status', $status);
		}
		$db->orderBy('id', 'asc');
		$orders = $db->get('orders');
		$items = array();
		if(count($orders) > 0){
			$db->where('order_id', array_column($orders, 'id'), 'IN');
			$db->orderBy('id', 'asc');
			foreach($db->get('order_items') as $item){
				$items[(int)$item['order_id']][] = $item;
			}
		}
		$money = function($cents){ return PouchMoney::toDecimalString($cents); };
		$rows = array();
		foreach($orders as $o){
			$lines = $items[(int)$o['id']] ?? array();
			$rows[] = array(
				$o['number'], $o['created_at'], PouchOrders::label($o['status']), (string)$o['paid_at'], (string)$o['fulfilled_at'],
				$o['email'], $o['customer_name'], (string)$o['phone'], $o['address_line1'], (string)$o['address_line2'],
				$o['city'], (string)$o['region'], $o['postal_code'], $o['country'],
				implode('; ', array_map(function($i){
					return $i['quantity'].' × '.$i['name'].($i['variant_name'] ? ' ('.$i['variant_name'].')' : '').($i['sku'] ? ' ['.$i['sku'].']' : '');
				}, $lines)),
				array_sum(array_map('intval', array_column($lines, 'quantity'))),
				$money($o['subtotal_cents']), (string)$o['discount_code'], $money($o['discount_cents']), (string)$o['shipping_rate_name'], $money($o['shipping_cents']),
				$money($o['tax_cents']), (int)$o['tax_rate_bps'] > 0 ? PouchTaxes::percent($o['tax_rate_bps']) : '', $o['tax_included'] ? 'yes' : 'no', $money($o['total_cents']), $money($o['refunded_cents']), $o['currency'], $o['payment_method'], (string)$o['payment_reference'],
				(string)$o['tracking_carrier'], (string)$o['tracking_number'], (string)$o['notes'],
			);
		}
		return $rows;
	}
}
?>
