<?php
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

//Outgoing email. Every message is saved in email_messages and sent at once; a
//message that fails is retried by the send_email job. Without MAIL_DSN, messages
//are written to storage/mail/ in development (so you can read them) and kept
//unsent in production.
final class PouchMail{
	//Tests can swap in their own transport
	public static $transport = null;

	public static function isConfigured(array $config){
		if((string)($config['mail_from'] ?? '') === ''){
			return false;
		}
		return self::$transport !== null || (string)($config['mail_dsn'] ?? '') !== '';
	}

	//Renders views/emails/{template}.text.php and .html.php with $vars, saves the
	//message and tries to send it. Never throws for a delivery problem.
	public static function send($db, $to, $subject, $template, array $vars, array $settings, array $config){
		list($text, $html) = self::render($template, array_merge($vars, array('settings' => $settings, 'subject' => $subject)));
		$id = $db->insert('email_messages', array(
			'to_email' => $to,
			'subject' => $subject,
			'body_text' => $text,
			'body_html' => $html,
			'status' => 'pending',
			'created_at' => date('Y-m-d H:i:s'),
		));
		$db->where('id', $id);
		self::deliver($db, $db->getOne('email_messages'), $settings, $config);
		return $id;
	}

	public static function render($template, array $vars){
		if(!PouchText::isSlug(str_replace('_', '-', $template))){
			throw new InvalidArgumentException('Pouch: invalid email template name.');
		}
		$render = function($file, array $extra = array()) use ($vars){
			extract(array_merge($vars, $extra));
			ob_start();
			include $file;
			return ob_get_clean();
		};
		$dir = ROOT.'/views/emails/';
		//Plain text: drop trailing spaces (templates keep a space after each closing tag so PHP
		//doesn't swallow the line break) and squeeze runs of blank lines
		$text = $render($dir.$template.'.text.php');
		$text = preg_replace('/[ \t]+$/m', '', $text);
		$text = preg_replace("/\n{3,}/", "\n\n", $text);
		$body = $render($dir.$template.'.html.php');
		$html = $render($dir.'_layout.html.php', array('body' => $body));
		return array(trim($text)."\n", $html);
	}

	//Sends one saved message and records the result. Returns true when it was sent.
	public static function deliver($db, array $message, array $settings, array $config){
		$attempts = (int)$message['attempts'] + 1;
		try{
			if(!self::isConfigured($config)){
				if(($config['env'] ?? 'dev') === 'dev'){
					self::writeToFile($message);
					self::mark($db, $message['id'], 'sent', $attempts, null);
					return true;
				}
				self::mark($db, $message['id'], 'pending', (int)$message['attempts'], 'Email isn\'t set up. Set MAIL_DSN and MAIL_FROM.');
				return false;
			}
			$from_name = $settings['store_name'] !== '' ? $settings['store_name'] : 'Pouch';
			$email = (new Email())
				->from(new Address($config['mail_from'], $from_name))
				->to($message['to_email'])
				->subject($message['subject'])
				->text($message['body_text']);
			if($message['body_html'] !== null){
				$email->html($message['body_html']);
			}
			if(($settings['contact_email'] ?? '') !== ''){
				$email->replyTo($settings['contact_email']);
			}
			$transport = self::$transport ?? Transport::fromDsn($config['mail_dsn']);
			(new Mailer($transport))->send($email);
			self::mark($db, $message['id'], 'sent', $attempts, null);
			return true;
		}catch(Throwable $e){
			error_log('Pouch: email '.$message['id'].' to '.$message['to_email'].' failed: '.$e->getMessage());
			self::mark($db, $message['id'], 'failed', $attempts, substr($e->getMessage(), 0, 2000));
			return false;
		}
	}

	//Retries unsent messages (up to 5 attempts each). Returns array(sent, failed).
	public static function retry($db, array $settings, array $config){
		$db->where('status', array('pending', 'failed'), 'IN');
		$db->where('attempts', 5, '<');
		$db->orderBy('id', 'asc');
		$sent = 0;
		$failed = 0;
		foreach($db->get('email_messages', 100) as $message){
			self::deliver($db, $message, $settings, $config) ? $sent++ : $failed++;
		}
		return array($sent, $failed);
	}

	private static function mark($db, $id, $status, $attempts, $error){
		$db->where('id', $id);
		$db->update('email_messages', array(
			'status' => $status,
			'attempts' => $attempts,
			'last_error' => $error,
			'sent_at' => $status === 'sent' ? date('Y-m-d H:i:s') : null,
		));
	}

	//Development without SMTP: save the message where you can open it
	private static function writeToFile(array $message){
		$dir = ROOT.'/storage/mail';
		if(!is_dir($dir) && !mkdir($dir, 0755, true)){
			throw new RuntimeException('Could not create '.$dir);
		}
		$name = date('Ymd-His').'-'.(int)$message['id'].'.txt';
		file_put_contents($dir.'/'.$name, 'To: '.$message['to_email']."\nSubject: ".$message['subject']."\n\n".$message['body_text']);
		if($message['body_html'] !== null){
			file_put_contents($dir.'/'.substr($name, 0, -4).'.html', $message['body_html']);
		}
	}
}
?>
