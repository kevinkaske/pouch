<?php
class AdminDashboardController extends AdminController{
	public $post_only_actions = array('delete_sample_data');

	//GET /admin
	function index(){
		$this->db->orderBy('created_at', 'desc');
		$this->values['recent_orders'] = $this->db->get('orders', 5);

		$this->db->where('status', 'pending');
		$this->values['pending_count'] = (int)$this->db->getValue('orders', 'COUNT(*)');
		$this->db->where('status', 'paid');
		$this->values['to_fulfil_count'] = (int)$this->db->getValue('orders', 'COUNT(*)');

		$this->db->where('status', 'active');
		$this->values['active_products'] = (int)$this->db->getValue('products', 'COUNT(*)');

		//Products without options, and each variant of those with options
		$this->values['low_stock'] = $this->db->rawQuery(
			'SELECT id, name, NULL AS variant_name, inventory FROM products p
				WHERE status = ? AND track_inventory = 1 AND inventory <= ?
				AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id)
			UNION ALL
			SELECT p.id, p.name, CONCAT_WS(?, v.option1, v.option2, v.option3), v.inventory FROM product_variants v
				JOIN products p ON p.id = v.product_id
				WHERE p.status = ? AND p.track_inventory = 1 AND v.inventory <= ?
			ORDER BY inventory ASC, name ASC LIMIT 5',
			array('active', (int)$this->settings['low_stock_threshold'], ' / ', 'active', (int)$this->settings['low_stock_threshold'])
		);

		$this->db->where('status', array('paid', 'fulfilled'), 'IN');
		$this->db->where('created_at', date('Y-m-d H:i:s', strtotime('-30 days')), '>=');
		$this->values['sales_30d_cents'] = (int)$this->db->getValue('orders', 'COALESCE(SUM(total_cents), 0)');

		$this->values['has_sample_data'] = PouchSampleData::exists($this->db);
		$this->db->where('dispute_status', 'open');
		$this->db->orderBy('id', 'asc');
		$this->values['disputed_orders'] = $this->db->get('orders', 20, array('number'));
		$this->values['returns_to_review'] = PouchReturns::countOpen($this->db);
		$this->values['email_off'] = $this->config['env'] !== 'dev' && !PouchMail::isConfigured($this->config);
		$this->values['failing_emails'] = PouchMail::failing($this->db);
		$this->values['undelivered_gift_cards'] = PouchRoles::can($this->admin['role'], 'admin_gift_cards', 'index')
			? count(PouchGiftCards::undelivered($this->db, $this->config)) : 0;
		$this->title('Dashboard');
	}

	//POST /admin/sample-data/delete
	function delete_sample_data(){
		$files = PouchImages::files($this->config);
		$deleted = $this->transaction(function($db) use ($files){
			return PouchSampleData::delete($db, $files);
		});
		flash('notice', 'Sample data was removed ('.$deleted.' '.($deleted === 1 ? 'product' : 'products').' deleted; any on existing orders were archived).');
		$this->redirect('/admin');
	}
}
?>
