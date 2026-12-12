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

		$this->db->where('status', 'active');
		$this->db->where('track_inventory', 1);
		$this->db->where('inventory', 3, '<=');
		$this->db->orderBy('inventory', 'asc');
		$this->values['low_stock'] = $this->db->get('products', 5);

		$this->db->where('status', array('paid', 'fulfilled'), 'IN');
		$this->db->where('created_at', date('Y-m-d H:i:s', strtotime('-30 days')), '>=');
		$this->values['sales_30d_cents'] = (int)$this->db->getValue('orders', 'COALESCE(SUM(total_cents), 0)');

		$this->values['has_sample_data'] = PouchSampleData::exists($this->db);
		$this->title('Dashboard');
	}

	//POST /admin/sample-data/delete
	function delete_sample_data(){
		$upload_dir = $this->config['pouch_upload_dir'];
		$deleted = $this->transaction(function($db) use ($upload_dir){
			return PouchSampleData::delete($db, $upload_dir);
		});
		flash('notice', 'Sample data was removed ('.$deleted.' '.($deleted === 1 ? 'product' : 'products').' deleted; any on existing orders were archived).');
		$this->redirect('/admin');
	}
}
?>
