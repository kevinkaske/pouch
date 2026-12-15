<?php
use Phinx\Migration\AbstractMigration;

//The email that holds a gift card's current code, so the admin can show the ones
//that couldn't be sent. There's no foreign key: emails are deleted after 30 days,
//by a job that shouldn't wait for (or lock) gift cards.
final class LinkGiftCardsToEmails extends AbstractMigration{
	public function up(): void{
		$this->table('gift_cards')
			->addColumn('email_message_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'email'])
			->addIndex(['email_message_id'])
			->update();

		//Codes are only stored hashed, so match emails still unsent by the code in their text
		foreach($this->fetchAll('SELECT id, body_text FROM email_messages WHERE status <> \'sent\' ORDER BY id') as $email){
			preg_match_all('/\b[A-HJ-NP-Z2-9]{4}(?:-[A-HJ-NP-Z2-9]{4}){3}\b/', (string)$email['body_text'], $codes);
			foreach($codes[0] as $code){
				$this->execute('UPDATE gift_cards SET email_message_id = '.(int)$email['id'].' WHERE code_hash = \''.hash('sha256', str_replace('-', '', $code)).'\'');
			}
		}
	}

	public function down(): void{
		$this->table('gift_cards')->removeIndex(['email_message_id'])->removeColumn('email_message_id')->update();
	}
}
