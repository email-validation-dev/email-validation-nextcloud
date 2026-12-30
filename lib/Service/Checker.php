<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCA\EmailValidationOrg\Api\ApiException;
use OCA\EmailValidationOrg\Api\Client;
use OCA\EmailValidationOrg\Db\Store;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * One address, one answer: the kept one, or one check. A check is sent once and never repeated by itself: a request
 * without an answer may have cost a credit, so it is reported as not checked, never as valid or invalid.
 */
class Checker {
	public function __construct(
		private Client $client,
		private Store $store,
		private Settings $settings,
		private ITimeFactory $time,
		private LoggerInterface $log,
	) {
	}

	/**
	 * @param ?int $formId a check for this form counts towards the form's own limit too, never instead of the person's
	 * @return array{status: ?string, action: ?string, reason: ?string, checked_at: ?int, kept: bool, flagged: bool, suggestion: ?string, error: ?string, later: ?int}
	 */
	public function check(string $userId, #[\SensitiveParameter] string $email, ?int $formId = null, int $formLimit = 0): array {
		$email = trim($email);
		if (!Policy::looksLikeAddress($email)) {
			return $this->failed('not_an_address');
		}
		$now = $this->time->getTime();
		$kept = $this->store->answer($userId, $email, $now);
		if ($kept !== null && !$kept['old']) {
			return $this->answered($kept, true, null);
		}
		if ($this->settings->apiKey() === '') {
			return $this->failed('missing_key');
		}
		if (!$this->store->ask($userId, $email, $now)) {
			return $this->failed('asked_just_now', Store::ASKED_S);
		}
		$limits = ($formId === null ? [] : ['form:' . $formId => $formLimit]) + ['user:' . $userId => $this->settings->dayLimit()];
		if (!$this->spend($limits, $now)) {
			$this->store->asked($userId, $email);
			return $this->failed('day_limit');
		}
		try {
			$answer = $this->client->validate($email);
		} catch (ApiException $e) {
			$this->log->warning('Email Validation: a check failed: ' . $e->summary(), ['app' => 'email_validation_org']);
			if (!$e->unclear()) {
				$this->giveBack(array_keys($limits), $now);
				$this->store->asked($userId, $email);
			}
			return $this->failed($e->errorCode, $e->later() ? max(30, $e->retryAfter ?? 60) : null);
		}
		$result = self::read($answer);
		if ($result === null) {
			$this->store->asked($userId, $email);
			return $this->failed('unexpected_response');
		}
		$now = $this->time->getTime();
		if ($result['status'] !== 'unknown') {
			$this->store->keep($userId, $email, $result['status'], $result['action'], $result['reason'], $now);
		} else {
			$this->giveBack(array_keys($limits), $now); // free
		}
		$this->store->asked($userId, $email);
		$suggestion = $answer['did_you_mean'] ?? null;
		return $this->answered($result + ['checked_at' => $now], false, is_string($suggestion) && Policy::looksLikeAddress($suggestion) ? $suggestion : null);
	}

	/**
	 * Takes one credit from each limit of the day, or from none.
	 *
	 * @param array<string, int> $limits
	 */
	private function spend(array $limits, int $now): bool {
		$taken = [];
		foreach ($limits as $who => $limit) {
			if (!$this->store->spend($who, 1, $limit, $now)) {
				$this->giveBack($taken, $now);
				return false;
			}
			$taken[] = $who;
		}
		return true;
	}

	/** @param list<string> $from */
	private function giveBack(array $from, int $now): void {
		foreach ($from as $who) {
			$this->store->giveBack($who, 1, $now);
		}
	}

	/**
	 * The parts of an answer the app uses; null for a status we do not know. An action we do not know is left out.
	 *
	 * @param array<string, mixed> $answer
	 * @return array{status: string, action: ?string, reason: ?string}|null
	 */
	public static function read(array $answer): ?array {
		if (!in_array($answer['status'] ?? null, Policy::STATUSES, true)) {
			return null;
		}
		$reason = $answer['reason'] ?? null;
		return [
			'status' => $answer['status'],
			'action' => in_array($answer['action'] ?? null, Policy::ACTIONS, true) ? $answer['action'] : null,
			'reason' => is_string($reason) && preg_match('/\A[a-z_]{1,64}\z/', $reason) === 1 ? $reason : null,
		];
	}

	/** @param array{status: string, action: ?string, reason: ?string, checked_at: int} $answer */
	private function answered(array $answer, bool $kept, ?string $suggestion): array {
		return $answer + [
			'kept' => $kept,
			'flagged' => Policy::flagged($answer['status'], $answer['action'], $this->settings->stopOnRemove()),
			'suggestion' => $suggestion,
			'error' => null,
			'later' => null,
		];
	}

	private function failed(string $error, ?int $later = null): array {
		return ['status' => null, 'action' => null, 'reason' => null, 'checked_at' => null, 'kept' => false, 'flagged' => false, 'suggestion' => null, 'error' => $error, 'later' => $later];
	}
}
