<?php
//Outgoing email, sent by kevinkaske/pooch_mail (PoochMail\Mailer): every message
//is saved in email_messages and sent at once, and one that fails is retried by
//the send_email job. Without MAIL_DSN, messages are written to storage/mail/ in
//development and kept unsent in production. This only adds the store's name
//and contact email as the sender's name and reply-to address.
final class PouchMail{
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

	//Renders views/emails/{template}.text.php and .html.php (in _layout.html.php)
	//with $vars and the store's settings, saves the message and tries to send it.
	//Never throws for a delivery problem. Returns the message's id.
	public static function send($db, $to, $subject, $template, array $vars, array $settings, array $config){
		return self::mailer($db, $settings, $config)->send($to, $subject, $template, array_merge($vars, array('settings' => $settings)));
	}

	//Renders and saves a message like send(), without sending it: for use inside
	//a transaction, so the message is saved with the change it's about (such as
	//a gift card's code, which is kept nowhere else). Send it after the commit
	//with deliver(); if that never happens, the send_email job sends it.
	public static function queue($db, $to, $subject, $template, array $vars, array $settings, array $config){
		$to = trim((string)$to);
		if(filter_var($to, FILTER_VALIDATE_EMAIL) === false){
			throw new InvalidArgumentException('Not an email address: '.$to);
		}
		$subject = trim(preg_replace('/[\r\n\t]+/', ' ', (string)$subject));
		list($text, $html) = self::mailer($db, $settings, $config)->render($template, array_merge($vars, array('settings' => $settings, 'subject' => $subject)));
		$id = $db->insert('email_messages', array(
			'to_email' => $to,
			'subject' => $subject,
			'body_text' => $text,
			'body_html' => $html,
			'status' => 'pending',
			'attempts' => 0,
			'created_at' => date('Y-m-d H:i:s'),
		));
		if(!$id){
			throw new RuntimeException('Could not save the email: '.$db->getLastError());
		}
		return (int)$id;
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
