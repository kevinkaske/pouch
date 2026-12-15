<?php
use Phinx\Migration\AbstractMigration;

//Sign-in links' times are now UTC (pooch_signin_passwordless) instead of the store's
//time zone. Links last 30 minutes, so waiting ones are dropped, not converted.
final class ClearSignInLinks extends AbstractMigration{
	public function up(): void{
		$this->execute('DELETE FROM customer_sign_in_links');
	}

	public function down(): void{
		$this->execute('DELETE FROM customer_sign_in_links');
	}
}
