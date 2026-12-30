<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\BackgroundJob;

use OCA\EmailValidationOrg\Service\FormChecks;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/** Checks the email answer of one response. The job holds two numbers, never the address. */
final class CheckAnswer extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private FormChecks $checks,
	) {
		parent::__construct($time);
	}

	/** @param array{form: int, submission: int} $argument */
	protected function run($argument): void {
		$this->checks->check((int)$argument['form'], (int)$argument['submission']);
	}
}
