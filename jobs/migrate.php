<?php
//Runs new database migrations, like vendor/bin/phinx migrate, for hosts without a
//shell:
//  curl -X POST -H "X-Job-Key: $JOB_KEY" https://your-store.example/jobs/migrate
//It extends Pooch's Controller, as ApplicationController reads the settings table,
//which isn't there before the first migration.
use Phinx\Config\Config;
use Phinx\Migration\Manager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class MigrateJob extends Controller{
	function index(){
		$output = new BufferedOutput();
		try{
			(new Manager(Config::fromPhp(ROOT.'/phinx.php'), new ArrayInput(array()), $output))->migrate('default');
			$this->json(array('ok' => true, 'output' => explode("\n", trim($output->fetch()))));
		}catch(Throwable $e){
			error_log('Pouch: migrating failed: '.$e->getMessage());
			$this->json(array('ok' => false, 'error' => $e->getMessage(), 'output' => explode("\n", trim($output->fetch()))), 500);
		}
	}
}
?>
