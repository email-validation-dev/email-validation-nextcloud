<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Listener;

use OCA\EmailValidationOrg\Service\FormChecks;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Forms says that a response came in (OCA\Forms\Events\FormSubmittedEvent). Only the two numbers are read; a failure
 * here never reaches the person who answers.
 *
 * @template-implements IEventListener<Event>
 */
final class FormAnswered implements IEventListener {
	public function __construct(
		private FormChecks $checks,
		private LoggerInterface $log,
	) {
	}

	public function handle(Event $event): void {
		if (!method_exists($event, 'getWebhookSerializable')) {
			return;
		}
		try {
			$data = $event->getWebhookSerializable();
			$form = (int)($data['form']['id'] ?? 0);
			$submission = (int)($data['submission']['id'] ?? 0);
			if ($form > 0 && $submission > 0) {
				$this->checks->answered($form, $submission);
			}
		} catch (\Throwable $e) {
			$this->log->error('Email Validation: a form response could not be noted: ' . get_class($e), ['app' => 'email_validation_org']);
		}
	}
}
