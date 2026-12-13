<?php
use Phinx\Migration\AbstractMigration;

//Counts each API key's requests in the current minute, for the rate limit
final class AddApiRateLimit extends AbstractMigration{
	public function change(): void{
		$this->table('api_keys')
			//The minute being counted, as a Unix time divided by 60
			->addColumn('rate_minute', 'integer', ['signed' => false, 'default' => 0])
			->addColumn('rate_count', 'integer', ['signed' => false, 'default' => 0])
			->update();
	}
}
