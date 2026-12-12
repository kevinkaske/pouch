<?php
use Phinx\Migration\AbstractMigration;

//Shipping zones with named rates, and tax rates by place. The store's old flat
//shipping rate and single tax rate become an "Everywhere" zone and an
//"Everywhere else" tax rate, so totals don't change on upgrade.
final class CreateShippingZonesAndTaxRates extends AbstractMigration{
	public function up(): void{
		$this->table('shipping_zones')
			->addColumn('name', 'string', ['limit' => 80])
			->addColumn('places', 'text')
			->addColumn('position', 'integer', ['default' => 0])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->create();

		$this->table('shipping_rates')
			->addColumn('zone_id', 'integer', ['signed' => false])
			->addColumn('name', 'string', ['limit' => 60])
			->addColumn('price_cents', 'integer', ['signed' => false])
			->addColumn('free_over_cents', 'integer', ['signed' => false, 'null' => true])
			->addColumn('position', 'integer', ['default' => 0])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addForeignKey('zone_id', 'shipping_zones', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
			->create();

		$this->table('tax_rates')
			->addColumn('country', 'string', ['limit' => 2])
			->addColumn('region', 'string', ['limit' => 3, 'null' => true])
			->addColumn('name', 'string', ['limit' => 40])
			->addColumn('rate_bps', 'integer', ['signed' => false])
			->addColumn('created_at', 'datetime')
			->addColumn('updated_at', 'datetime')
			->addIndex(['country', 'region'])
			->create();

		$this->table('orders')
			->addColumn('shipping_rate_name', 'string', ['limit' => 60, 'null' => true, 'after' => 'shipping_cents'])
			->addColumn('tax_name', 'string', ['limit' => 40, 'null' => true, 'after' => 'tax_cents'])
			->addColumn('tax_rate_bps', 'integer', ['signed' => false, 'default' => 0, 'after' => 'tax_name'])
			->addColumn('tax_included', 'boolean', ['default' => false, 'after' => 'tax_rate_bps'])
			->update();

		$old = array('shipping_flat_cents' => '500', 'free_shipping_over_cents' => '', 'tax_rate_bps' => '0');
		foreach($this->fetchAll("SELECT name, value FROM settings WHERE name IN ('shipping_flat_cents', 'free_shipping_over_cents', 'tax_rate_bps')") as $row){
			$old[$row['name']] = (string)$row['value'];
		}
		$now = date('Y-m-d H:i:s');
		$this->table('shipping_zones')->insert(array('name' => 'Everywhere', 'places' => '*', 'position' => 1, 'created_at' => $now, 'updated_at' => $now))->saveData();
		$zone = $this->fetchRow('SELECT MAX(id) AS id FROM shipping_zones');
		$this->table('shipping_rates')->insert(array(
			'zone_id' => $zone['id'], 'name' => 'Standard', 'price_cents' => (int)$old['shipping_flat_cents'],
			'free_over_cents' => $old['free_shipping_over_cents'] === '' ? null : (int)$old['free_shipping_over_cents'],
			'position' => 0, 'created_at' => $now, 'updated_at' => $now,
		))->saveData();
		if((int)$old['tax_rate_bps'] > 0){
			$this->table('tax_rates')->insert(array('country' => '*', 'region' => null, 'name' => 'Tax', 'rate_bps' => (int)$old['tax_rate_bps'], 'created_at' => $now, 'updated_at' => $now))->saveData();
			$this->execute('UPDATE orders SET tax_rate_bps = '.(int)$old['tax_rate_bps'].' WHERE tax_cents > 0');
		}
		$this->execute("DELETE FROM settings WHERE name IN ('shipping_flat_cents', 'free_shipping_over_cents', 'tax_rate_bps')");
	}

	public function down(): void{
		//The first zone's first rate, and the "Everywhere else" tax rate, become the flat settings again
		$rate = $this->fetchRow('SELECT r.price_cents, r.free_over_cents FROM shipping_rates r JOIN shipping_zones z ON z.id = r.zone_id ORDER BY z.position, z.id, r.position, r.id LIMIT 1');
		$tax = $this->fetchRow("SELECT rate_bps FROM tax_rates WHERE country = '*' LIMIT 1");
		$settings = array(
			'shipping_flat_cents' => $rate ? (string)$rate['price_cents'] : '500',
			'free_shipping_over_cents' => $rate && $rate['free_over_cents'] !== null ? (string)$rate['free_over_cents'] : '',
			'tax_rate_bps' => $tax ? (string)$tax['rate_bps'] : '0',
		);
		$this->execute("DELETE FROM settings WHERE name IN ('shipping_flat_cents', 'free_shipping_over_cents', 'tax_rate_bps', 'tax_shipping', 'prices_include_tax')");
		foreach($settings as $name => $value){
			$this->table('settings')->insert(array('name' => $name, 'value' => $value))->saveData();
		}
		$this->table('orders')->removeColumn('shipping_rate_name')->removeColumn('tax_name')->removeColumn('tax_rate_bps')->removeColumn('tax_included')->update();
		$this->table('tax_rates')->drop()->save();
		$this->table('shipping_rates')->drop()->save();
		$this->table('shipping_zones')->drop()->save();
	}
}
