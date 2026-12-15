<?php
//Outgoing email, sent by kevinkaske/pooch_mail (PoochMail\Mailer): every message
//is saved in email_messages and sent at once, and one that fails is retried by
//the send_email job. Without MAIL_DSN, messages are written to storage/mail/ in
//development and kept unsent in production. This only adds the store's name
//and contact email as the sender's name and reply-to address.
final class PouchMail{
	const MAX_SUBJECT = 255;

	//Tests can swap in their own Symfony transport
	public static $transport = null;

	public static function mailer($db, array $settings, array $config){
		$config['mail'] = array_merge(is_array($config['mail'] ?? null) ? $config['mail'] : array(), array(
			'from_name' => ($settings['store_name'] ?? '') !== '' ? $settings['store_name'] : 'Pouch',
			'reply_to' => $settings['contact_email'] ?? '',
		));
		return new PoochMail\Mailer($db, $config, self::$transport);
	}

	public static function isConfigured(array $config){
		$mail = is_array($config['mail'] ?? null) ? $config['mail'] : array();
		return (string)($mail['from'] ?? '') !== '' && (self::$transport !== null || (string)($mail['dsn'] ?? '') !== '');
	}

	//Emails from the last day that haven't been delivered. Customers can't sign in
	//without email, so the dashboard says when it's failing.
	public static function failing($db, $now = null){
		$db->where('status', 'failed');
		$db->where('created_at', date('Y-m-d H:i:s', ($now ?? time()) - 86400), '>=');
		return (int)$db->getValue('email_messages', 'COUNT(*)');
	}

	//Renders views/emails/{template}.text.php and .html.php (in _layout.html.php)
	//with $vars and the store's settings, saves the message and tries to send it.
	//Never throws for a delivery problem. Returns the message's id.
	public static function send($db, $to, $subject, $template, array $vars, array $settings, array $config){
		return self::mailer($db, $settings, $config)->send((string)$to, self::subject($subject), $template, array_merge($vars, array('settings' => $settings)));
	}

	//Renders and saves a message like send(), without sending it: for use inside
	//a transaction, so the message is saved with the change it's about (such as
	//a gift card's code, which is kept nowhere else). Send it after the commit
	//with deliver(); if that never happens, the send_email job sends it.
	public static function queue($db, $to, $subject, $template, array $vars, array $settings, array $config){
		return self::mailer($db, $settings, $config)->queue((string)$to, self::subject($subject), $template, array_merge($vars, array('settings' => $settings)));
	}

	//Subjects can hold a product's, customer's and store's names, which together
	//can be longer than pooch_mail allows (it throws)
	private static function subject($subject){
		return PouchText::excerpt($subject, self::MAX_SUBJECT);
	}

	//How many times a message is tried before it's given up on
	public static function maxAttempts(array $config){
		return PoochMail\Settings::fromConfig($config)['max_attempts'];
	}

	//Tries a message that was given up on again. True when it was sent now.
	//False when it failed (the send_email job tries it again) or can't be sent again:
	//it was already sent, or its text is gone.
	public static function resend($db, $id, array $settings, array $config){
		return self::mailer($db, $settings, $config)->resend((int)$id);
	}

	//Tries to send messages saved with queue(). Never throws for a delivery problem.
	public static function deliver($db, array $ids, array $settings, array $config){
		$mailer = self::mailer($db, $settings, $config);
		foreach($ids as $id){
			$mailer->deliver((int)$id);
		}
	}
}
?>
