<?php
use Phinx\Migration\AbstractMigration;

//Stores can turn on more than one payment provider (Stripe and PayPal), so the
//single payment_provider setting becomes the list payment_providers. Orders
//remember when their latest payment attempt started, so the check_payments job
//can ask PayPal about attempts that never finished.
final class AddPaymentProviders extends AbstractMigration{
	public function up(): void{
		$this->table('orders')
			->addColumn('payment_started_at', 'datetime', ['null' => true, 'after' => 'payment_reference'])
			->addIndex(['status', 'payment_method', 'payment_started_at'])
			->update();
		$this->execute("UPDATE orders SET payment_started_at = updated_at WHERE status = 'pending' AND payment_reference IS NOT NULL");
		$this->execute("INSERT INTO settings (name, value) SELECT 'payment_providers', value FROM settings WHERE name = 'payment_provider' AND value <> 'manual'");
		$this->execute("DELETE FROM settings WHERE name = 'payment_provider'");
	}

	public function down(): void{
		//Back to one provider: the first that was on
		$this->execute("INSERT INTO settings (name, value) SELECT 'payment_provider', SUBSTRING_INDEX(value, ',', 1) FROM settings WHERE name = 'payment_providers' AND value <> ''");
		$this->execute("DELETE FROM settings WHERE name = 'payment_providers'");
		$this->table('orders')
			->removeIndex(['status', 'payment_method', 'payment_started_at'])
			->removeColumn('payment_started_at')
			->update();
	}
}
