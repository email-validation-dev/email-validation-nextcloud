<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\Api\ApiException;
use OCA\EmailValidationOrg\Api\Client;
use OCA\EmailValidationOrg\AppInfo\Application;
use OCA\EmailValidationOrg\Db\Store;
use OCA\EmailValidationOrg\Service\Settings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IRequest;

/** The settings page. No attribute lets anybody but an administrator in. */
final class AdminController extends Controller {
	public function __construct(
		IRequest $request,
		private Settings $settings,
		private Client $client,
		private IGroupManager $groups,
		private Store $store,
		private ITimeFactory $time,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** `apiKey`: null keeps the saved key, '' deletes it. */
	#[PasswordConfirmationRequired]
	public function save(string $region, bool $stopOnRemove, string $group, int $dayLimit, bool $buttons, #[\SensitiveParameter] ?string $apiKey = null): JSONResponse {
		$apiKey = $apiKey === null ? null : trim($apiKey);
		$wrong = match (true) {
			!isset(Settings::HOSTS[$region]) => 'bad_region',
			$group !== '' && !$this->groups->groupExists($group) => 'bad_group',
			$dayLimit < 0 || $dayLimit > 10_000_000 => 'bad_limit',
			$apiKey !== null && $apiKey !== '' && preg_match('/\A[!-~]{12,200}\z/', $apiKey) !== 1 => 'bad_key',
			default => null,
		};
		if ($wrong !== null) {
			return new JSONResponse(['error' => $wrong], Http::STATUS_BAD_REQUEST);
		}
		if ($apiKey !== null) {
			$this->settings->setApiKey($apiKey);
		}
		$this->settings->save($region, $stopOnRemove, $group, $dayLimit, $buttons);
		$this->store->forgetOldSpend($this->time->getTime());
		return new JSONResponse(['ok' => true, 'hasKey' => $this->settings->apiKey() !== '']);
	}

	/** Asks for the credits left: free, and it says whether the key works. */
	public function test(): JSONResponse {
		try {
			return new JSONResponse(['balance' => $this->client->balance($this->settings->region())]);
		} catch (ApiException $e) {
			return new JSONResponse(['error' => $e->errorCode, 'request_id' => $e->requestId], Http::STATUS_BAD_GATEWAY);
		}
	}
}
