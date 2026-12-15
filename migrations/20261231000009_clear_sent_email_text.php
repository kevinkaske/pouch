<?php
use Phinx\Migration\AbstractMigration;

//pooch_mail 0.4 clears an email's text once it's sent, or 2 days after it's given
//up on, since it can hold sign-in links and gift card codes. This clears the text
//of emails from before the update. Unsent emails that may still go out keep theirs.
final class ClearSentEmailText extends AbstractMigration{
	public function up(): void{
		$this->execute('UPDATE email_messages SET body_text = \'\', body_html = NULL
			WHERE status = \'sent\'
			OR (status = \'failed\' AND attempts >= 5 AND COALESCE(locked_at, created_at) < UTC_TIMESTAMP() - INTERVAL 2 DAY)');
	}

	public function down(): void{
		//The text can't be brought back
	}
}
