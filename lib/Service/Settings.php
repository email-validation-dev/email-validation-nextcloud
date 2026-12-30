<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCA\EmailValidationOrg\AppInfo\Application;
use OCP\IAppConfig;

/** What an administrator sets. The key is stored as a sensitive value: Nextcloud encrypts it and hides it in lists. */
class Settings {
	/** The two APIs. With `eu`, addresses are checked in the EU and the results are stored there. */
	public const HOSTS = [
		'us' => 'https://api.email-validation.org',
		'eu' => 'https://api-eu.email-validation.org',
	];
	public const KEYS = ['api_key', 'region', 'stop_on_remove', 'group', 'day_limit', 'buttons'];
	public const DEFAULT_DAY_LIMIT = 1000;

	public function __construct(
		private IAppConfig $config,
	) {
	}

	public function apiKey(): string {
		return $this->config->getValueString(Application::APP_ID, 'api_key');
	}

	/** `us` or `eu`; '' when something else stands there (`occ` can set it): then nothing is sent. */
	public function region(): string {
		return self::evRegion($this->config->getValueString(Application::APP_ID, 'region', 'us'));
	}

	/**
	 * The region a setting names. Not set is `us`; `us` and `eu` count in any case, with spaces around. '' for any other
	 * value, a blank one too: then nothing is checked.
	 */
	public static function evRegion(mixed $value): string {
		if ($value === null) {
			return 'us';
		}
		$named = is_string($value) ? strtolower(trim($value)) : '';
		return in_array($named, ['us', 'eu'], true) ? $named : '';
	}

	/** Absent means off (docs: an update alone changes nobody's results); a first install writes it as on. */
	public function stopOnRemove(): bool {
		return $this->config->getValueString(Application::APP_ID, 'stop_on_remove') === 'yes';
	}

	/** The group that may use the app besides administrators; '' = administrators only. */
	public function group(): string {
		return $this->config->getValueString(Application::APP_ID, 'group');
	}

	/** Credits one person can use in a day, the checks of the person's forms included. */
	public function dayLimit(): int {
		return max(0, $this->config->getValueInt(Application::APP_ID, 'day_limit', self::DEFAULT_DAY_LIMIT));
	}

	/** Whether Mail and Contacts show our button. */
	public function buttons(): bool {
		return $this->config->getValueString(Application::APP_ID, 'buttons', 'yes') === 'yes';
	}

	public function setApiKey(#[\SensitiveParameter] string $key): void {
		if ($key === '') {
			$this->config->deleteKey(Application::APP_ID, 'api_key');
			return;
		}
		$this->config->setValueString(Application::APP_ID, 'api_key', $key, sensitive: true);
	}

	public function save(string $region, bool $stopOnRemove, string $group, int $dayLimit, bool $buttons): void {
		$this->config->setValueString(Application::APP_ID, 'region', $region);
		$this->config->setValueString(Application::APP_ID, 'stop_on_remove', $stopOnRemove ? 'yes' : 'no');
		$this->config->setValueString(Application::APP_ID, 'group', $group);
		$this->config->setValueInt(Application::APP_ID, 'day_limit', $dayLimit);
		$this->config->setValueString(Application::APP_ID, 'buttons', $buttons ? 'yes' : 'no');
	}

	/** A first install, with no settings of ours yet. */
	public function first(): void {
		foreach (self::KEYS as $key) {
			if ($this->config->hasKey(Application::APP_ID, $key, null)) {
				return;
			}
		}
		$this->config->setValueString(Application::APP_ID, 'stop_on_remove', 'yes');
	}

	public function clear(): void {
		foreach (self::KEYS as $key) {
			$this->config->deleteKey(Application::APP_ID, $key);
		}
	}
}
