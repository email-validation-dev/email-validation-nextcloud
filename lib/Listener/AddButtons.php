<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Listener;

use OCA\EmailValidationOrg\AppInfo\Application;
use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\Settings;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Util;

/**
 * Adds our script to the pages of Mail and Contacts, for people who may use the app. Neither app has a place for others
 * in its message window or contact view, so the scripts add their button to the page.
 *
 * @template-implements IEventListener<BeforeTemplateRenderedEvent>
 */
final class AddButtons implements IEventListener {
	private const SCRIPTS = ['mail' => 'mail', 'contacts' => 'contact'];

	public function __construct(
		private IUserSession $session,
		private Access $access,
		private Settings $settings,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof BeforeTemplateRenderedEvent || !$event->isLoggedIn()) {
			return;
		}
		$script = self::SCRIPTS[$event->getResponse()->getApp()] ?? null;
		if ($script === null || !$this->settings->buttons() || !$this->access->allowed($this->session->getUser()?->getUID())) {
			return;
		}
		Util::addScript(Application::APP_ID, $script);
		Util::addStyle(Application::APP_ID, 'style');
	}
}
