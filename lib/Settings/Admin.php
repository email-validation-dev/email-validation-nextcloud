<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Settings;

use OCA\EmailValidationOrg\AppInfo\Application;
use OCA\EmailValidationOrg\Service\Settings;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;
use OCP\Util;

final class Admin implements ISettings {
	public function __construct(
		private Settings $settings,
		private IGroupManager $groups,
		private IURLGenerator $urls,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'admin');
		Util::addStyle(Application::APP_ID, 'style');
		return new TemplateResponse(Application::APP_ID, 'admin', [
			'url' => $this->urls->linkToRoute(Application::APP_ID . '.admin.save'),
			'hasKey' => $this->settings->apiKey() !== '',
			'region' => $this->settings->region(),
			'stopOnRemove' => $this->settings->stopOnRemove(),
			'group' => $this->settings->group(),
			'groups' => array_values(array_map(static fn ($group): array => ['id' => $group->getGID(), 'name' => $group->getDisplayName()], $this->groups->search(''))),
			'dayLimit' => $this->settings->dayLimit(),
			'buttons' => $this->settings->buttons(),
		], '');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 50;
	}
}
