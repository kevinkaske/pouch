<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class RolesTest extends DatabaseTestCase{
	private function admin(string $role, string $name): array{
		$now = date('Y-m-d H:i:s');
		$id = $this->db->insert('admin_users', array('name' => $name, 'email' => strtolower($name).'@example.com', 'role' => $role, 'password_hash' => 'x', 'created_at' => $now, 'updated_at' => $now));
		$this->db->where('id', $id);
		return $this->db->getOne('admin_users');
	}

	public function testWhatEachRoleCanOpen(): void{
		foreach(array('admin_dashboard', 'admin_account', 'admin_orders', 'admin_products', 'admin_categories') as $page){
			$this->assertTrue(PouchRoles::can('staff', $page), $page);
		}
		foreach(array('admin_customers', 'admin_discounts', 'admin_reports', 'admin_shipping', 'admin_taxes', 'admin_settings', 'admin_users') as $page){
			$this->assertFalse(PouchRoles::can('staff', $page), $page);
		}
		$this->assertFalse(PouchRoles::can('staff', 'admin_dashboard', 'delete_sample_data'));
		$this->assertTrue(PouchRoles::can('manager', 'admin_dashboard', 'delete_sample_data'));
		$this->assertTrue(PouchRoles::can('manager', 'admin_shipping', 'update'));
		$this->assertFalse(PouchRoles::can('manager', 'admin_settings', 'update'), 'payments and store settings');
		$this->assertFalse(PouchRoles::can('manager', 'admin_users'));
		$this->assertFalse(PouchRoles::can('manager', 'admin_api'), 'API keys can read every order and customer');
		$this->assertTrue(PouchRoles::can('owner', 'admin_api', 'create_key'));
		$this->assertTrue(PouchRoles::can('manager', 'admin_theme', 'update'));
		$this->assertFalse(PouchRoles::can('staff', 'admin_theme'));
		$this->assertTrue(PouchRoles::can('owner', 'admin_users', 'role'));
		$this->assertFalse(PouchRoles::can('manager', 'admin_something_new'), 'new pages are for owners until listed');
		$this->assertFalse(PouchRoles::can('nonsense', 'admin_dashboard'));
	}

	public function testRoleChangesAreChecked(): void{
		$owner = $this->admin('owner', 'Olive');
		$manager = $this->admin('manager', 'Max');
		$this->assertNull(PouchRoles::changeError($this->db, $owner, $manager, 'staff'));
		$this->assertSame('Choose a role.', PouchRoles::changeError($this->db, $owner, $manager, 'admin'));
		$this->assertSame('Only owners can change roles.', PouchRoles::changeError($this->db, $manager, $owner, 'staff'));
		$this->assertStringContainsString('your own role', PouchRoles::changeError($this->db, $owner, $owner, 'staff'));

		//Two owners: one can step the other down, but not the last one
		$second = $this->admin('owner', 'Oscar');
		$this->assertNull(PouchRoles::changeError($this->db, $owner, $second, 'manager'));
		$this->db->where('id', $owner['id']);
		$this->db->update('admin_users', array('role' => 'manager'));
		$this->assertSame(1, PouchRoles::owners($this->db));
		//Even another owner (say, one just removed) can't step down the last one
		$this->assertSame('A store needs at least one owner.', PouchRoles::changeError($this->db, array('id' => 0, 'role' => 'owner'), $second, 'manager'));
	}
}
