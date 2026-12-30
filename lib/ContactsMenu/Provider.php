<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\ContactsMenu;

use OCA\EmailValidationOrg\AppInfo\Application;
use OCA\EmailValidationOrg\Service\Access;
use OCP\Contacts\ContactsMenu\IActionFactory;
use OCP\Contacts\ContactsMenu\IEntry;
use OCP\Contacts\ContactsMenu\IProvider;
use OCP\Contacts\IManager;
use OCP\IURLGenerator;
use OCP\IUserSession;

/** "Check email" in Nextcloud's contacts menu: a link to our page with this contact. It checks nothing by itself. */
final class Provider implements IProvider {
	public function __construct(
		private IActionFactory $actions,
		private IURLGenerator $urls,
		private IManager $contacts,
		private IUserSession $session,
		private Access $access,
	) {
	}

	public function process(IEntry $entry): void {
		$uid = $entry->getProperty('UID');
		if (!is_string($uid) || $uid === '' || $entry->getProperty('isLocalSystemBook') === true || $entry->getEMailAddresses() === []
			|| !$this->access->allowed($this->session->getUser()?->getUID())) {
			return;
		}
		foreach ($this->contacts->getUserAddressBooks() as $book) {
			if ((string)$book->getKey() === (string)$entry->getProperty('addressbook-key')) {
				$url = $this->urls->linkToRouteAbsolute(Application::APP_ID . '.page.index') . '#contact=' . rawurlencode(base64_encode($uid . '~' . $book->getUri()));
				$icon = $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app-dark.svg'));
				$action = $this->actions->newLinkAction($icon, 'Check email', $url, Application::APP_ID);
				$action->setPriority(-1);
				$entry->addAction($action);
				return;
			}
		}
	}
}
