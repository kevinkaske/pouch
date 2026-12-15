<?php
//Fixed admin roles. Owners can do everything; managers everything except
//admins, payments and store settings; staff work with orders, products and
//categories. Access is checked per admin page (controller), with a few actions
//that need more than their page.
final class PouchRoles{
	const ROLES = array(
		'owner' => array('Owner', 'Everything, including admins, payments and store settings.'),
		'manager' => array('Manager', 'Everything except admins, payments and store settings.'),
		'staff' => array('Staff', 'Orders, returns, reviews, products and categories.'),
	);
	const DEFAULT_ROLE = 'staff';

	//Admin pages and who can open them. Pages not listed are for owners only.
	const PAGES = array(
		'admin_dashboard' => array('owner', 'manager', 'staff'),
		'admin_account' => array('owner', 'manager', 'staff'),
		'admin_orders' => array('owner', 'manager', 'staff'),
		'admin_returns' => array('owner', 'manager', 'staff'),
		'admin_reviews' => array('owner', 'manager', 'staff'),
		'admin_products' => array('owner', 'manager', 'staff'),
		'admin_categories' => array('owner', 'manager', 'staff'),
		//What buyers install
		'admin_releases' => array('owner', 'manager'),
		'admin_customers' => array('owner', 'manager'),
		'admin_discounts' => array('owner', 'manager'),
		'admin_gift_cards' => array('owner', 'manager'),
		'admin_abandoned_checkouts' => array('owner', 'manager'),
		'admin_reports' => array('owner', 'manager'),
		'admin_shipping' => array('owner', 'manager'),
		'admin_taxes' => array('owner', 'manager'),
		'admin_theme' => array('owner', 'manager'),
		'admin_settings' => array('owner'),
		'admin_users' => array('owner'),
	);

	//Actions that need a different role from the rest of their page
	const ACTIONS = array(
		'admin_dashboard/delete_sample_data' => array('owner', 'manager'),
		//Refunds give money back, so staff can't make them
		'admin_orders/refund' => array('owner', 'manager'),
		'admin_orders/create_refund' => array('owner', 'manager'),
		'admin_orders/resolve_refund' => array('owner', 'manager'),
		'admin_orders/access' => array('owner', 'manager'),
	);

	public static function label($role){
		return self::ROLES[$role][0] ?? ucfirst((string)$role);
	}

	public static function can($role, $controller, $action = 'index'){
		$allowed = self::ACTIONS[$controller.'/'.$action] ?? self::PAGES[$controller] ?? array('owner');
		return in_array($role, $allowed, true);
	}

	//Why $actor can't give $target the role $role, or null when they can
	public static function changeError($db, array $actor, array $target, $role){
		if(!isset(self::ROLES[$role])){
			return 'Choose a role.';
		}
		if($actor['role'] !== 'owner'){
			return 'Only owners can change roles.';
		}
		if((int)$actor['id'] === (int)$target['id']){
			return 'You can\'t change your own role. Ask another owner to do it.';
		}
		if($target['role'] === 'owner' && $role !== 'owner' && self::owners($db) <= 1){
			return 'A store needs at least one owner.';
		}
		return null;
	}

	public static function owners($db){
		$db->where('role', 'owner');
		return (int)$db->getValue('admin_users', 'COUNT(*)');
	}
}
?>
