<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCA\EmailValidationOrg\BackgroundJob\CheckAnswer;
use OCA\EmailValidationOrg\Db\Store;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;

/**
 * One email question of a form, checked after each response in a background job, so the person who answers never waits.
 * The service gets the address and nothing else of the response. What is kept: the numbers of the answer and the result.
 */
class FormChecks {
	public const MAX_TRIES = 5;
	/** A check that has not ended after this was cut off. */
	public const CUT_OFF_S = 900;

	public function __construct(
		private Store $store,
		private FormsApp $forms,
		private Checker $checker,
		private Access $access,
		private Settings $settings,
		private IJobList $jobs,
		private ITimeFactory $time,
	) {
	}

	/** @return list<array<string, mixed>> the person's forms with an email question, and what is set for each */
	public function overview(string $userId): array {
		$out = [];
		foreach ($this->forms->owned($userId) as $form) {
			$questions = $this->forms->emailQuestions($form['id']);
			$set = $this->store->form($form['id']);
			if ($questions !== [] || $set !== null) {
				$out[] = $form + [
					'questions' => $questions,
					'question' => $set === null || $set['user_id'] !== $userId ? null : (int)$set['question_id'],
					'day_limit' => $set === null ? null : (int)$set['day_limit'],
				];
			}
		}
		return $out;
	}

	private function mine(string $userId, int $formId): void {
		if (!$this->forms->owns($userId, $formId)) {
			throw new Refused('not_found');
		}
	}

	public function save(string $userId, int $formId, int $questionId, int $dayLimit): void {
		$this->mine($userId, $formId);
		if (!in_array($questionId, array_column($this->forms->emailQuestions($formId), 'id'), true)) {
			throw new Refused('no_email_question');
		}
		if ($dayLimit < 1 || $dayLimit > 100000) {
			throw new Refused('bad_limit');
		}
		$this->store->saveForm($formId, $questionId, $userId, $dayLimit);
	}

	public function remove(string $userId, int $formId): void {
		$this->mine($userId, $formId);
		$this->store->removeForm($formId);
		$this->store->removeAnswers($formId);
	}

	/** A response came in, or was changed. */
	public function answered(int $formId, int $submissionId): void {
		if ($this->store->form($formId) !== null) {
			$this->jobs->add(CheckAnswer::class, ['form' => $formId, 'submission' => $submissionId]);
		}
	}

	/** The background job: every answer to the question in this response, each at most once. */
	public function check(int $formId, int $submissionId): void {
		$set = $this->store->form($formId);
		$owner = $set['user_id'] ?? '';
		// the person who agreed to the cost must still own the form and still be allowed to spend
		if ($set === null || !$this->forms->present() || !$this->access->allowed($owner) || !$this->forms->owns($owner, $formId)) {
			return;
		}
		$again = null;
		foreach ($this->forms->answers($submissionId, (int)$set['question_id']) as $answerId => $email) {
			$now = $this->time->getTime();
			$this->store->addAnswer($answerId, $formId, $submissionId, $now);
			if (trim($email) === '') {
				$this->store->removeAnswer($answerId);
				continue;
			}
			if (!$this->store->takeAnswer($answerId)) {
				continue;
			}
			$result = $this->checker->check($owner, $email, $formId, (int)$set['day_limit']);
			$tries = (int)($this->store->formAnswer($answerId)['tries'] ?? self::MAX_TRIES);
			if ($result['error'] === null) {
				$this->store->setAnswer($answerId, 'done', $result['status'], $result['action'], $result['reason'], $this->time->getTime());
			} elseif ($result['later'] !== null && $tries < self::MAX_TRIES) {
				$this->store->setAnswer($answerId, 'waiting', null, null, $result['error'], $this->time->getTime());
				$again = max($again ?? 0, $result['later'] * 2 ** ($tries - 1));
			} else {
				$this->store->setAnswer($answerId, 'not_checked', null, null, $result['error'], $this->time->getTime());
			}
		}
		if ($again !== null) {
			$this->jobs->scheduleAfter(CheckAnswer::class, $this->time->getTime() + min(86400, $again), ['form' => $formId, 'submission' => $submissionId]);
		}
	}

	/** The answers to look at: everything but a clear "send". Numbers and results only, for the person whose form it is. */
	public function unresolved(string $userId, int $formId): array {
		$this->mine($userId, $formId);
		$set = $this->store->form($formId);
		if ($set === null || $set['user_id'] !== $userId) {
			throw new Refused('not_found');
		}
		$there = array_flip($this->forms->answerIds((int)$set['question_id']));
		$cutOff = $this->time->getTime() - self::CUT_OFF_S;
		$out = [];
		foreach ($this->store->formAnswers($formId) as $row) {
			$id = (int)$row['answer_id'];
			if (!isset($there[$id])) {
				$this->store->removeAnswer($id); // deleted in Forms, or replaced by a changed response
				continue;
			}
			$state = $row['state'] === 'checking' && (int)$row['checked_at'] < $cutOff ? 'not_checked' : $row['state'];
			$flagged = $state === 'done' && Policy::flagged((string)$row['status'], $row['action'], $this->settings->stopOnRemove());
			if ($state === 'done' && !$flagged && $row['status'] !== 'unknown') {
				continue;
			}
			$out[] = [
				'answer' => $id,
				'response' => (int)$row['submission_id'],
				'state' => $state,
				'status' => $row['status'],
				'action' => $row['action'],
				'reason' => $row['reason'],
				'checked_at' => (int)$row['checked_at'],
				'again' => $state === 'not_checked' || ($state === 'done' && $row['status'] === 'unknown'),
			];
		}
		return $out;
	}

	/** One more check, asked for by the person whose form it is, of an answer that ended without a clear result. */
	public function again(string $userId, int $formId, int $answerId): void {
		$this->mine($userId, $formId);
		$row = $this->store->formAnswer($answerId);
		if ($row === null || !$this->store->againAnswer($formId, $answerId, $this->time->getTime() - self::CUT_OFF_S)) {
			throw new Refused('not_found');
		}
		$this->jobs->add(CheckAnswer::class, ['form' => $formId, 'submission' => (int)$row['submission_id']]);
	}
}
