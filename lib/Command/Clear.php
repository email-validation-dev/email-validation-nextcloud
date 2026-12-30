<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Command;

use OCA\EmailValidationOrg\Db\Store;
use OCA\EmailValidationOrg\Service\Settings;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Takes away what the app stored, before it is removed. Not an uninstall step: Nextcloud runs those also when an app is
 * only switched off, and that must keep the settings.
 */
final class Clear extends Command {
	public function __construct(
		private Store $store,
		private Settings $settings,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('email_validation_org:clear')
			->setDescription('Deletes the API key, the settings and everything the app has stored')
			->addOption('yes', null, InputOption::VALUE_NONE, 'Do it');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		if (!$input->getOption('yes')) {
			$output->writeln('This deletes the API key, the settings, the kept results and the lists. Run it again with --yes.');
			return 1;
		}
		$this->settings->clear();
		$this->store->clear();
		$output->writeln('Deleted.');
		return 0;
	}
}
