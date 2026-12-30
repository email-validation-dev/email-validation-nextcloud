<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\AppInfo\Application;
use OCA\EmailValidationOrg\Service\FormsApp;
use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\Settings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

final class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private Access $access,
		private Settings $settings,
		private FormsApp $forms,
		private IURLGenerator $urls,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$allowed = $this->access->allowed($this->userId);
		if ($allowed) {
			Util::addScript(Application::APP_ID, 'main');
		}
		Util::addStyle(Application::APP_ID, 'style');
		return new TemplateResponse(Application::APP_ID, 'main', [
			'allowed' => $allowed,
			'ready' => $this->settings->apiKey() !== '',
			'region' => $this->settings->region(),
			'forms' => $this->forms->present(),
			'base' => rtrim($this->urls->linkToRoute(Application::APP_ID . '.page.index'), '/'),
			'dav' => Util::linkToRemote('dav') . 'addressbooks/users/' . rawurlencode((string)$this->userId) . '/',
			'formsUrl' => $this->urls->linkTo('', 'index.php') . '/apps/forms/',
		]);
	}
}
