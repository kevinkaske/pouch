<?php
//Sales over time and best sellers
class AdminReportsController extends AdminController{
	//GET /admin/reports?period=30d
	function index(){
		$range = PouchReports::range(PouchText::input($this->query_string['period'] ?? ''));
		$currency = $this->settings['currency'];
		$this->values['range'] = $range;
		$this->values['summary'] = PouchReports::summary($this->db, $range['from'], $range['to'], $currency);
		$this->values['previous'] = PouchReports::summary($this->db, $range['previous_from'], $range['previous_to'], $currency);
		$this->values['series'] = PouchReports::series($this->db, $range['from'], $range['to'], $range['grain'], $currency);
		$this->values['best_sellers'] = PouchReports::bestSellers($this->db, $range['from'], $range['to'], $currency);
		$this->title('Reports');
	}

	//GET /admin/reports/export?period=30d: sales by day (or month) as CSV
	function export(){
		$range = PouchReports::range(PouchText::input($this->query_string['period'] ?? ''));
		$points = PouchReports::series($this->db, $range['from'], $range['to'], $range['grain'], $this->settings['currency']);
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="pouch-sales-'.$range['period'].'-'.date('Y-m-d').'.csv"');
		$this->halt(200, PouchCsv::build(array($range['grain'] === 'month' ? 'Month' : 'Date', 'Orders', 'Sales'), PouchReports::seriesRows($points)));
	}
}
?>
