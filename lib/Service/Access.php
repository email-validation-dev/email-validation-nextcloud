<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCP\IGroupManager;

/** Who may spend credits: administrators, and the members of the group the administrator chose. */
class Access {
	public function __construct(
		private Settings $settings,
		private IGroupManager $groups,
	) {
	}

	public function allowed(?string $userId): bool {
		if ($userId === null || $userId === '') {
			return false;
		}
		$group = $this->settings->group();
		return $this->groups->isAdmin($userId) || ($group !== '' && $this->groups->isInGroup($userId, $group));
	}
}
