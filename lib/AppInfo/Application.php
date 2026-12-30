<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\AppInfo;

use OCA\EmailValidationOrg\Listener\AddButtons;
use OCA\EmailValidationOrg\Listener\FormAnswered;
use OCA\EmailValidationOrg\Listener\UserGone;
use OCA\EmailValidationOrg\Service\Access;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\User\Events\UserDeletedEvent;

final class Application extends App implements IBootstrap {
	public const APP_ID = 'email_validation_org';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, AddButtons::class);
		$context->registerEventListener(UserDeletedEvent::class, UserGone::class);
		// by name: the Forms app may not be installed
		$context->registerEventListener('OCA\\Forms\\Events\\FormSubmittedEvent', FormAnswered::class);
	}

	public function boot(IBootContext $context): void {
		$context->injectFn(static function (
			INavigationManager $navigation,
			IURLGenerator $urls,
			IUserSession $session,
			Access $access,
		): void {
			$user = $session->getUser();
			if ($user === null || !$access->allowed($user->getUID())) {
				return;
			}
			$navigation->add(static fn (): array => [
				'id' => self::APP_ID,
				'order' => 78,
				'href' => $urls->linkToRoute(self::APP_ID . '.page.index'),
				'icon' => $urls->imagePath(self::APP_ID, 'app.svg'),
				'name' => 'Email Validation',
			]);
		});
	}
}
