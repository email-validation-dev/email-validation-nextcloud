<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\Db\Store;
use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\Checker;
use OCA\EmailValidationOrg\Service\Policy;
use OCA\EmailValidationOrg\Service\Settings;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

final class CheckController extends Answers {
	/** Addresses one request may look up; one check at a time is the page's part. */
	private const MAX_KNOWN = 200;

	public function __construct(
		IRequest $request,
		Access $access,
		?string $userId,
		private Checker $checker,
		private Settings $settings,
		private Store $store,
		private ITimeFactory $time,
	) {
		parent::__construct($request, $access, $userId);
	}

	/**
	 * `email`: checks one address (at most one credit; none when its answer is kept). `known`: only looks which of these
	 * have a kept answer, so that a button can say what it will cost at most.
	 *
	 * @param list<string> $known
	 */
	#[NoAdminRequired]
	public function check(string $email = '', array $known = []): Response {
		return $this->answer(function (string $userId) use ($email, $known): array {
			if ($known === []) {
				return $this->checker->check($userId, $email);
			}
			$ask = array_slice(array_values(array_filter($known, static fn ($a): bool => is_string($a) && Policy::looksLikeAddress($a))), 0, self::MAX_KNOWN);
			$answers = $this->store->answers($userId, $ask, $this->time->getTime());
			$stop = $this->settings->stopOnRemove();
			return ['answers' => array_map(static fn (string $a): array => ['email' => $a, 'answer' => isset($answers[$a])
				? $answers[$a] + ['flagged' => Policy::flagged($answers[$a]['status'], $answers[$a]['action'], $stop)]
				: null], $ask)];
		});
	}

	/** Forgets the person's kept answers. The same addresses are then checked, and paid, again. */
	#[NoAdminRequired]
	public function forget(): Response {
		return $this->answer(function (string $userId): array {
			$this->store->forgetAnswers($userId);
			return ['ok' => true];
		});
	}
}
