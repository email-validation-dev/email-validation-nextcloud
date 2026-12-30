<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Migration;

use OCA\EmailValidationOrg\Service\Settings;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/** A new installation starts with "Stop on remove" on; one that has settings of ours keeps them. */
final class FirstSettings implements IRepairStep {
	public function __construct(
		private Settings $settings,
	) {
	}

	public function getName(): string {
		return 'First settings of Email Validation';
	}

	public function run(IOutput $output): void {
		$this->settings->first();
	}
}
