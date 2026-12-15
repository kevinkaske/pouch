<?php
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

//Keeps sent messages in memory, or fails every send
final class MemoryTransport extends AbstractTransport{
	public array $sent = array();
	public bool $fail = false;

	protected function doSend(SentMessage $message): void{
		if($this->fail){
			throw new RuntimeException('SMTP server unavailable');
		}
		$this->sent[] = $message->getOriginalMessage();
	}

	public function __toString(): string{
		return 'memory://';
	}
}
