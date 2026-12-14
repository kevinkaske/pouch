<?php
//Runs plugin events that couldn't be handled straight away (docs/PLUGINS.md).
//Each is tried 6 times over about 14 hours before it's marked failed. Run it
//every minute:
//  * * * * * cd /var/www/pouch && vendor/bin/pooch-job run_plugin_events
class RunPluginEventsJob extends ApplicationController{
	function index(){
		list($handled, $failed) = PouchPlugins::retry($this->db, $this->config);
		echo 'Handled '.$handled.', still failing '.$failed.".\n";
	}
}
?>
