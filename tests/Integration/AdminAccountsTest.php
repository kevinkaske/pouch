<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class AdminAccountsTest extends DatabaseTestCase{
	private $config = array('password_options' => array('cost' => 4), 'pouch_login_max_attempts' => 3, 'pouch_login_window_minutes' => 15);

	private function admin(string $email, string $password = 'a-long-password-1'): array{
		$id = $this->db->insert('admin_users', array(
			'name' => 'Admin', 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT, array('cost' => 4)),
			'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
		));
		$this->db->where('id', $id);
		return $this->db->getOne('admin_users');
	}

	public function testEmailMustBeUniqueExceptForYourself(): void{
		$a = $this->admin('a@example.com');
		$this->admin('b@example.com');
		list(, $errors) = PouchAuth::validateProfile($this->db, array('name' => 'A', 'email' => 'B@example.com'), $a['id']);
		$this->assertArrayHasKey('email', $errors);
		list($clean, $errors) = PouchAuth::validateProfile($this->db, array('name' => 'A', 'email' => 'a@example.com'), $a['id']);
		$this->assertSame(array(), $errors);
		$this->assertSame('a@example.com', $clean['email']);
	}

	public function testChangingPasswordInvalidatesOldSessions(): void{
		$a = $this->admin('a@example.com');
		$_SESSION = array('pouch_admin_session_version' => (int)$a['session_version']);
		$this->assertTrue(PouchAuth::sessionIsCurrent($a));

		$version = PouchAuth::changePassword($this->db, $a, 'a-brand-new-password', $this->config);
		$this->db->where('id', $a['id']);
		$updated = $this->db->getOne('admin_users');
		$this->assertSame($version, (int)$updated['session_version']);
		$this->assertFalse(PouchAuth::sessionIsCurrent($updated), 'a session from before the change is no longer valid');
		$this->assertTrue(password_verify('a-brand-new-password', $updated['password_hash']));

		list($signed_in) = PouchAuth::attempt($this->db, 'a@example.com', 'a-long-password-1', '127.0.0.1', $this->config);
		$this->assertNull($signed_in, 'the old password stops working');
		list($signed_in) = PouchAuth::attempt($this->db, 'a@example.com', 'a-brand-new-password', '127.0.0.1', $this->config);
		$this->assertSame((int)$a['id'], (int)$signed_in['id']);
	}

	public function testRepeatedFailuresLockOutThatEmailAndAddress(): void{
		$this->admin('a@example.com');
		for($i = 0; $i < 3; $i++){
			PouchAuth::attempt($this->db, 'a@example.com', 'wrong', '10.0.0.1', $this->config);
		}
		list($admin, $error) = PouchAuth::attempt($this->db, 'a@example.com', 'a-long-password-1', '10.0.0.1', $this->config);
		$this->assertNull($admin);
		$this->assertStringContainsString('Too many failed attempts', $error);
		list($admin) = PouchAuth::attempt($this->db, 'a@example.com', 'a-long-password-1', '10.0.0.2', $this->config);
		$this->assertNotNull($admin, 'another address is not locked out');
	}

	public function testGuessingFromManyAddressesOrAcrossManyEmailsIsLockedOut(): void{
		$this->admin('a@example.com');
		$max = (int)$this->config['pouch_login_max_attempts'];
		$wide = $max * PouchAuth::WIDE_LIMIT_FACTOR;
		//One email, a new address each time
		for($i = 0; $i < $wide; $i++){
			PouchAuth::attempt($this->db, 'a@example.com', 'wrong', '10.1.0.'.$i, $this->config);
		}
		list($admin, $error) = PouchAuth::attempt($this->db, 'a@example.com', 'a-long-password-1', '10.2.0.1', $this->config);
		$this->assertNull($admin, 'one email is locked out from every address');
		$this->assertStringContainsString('Too many failed attempts', $error);

		//One address, a new email each time
		for($i = 0; $i < $wide; $i++){
			PouchAuth::attempt($this->db, 'guess'.$i.'@example.com', 'wrong', '10.3.0.1', $this->config);
		}
		$this->admin('b@example.com');
		list($admin) = PouchAuth::attempt($this->db, 'b@example.com', 'a-long-password-1', '10.3.0.1', $this->config);
		$this->assertNull($admin, 'an address guessing across emails is locked out');
		list($admin) = PouchAuth::attempt($this->db, 'b@example.com', 'a-long-password-1', '10.4.0.1', $this->config);
		$this->assertNotNull($admin, 'other addresses can still sign in to other accounts');
	}
}
