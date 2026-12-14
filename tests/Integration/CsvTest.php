<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class CsvTest extends DatabaseTestCase{
	private array $files = array();

	protected function tearDown(): void{
		foreach($this->files as $file){
			@unlink($file);
		}
	}

	private function file(string $contents): string{
		$path = tempnam(sys_get_temp_dir(), 'pouch-csv');
		file_put_contents($path, $contents);
		$this->files[] = $path;
		return $path;
	}

	//Imports CSV text. Returns array($summary, $errors).
	private function import(string $csv): array{
		list($header, $rows) = PouchCsv::read($this->file($csv));
		return PouchProductCsv::import($this->db, $header, $rows, null);
	}

	private function productBySlug(string $slug): ?array{
		$this->db->where('slug', $slug);
		return $this->db->getOne('products') ?: null;
	}

	public function testReadingHandlesExcelQuirks(): void{
		$csv = PouchCsv::build(array('Name', 'Note'), array(array('=SUM(A1)', 'Café'), array('-5 off', 'plain')));
		$this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
		$this->assertStringContainsString("'=SUM(A1)", $csv, 'formulas are neutralized');
		$this->assertSame("'\t=1+1", PouchCsv::guard("\t=1+1"), 'a leading tab is neutralized too');
		$this->assertSame("'\r=1+1", PouchCsv::guard("\r=1+1"), 'and a leading carriage return');
		$this->assertSame("\t=1+1", PouchCsv::unguard("'\t=1+1"));
		list($header, $rows) = PouchCsv::read($this->file($csv));
		$this->assertSame(array('Name', 'Note'), $header);
		$this->assertSame(array(array('=SUM(A1)', 'Café'), array('-5 off', 'plain')), $rows, 'and come back as typed');

		list($header, $rows) = PouchCsv::read($this->file("Name;Price\r\n".mb_convert_encoding('Crème', 'Windows-1252', 'UTF-8').";12,50\r\n"));
		$this->assertSame(array('Name', 'Price'), $header, 'semicolons, as Excel uses in some countries');
		$this->assertSame('Crème', $rows[0][0], 'Windows-1252 text is converted');

		$this->expectException(PouchCsvException::class);
		PouchCsv::read($this->file(''));
	}

	public function testImportAddsProductsVariantsAndCategories(): void{
		$csv = "Handle,Name,Description,Status,Category,Option1 Name,Option1 Value,Option2 Name,Option2 Value,SKU,Price,Compare-at price,Track inventory,Stock\n"
			."mug,Mug,A mug,active,Kitchen,,,,,MUG-1,12.00,,yes,10\n"
			."tee,Tee,\"A tee, soft\",active,Clothing,Size,S,Color,Black,TEE-S-B,20.00,25.00,yes,3\n"
			."tee,,,,,,M,,Black,TEE-M-B,22.00,,,0\n"
			."note,Gift note,,,,,,,,,1.50,,no,\n";
		list($summary, $errors) = $this->import($csv);
		$this->assertSame(array(), $errors);
		$this->assertSame(array('created' => 3, 'updated' => 0, 'variants' => 2), $summary);

		$mug = $this->productBySlug('mug');
		$this->assertSame(1200, (int)$mug['price_cents']);
		$this->assertSame(10, (int)$mug['inventory']);
		$this->assertSame('created', PouchInventory::history($this->db, $mug['id'])[0]['reason']);
		$this->assertSame(array('Clothing', 'Kitchen'), array_column(PouchCatalog::categories($this->db), 'name'));

		$tee = $this->productBySlug('tee');
		$this->assertSame('A tee, soft', $tee['description']);
		$variants = PouchVariants::forProduct($this->db, $tee['id']);
		$this->assertSame(array('S / Black', 'M / Black'), array_map(array('PouchVariants', 'label'), $variants));
		$this->assertSame(2500, (int)$variants[0]['compare_at_cents']);
		$this->assertSame(2000, (int)$tee['price_cents']);
		$this->assertSame(2200, (int)$tee['max_price_cents']);
		$this->assertSame(3, (int)$tee['inventory']);

		$note = $this->productBySlug('note');
		$this->assertSame('draft', $note['status'], 'no status means draft');
		$this->assertSame(0, (int)$note['track_inventory']);
	}

	public function testExportThenImportChangesNothing(): void{
		PouchSampleData::load($this->db);
		$before = PouchProductCsv::rows($this->db);
		$csv = PouchCsv::build(PouchProductCsv::HEADER, $before);
		list($summary, $errors) = $this->import($csv);
		$this->assertSame(array(), $errors);
		$this->assertSame(0, $summary['created']);
		$this->assertSame(count(PouchSampleData::PRODUCTS), $summary['updated']);
		$this->assertSame($before, PouchProductCsv::rows($this->db));
		$this->assertSame(0, $this->db->getValue('inventory_movements', 'COUNT(*)'), 'no stock changed');
	}

	public function testPartialColumnsUpdateOnlyThoseFields(): void{
		$this->import("Handle,Name,SKU,Price,Stock,Status\nmug,Mug,MUG-1,12.00,10,active\n");
		list($summary, $errors) = $this->import("Handle,Price\nmug,14.50\n");
		$this->assertSame(array(), $errors);
		$mug = $this->productBySlug('mug');
		$this->assertSame(1450, (int)$mug['price_cents']);
		$this->assertSame(10, (int)$mug['inventory']);
		$this->assertSame('MUG-1', $mug['sku']);
		$this->assertSame('active', $mug['status']);
	}

	public function testProblemsAreReportedByRowAndNothingIsSaved(): void{
		$csv = "Handle,Name,Option1 Name,Option1 Value,SKU,Price,Stock\n"
			."good,Good,,,G-1,5.00,1\n"
			."bad,Bad,,,,abc,1\n"
			."dup,Dup,,,G-1,5.00,1\n"
			."twice,Twice,,,,5.00,1\n"
			."twice,Twice,,,,5.00,1\n"
			."tee,Tee,Size,S,,,1\n"
			."tee,,,\"M\",,9.00,x\n";
		list($summary, $errors) = $this->import($csv);
		$this->assertNull($summary);
		$this->assertStringStartsWith('Row 3: Enter a price', $errors[0]);
		$this->assertStringStartsWith('Row 4: ', $errors[1]);
		$this->assertStringContainsString('G-1', $errors[1]);
		$this->assertStringStartsWith('Row 6: Rows 5, 6 have the same handle', $errors[2]);
		$this->assertStringStartsWith('Row 7: Enter a price for S', $errors[3]);
		$this->assertStringStartsWith('Row 8: Enter the stock for M', $errors[4]);
		$this->assertSame(0, $this->db->getValue('products', 'COUNT(*)'), 'nothing was saved');
		$this->assertSame(0, $this->db->getValue('categories', 'COUNT(*)'));

		list(, $errors) = $this->import("Price,Stock\n1,2\n");
		$this->assertStringContainsString('needs a Name or Handle column', $errors[0]);
	}

	public function testOrdersExport(): void{
		$product = $this->product(array('name' => '=Tote', 'price_cents' => 2500, 'sku' => 'TOTE'));
		$items = array($product => 2);
		PouchOrders::place($this->db, new PouchCart($items), $this->customer(), PouchSettings::DEFAULTS);
		$rows = PouchOrderCsv::rows($this->db);
		$this->assertCount(1, $rows);
		$row = array_combine(PouchOrderCsv::HEADER, $rows[0]);
		$this->assertSame('1001', $row['Order']);
		$this->assertSame('Awaiting payment', $row['Status']);
		$this->assertSame('2 × =Tote [TOTE]', $row['Items']);
		$this->assertSame('55.00', $row['Total']);
		$this->assertCount(0, PouchOrderCsv::rows($this->db, 'paid'));
	}
}
