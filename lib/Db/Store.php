<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Db;

use OCA\EmailValidationOrg\Service\Policy;
use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Security\ICrypto;

/**
 * What the app remembers: answers under a keyed hash (never the address), the uploaded lists, the credits of a day, the
 * forms to check and the answers to look at (their numbers, never their text). Plain SQL that every database of
 * Nextcloud reads the same.
 */
class Store {
	public const TABLES = ['evorg_results', 'evorg_runs', 'evorg_spend', 'evorg_forms', 'evorg_answers'];

	/** Seconds in which a question that was asked is not asked a second time. */
	public const ASKED_S = 30;

	public function __construct(
		private IDBConnection $db,
		private ICrypto $crypto,
	) {
	}

	private function hash(#[\SensitiveParameter] string $address, string $note = ''): string {
		return hash_hmac('sha256', Policy::addressKey($address) . $note, bin2hex($this->crypto->calculateHMAC('email_validation_org')));
	}

	/** Runs an insert; false when the row is there already. */
	private function insert(string $sql, array $params): bool {
		try {
			$this->db->executeStatement($sql, $params);
			return true;
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return false;
			}
			throw $e;
		}
	}

	/** Runs many writes as one: all of them, or none. */
	public function together(\Closure $writes): void {
		$this->db->beginTransaction();
		try {
			$writes();
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** @return list<array<string, mixed>> */
	private function rows(string $sql, array $params): array {
		$result = $this->db->executeQuery($sql, $params);
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	// ---- answers ----

	/** @return array{status: string, action: ?string, reason: ?string, checked_at: int, old: bool}|null */
	public function answer(string $userId, #[\SensitiveParameter] string $address, int $now): ?array {
		return $this->answers($userId, [$address], $now)[$address] ?? null;
	}

	/**
	 * The kept answers of these addresses, by address as given. `old`: it can be another by now (Policy::ONE_DAY, after a
	 * day). It still is the answer; asking again is a choice of its own.
	 *
	 * @param list<string> $addresses
	 * @return array<string, array{status: string, action: ?string, reason: ?string, checked_at: int, old: bool}>
	 */
	public function answers(string $userId, #[\SensitiveParameter] array $addresses, int $now): array {
		$out = [];
		foreach (array_chunk($addresses, 500) as $some) {
			$hashes = [];
			foreach ($some as $address) {
				$hashes[$this->hash($address)][] = $address;
			}
			$marks = implode(',', array_fill(0, count($hashes), '?'));
			$sql = 'SELECT addr, status, action, reason, checked_at FROM *PREFIX*evorg_results WHERE user_id = ? AND addr IN (' . $marks . ')';
			foreach ($this->rows($sql, [$userId, ...array_map(strval(...), array_keys($hashes))]) as $row) {
				$at = (int)$row['checked_at'];
				if ($row['status'] === 'asked') {
					continue;
				}
				$old = in_array($row['reason'], Policy::ONE_DAY, true) && $at < $now - 86400;
				foreach ($hashes[$row['addr']] ?? [] as $address) {
					$out[$address] = ['status' => (string)$row['status'], 'action' => $row['action'], 'reason' => $row['reason'], 'checked_at' => $at, 'old' => $old];
				}
			}
		}
		return $out;
	}

	public function keep(string $userId, #[\SensitiveParameter] string $address, string $status, ?string $action, ?string $reason, int $at): void {
		$hash = $this->hash($address);
		$new = [$status, $action, $reason, $at];
		$update = 'UPDATE *PREFIX*evorg_results SET status = ?, action = ?, reason = ?, checked_at = ? WHERE user_id = ? AND addr = ?';
		if ($this->db->executeStatement($update, [...$new, $userId, $hash]) === 0
			&& !$this->insert('INSERT INTO *PREFIX*evorg_results (status, action, reason, checked_at, user_id, addr) VALUES (?, ?, ?, ?, ?, ?)', [...$new, $userId, $hash])) {
			$this->db->executeStatement($update, [...$new, $userId, $hash]);
		}
	}

	/** Notes that this question is being asked now; false when somebody asked it seconds ago. */
	public function ask(string $userId, #[\SensitiveParameter] string $address, int $now): bool {
		$hash = $this->hash($address, "\nasked");
		return $this->insert('INSERT INTO *PREFIX*evorg_results (user_id, addr, status, checked_at) VALUES (?, ?, ?, ?)', [$userId, $hash, 'asked', $now])
			|| $this->db->executeStatement('UPDATE *PREFIX*evorg_results SET checked_at = ? WHERE user_id = ? AND addr = ? AND checked_at < ?', [$now, $userId, $hash, $now - self::ASKED_S]) === 1;
	}

	public function asked(string $userId, #[\SensitiveParameter] string $address): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_results WHERE user_id = ? AND addr = ?', [$userId, $this->hash($address, "\nasked")]);
	}

	public function forgetAnswers(string $userId): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_results WHERE user_id = ?', [$userId]);
	}

	// ---- credits of a day ----

	/** Takes credits from a day's limit in one step; false when they do not fit any more. */
	public function spend(string $who, int $credits, int $limit, int $now): bool {
		$this->openDay($who, $now);
		return $this->take($who, $credits, $limit, $now);
	}

	private function openDay(string $who, int $now): void {
		$this->insert('INSERT INTO *PREFIX*evorg_spend (who, day, credits) VALUES (?, ?, 0)', [$who, gmdate('Y-m-d', $now)]);
	}

	private function take(string $who, int $credits, int $limit, int $now): bool {
		return $this->db->executeStatement(
			'UPDATE *PREFIX*evorg_spend SET credits = credits + ? WHERE who = ? AND day = ? AND credits <= ?',
			[$credits, $who, gmdate('Y-m-d', $now), $limit - $credits],
		) === 1;
	}

	/** Gives back what a request that was surely not charged had taken. */
	public function giveBack(string $who, int $credits, int $now): void {
		$this->db->executeStatement('UPDATE *PREFIX*evorg_spend SET credits = credits - ? WHERE who = ? AND day = ? AND credits >= ?', [$credits, $who, gmdate('Y-m-d', $now), $credits]);
	}

	public function forgetOldSpend(int $now): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_spend WHERE day < ?', [gmdate('Y-m-d', $now - 7 * 86400)]);
	}

	// ---- lists ----

	public function addRun(string $id, string $userId, string $kind, string $region, int $now): void {
		$this->insert(
			'INSERT INTO *PREFIX*evorg_runs (id, user_id, kind, region, state, credits, reserved, collected, created_at) VALUES (?, ?, ?, ?, ?, 0, 0, 0, ?)',
			[$id, $userId, $kind, $region, 'uploading', $now],
		);
	}

	/** @return array<string, mixed>|null */
	public function run(string $userId, string $id): ?array {
		return $this->rows('SELECT * FROM *PREFIX*evorg_runs WHERE user_id = ? AND id = ?', [$userId, $id])[0] ?? null;
	}

	/** @return list<array<string, mixed>> the newest first */
	public function runs(string $userId): array {
		return $this->rows('SELECT * FROM *PREFIX*evorg_runs WHERE user_id = ? ORDER BY created_at DESC, id', [$userId]);
	}

	public function updateRun(string $id, ?string $jobId, string $state, int $credits, ?string $error): void {
		$this->db->executeStatement('UPDATE *PREFIX*evorg_runs SET job_id = ?, state = ?, credits = ?, error = ? WHERE id = ?', [$jobId, $state, $credits, $error, $id]);
	}

	/**
	 * Marks a list as started and takes its credits from the day, once: both or neither, so a second Start waits for the
	 * first one and never goes past the limit. False when the credits do not fit.
	 */
	public function reserveRun(string $id, string $who, int $credits, int $limit, int $now): bool {
		$this->openDay($who, $now); // not inside: PostgreSQL gives up a transaction in which an insert was refused
		$fits = true;
		$this->together(function () use ($id, $who, $credits, $limit, $now, &$fits): void {
			$first = $this->db->executeStatement('UPDATE *PREFIX*evorg_runs SET reserved = 1 WHERE id = ? AND reserved = 0', [$id]) === 1;
			if ($first && !$this->take($who, $credits, $limit, $now)) {
				$this->db->executeStatement('UPDATE *PREFIX*evorg_runs SET reserved = 0 WHERE id = ?', [$id]);
				$fits = false;
			}
		});
		return $fits;
	}

	/** Undoes that after a refused start, once, and never for a list that another Start got going. */
	public function releaseRun(string $id, string $who, int $credits, int $now): void {
		$this->together(function () use ($id, $who, $credits, $now): void {
			if ($this->db->executeStatement('UPDATE *PREFIX*evorg_runs SET reserved = 0 WHERE id = ? AND reserved = 1 AND state = ?', [$id, 'ready']) === 1) {
				$this->giveBack($who, $credits, $now);
			}
		});
	}

	public function collectedRun(string $id): void {
		$this->db->executeStatement('UPDATE *PREFIX*evorg_runs SET collected = 1 WHERE id = ?', [$id]);
	}

	public function removeRun(string $userId, string $id): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_runs WHERE user_id = ? AND id = ?', [$userId, $id]);
	}

	// ---- forms ----

	/** @return array<string, mixed>|null */
	public function form(int $formId): ?array {
		return $this->rows('SELECT * FROM *PREFIX*evorg_forms WHERE form_id = ?', [$formId])[0] ?? null;
	}

	public function saveForm(int $formId, int $questionId, string $userId, int $dayLimit): void {
		$this->removeForm($formId);
		$this->insert('INSERT INTO *PREFIX*evorg_forms (form_id, question_id, user_id, day_limit) VALUES (?, ?, ?, ?)', [$formId, $questionId, $userId, $dayLimit]);
	}

	public function removeForm(int $formId): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_forms WHERE form_id = ?', [$formId]);
	}

	/** Notes an answer to check; false when it is noted already (an event that came twice). */
	public function addAnswer(int $answerId, int $formId, int $submissionId, int $now): bool {
		return $this->insert(
			'INSERT INTO *PREFIX*evorg_answers (answer_id, form_id, submission_id, state, tries, checked_at) VALUES (?, ?, ?, ?, 0, ?)',
			[$answerId, $formId, $submissionId, 'waiting', $now],
		);
	}

	/** Takes a waiting answer for one check; false when another run of the job has it. */
	public function takeAnswer(int $answerId): bool {
		return $this->db->executeStatement('UPDATE *PREFIX*evorg_answers SET state = ?, tries = tries + 1 WHERE answer_id = ? AND state = ?', ['checking', $answerId, 'waiting']) === 1;
	}

	public function setAnswer(int $answerId, string $state, ?string $status, ?string $action, ?string $reason, int $now): void {
		$this->db->executeStatement(
			'UPDATE *PREFIX*evorg_answers SET state = ?, status = ?, action = ?, reason = ?, checked_at = ? WHERE answer_id = ?',
			[$state, $status, $action, $reason, $now, $answerId],
		);
	}

	/** Puts an answer that ended without a clear result back in line; false when it did not. */
	public function againAnswer(int $formId, int $answerId, int $before): bool {
		return $this->db->executeStatement(
			'UPDATE *PREFIX*evorg_answers SET state = ?, status = NULL, action = NULL, reason = NULL, tries = 0 WHERE form_id = ? AND answer_id = ? AND (state = ? OR (state = ? AND status = ?) OR (state = ? AND checked_at < ?))',
			['waiting', $formId, $answerId, 'not_checked', 'done', 'unknown', 'checking', $before],
		) === 1;
	}

	/** @return array<string, mixed>|null */
	public function formAnswer(int $answerId): ?array {
		return $this->rows('SELECT * FROM *PREFIX*evorg_answers WHERE answer_id = ?', [$answerId])[0] ?? null;
	}

	/** @return list<array<string, mixed>> */
	public function formAnswers(int $formId): array {
		return $this->rows('SELECT * FROM *PREFIX*evorg_answers WHERE form_id = ? ORDER BY submission_id DESC, answer_id DESC', [$formId]);
	}

	public function removeAnswer(int $answerId): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_answers WHERE answer_id = ?', [$answerId]);
	}

	public function removeAnswers(int $formId): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_answers WHERE form_id = ?', [$formId]);
	}

	// ---- the end ----

	public function forgetUser(string $userId): void {
		foreach ($this->rows('SELECT form_id FROM *PREFIX*evorg_forms WHERE user_id = ?', [$userId]) as $row) {
			$this->removeAnswers((int)$row['form_id']);
		}
		foreach (['evorg_results', 'evorg_runs', 'evorg_forms'] as $table) {
			$this->db->executeStatement('DELETE FROM *PREFIX*' . $table . ' WHERE user_id = ?', [$userId]);
		}
		$this->db->executeStatement('DELETE FROM *PREFIX*evorg_spend WHERE who = ?', ['user:' . $userId]);
	}

	public function clear(): void {
		foreach (self::TABLES as $table) {
			$this->db->executeStatement('DELETE FROM *PREFIX*' . $table);
		}
	}
}
