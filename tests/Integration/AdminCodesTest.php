<?php
require_once __DIR__.'/DatabaseTestCase.php';

final class AdminCodesTest extends DatabaseTestCase{
	private array $config = array('password_options' => array('cost' => 4), 'pouch_login_max_attempts' => 3, 'pouch_login_window_minutes' => 15);
	//RFC 6238's test secret, "12345678901234567890"
	const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

	protected function tearDown(): void{
		unset($_SESSION[PouchAdminCodes::PENDING_KEY]);
	}

	private function admin(): array{
		$id = $this->db->insert('admin_users', array(
			'name' => 'Admin', 'email' => 'a@example.com', 'password_hash' => password_hash('a-long-password-1', PASSWORD_DEFAULT, array('cost' => 4)),
			'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
		));
		return $this->reload($id);
	}

	private function reload(int $id): array{
		$this->db->where('id', $id);
		return $this->db->getOne('admin_users');
	}

	private function check(array $admin, string $code, int $now, string $ip = '10.0.0.1'): ?string{
		return PouchAdminCodes::check($this->db, $admin, $code, $ip, $this->config, $now);
	}

	public function testCodesMatchTheStandard(): void{
		//RFC 6238 appendix B, the last 6 of its 8 digits
		foreach(array(59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130') as $time => $code){
			$this->assertSame($code, PouchAdminCodes::code(self::SECRET, intdiv($time, 30)));
		}
		$this->assertSame(1, PouchAdminCodes::step(self::SECRET, '287 082', 59));
		$this->assertSame(1, PouchAdminCodes::step(self::SECRET, '287082', 89), 'a step late');
		$this->assertNull(PouchAdminCodes::step(self::SECRET, '287082', 120));
		$this->assertNull(PouchAdminCodes::step(self::SECRET, '', 59));
		$this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', PouchAdminCodes::newSecret());
		$this->assertStringStartsWith('data:image/svg+xml;base64,', PouchAdminCodes::qrCode(PouchAdminCodes::uri(self::SECRET, 'a@example.com', 'Shop: One')));
		$this->assertStringContainsString('issuer=Shop%20%20One&', PouchAdminCodes::uri(self::SECRET, 'a@example.com', 'Shop: One'));
	}

	public function testTurningOnNeedsARightCodeAndEndsOtherSessions(): void{
		$admin = $this->admin();
		$now = 1800000000;
		$this->assertNull(PouchAdminCodes::turnOn($this->db, $admin, self::SECRET, '000000', $now));
		$this->assertFalse(PouchAdminCodes::isOn($this->reload($admin['id'])));
		$code = PouchAdminCodes::code(self::SECRET, intdiv($now, 30));
		$recovery = PouchAdminCodes::turnOn($this->db, $admin, self::SECRET, $code, $now);
		$this->assertCount(10, array_unique($recovery));
		$on = $this->reload($admin['id']);
		$this->assertTrue(PouchAdminCodes::isOn($on));
		$this->assertSame((int)$admin['session_version'] + 1, (int)$on['session_version']);
		$this->assertStringContainsString('already used', $this->check($on, $code, $now), 'the code that turned it on');
		$this->assertNull($this->check($on, PouchAdminCodes::code(self::SECRET, intdiv($now, 30) + 1), $now + 30));
	}

	public function testRecoveryCodesWorkOnce(): void{
		$admin = $this->admin();
		$now = 1800000000;
		$recovery = PouchAdminCodes::turnOn($this->db, $admin, self::SECRET, PouchAdminCodes::code(self::SECRET, intdiv($now, 30)), $now);
		$admin = $this->reload($admin['id']);
		$this->assertNull($this->check($admin, ' '.strtoupper($recovery[0]).' ', $now));
		$this->assertNotNull($this->check($admin, $recovery[0], $now));
		$this->assertSame(9, PouchAdminCodes::recoveryCodesLeft($this->db, $admin['id']));
		$new = PouchAdminCodes::replaceRecoveryCodes($this->db, $admin['id']);
		$this->assertNotNull($this->check($admin, $recovery[1], $now));
		$this->assertNull($this->check($admin, $new[0], $now));
		PouchAdminCodes::turnOff($this->db, $admin);
		$this->assertSame(0, PouchAdminCodes::recoveryCodesLeft($this->db, $admin['id']));
		$this->assertFalse(PouchAdminCodes::isOn($this->reload($admin['id'])));
	}

	public function testKnowingThePasswordDoesntClearWrongCodes(): void{
		$admin = $this->admin();
		$now = 1800000000;
		PouchAdminCodes::turnOn($this->db, $admin, self::SECRET, PouchAdminCodes::code(self::SECRET, intdiv($now, 30)), $now);
		$admin = $this->reload($admin['id']);
		for($i = 0; $i < 3; $i++){
			$this->check($admin, 'wrong', $now);
			list($found) = PouchAuth::attempt($this->db, 'a@example.com', 'a-long-password-1', '10.0.0.1', $this->config);
			$this->assertNotNull($found);
		}
		$right = PouchAdminCodes::code(self::SECRET, intdiv($now, 30) + 1);
		$this->assertStringContainsString('Too many', $this->check($admin, $right, $now + 30));
		$this->assertNull($this->check($admin, $right, $now + 30, '10.9.9.9'), 'from elsewhere');
	}

	public function testSetupOnAPublicServerTakesItsKey(): void{
		$key = str_repeat('k', 64);
		$this->assertNull(PouchAuth::setupKeyError(null, array('env' => 'dev', 'job_key' => '')));
		$this->assertNull(PouchAuth::setupKeyError($key, array('env' => 'prod', 'job_key' => $key)));
		foreach(array(null, '', 'wrong', array($key)) as $wrong){
			$this->assertNotNull(PouchAuth::setupKeyError($wrong, array('env' => 'prod', 'job_key' => $key)));
		}
		$this->assertStringContainsString('Set JOB_KEY', PouchAuth::setupKeyError('', array('env' => 'prod', 'job_key' => '')));
	}

	public function testWaitingForACodeEnds(): void{
		$admin = $this->admin();
		$now = time();
		PouchAdminCodes::turnOn($this->db, $admin, self::SECRET, PouchAdminCodes::code(self::SECRET, intdiv($now, 30)), $now);
		$admin = $this->reload($admin['id']);
		$wait = function() use ($admin, $now){
			$_SESSION[PouchAdminCodes::PENDING_KEY] = array('id' => (int)$admin['id'], 'version' => (int)$admin['session_version'], 'at' => $now);
		};
		$this->assertNull(PouchAdminCodes::pending($this->db));
		$wait();
		$this->assertSame((int)$admin['id'], (int)PouchAdminCodes::pending($this->db, $now + 599)['id']);
		$this->assertNull(PouchAdminCodes::pending($this->db, $now + 601));
		$wait();
		PouchAuth::changePassword($this->db, $admin, 'a-brand-new-password', $this->config);
		$this->assertNull(PouchAdminCodes::pending($this->db, $now), 'the password changed');
	}
}
