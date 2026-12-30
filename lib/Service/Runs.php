<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCA\EmailValidationOrg\Api\ApiException;
use OCA\EmailValidationOrg\Api\Client;
use OCA\EmailValidationOrg\Db\Store;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\ISecureRandom;

/**
 * Lists: from the chosen address books, or a CSV file. A list is uploaded so that it waits: the API reads it and says
 * how many addresses need a check, and only the person's Start spends credits. A list stays in the region it was
 * uploaded to. The API keeps working when the page or this server goes away, so a list is never paid twice.
 */
class Runs {
	public const MAX_ADDRESSES = 20000;
	public const MAX_CSV_BYTES = 20_000_000;
	private const RUNNING = ['queued', 'running', 'cancelling', 'finalizing', 'completed'];
	/** Ended without results: nothing to collect, and it cannot start any more. */
	private const OVER = ['failed', 'cancelled', 'expired'];

	public function __construct(
		private Client $client,
		private Store $store,
		private Settings $settings,
		private ContactBooks $books,
		private ITimeFactory $time,
		private ISecureRandom $random,
	) {
	}

	/**
	 * The addresses of the chosen books that have no answer yet; or, with `$again`, those whose answer is old
	 * (Store::answers()). The two are never one list: the second is paid a second time.
	 *
	 * @param list<string> $keys
	 * @return list<string>
	 */
	public function open(string $userId, array $keys, bool $again = false): array {
		$all = [];
		foreach ($this->books->cards($keys) as $card) {
			foreach ($card['emails'] as $email) {
				$all[Policy::addressKey($email)] ??= $email;
			}
		}
		$all = array_values($all);
		$known = $this->store->answers($userId, $all, $this->time->getTime());
		return array_values(array_filter($all, static fn (string $email): bool => $again ? $known[$email]['old'] ?? false : !isset($known[$email])));
	}

	/**
	 * One list of contacts at a time: another could hold the same addresses, and both would be paid. The list takes its
	 * place first and looks for others then, so of two uploads at once neither misses the other.
	 *
	 * @param list<string> $keys
	 */
	public function fromContacts(string $userId, array $keys, bool $again = false): array {
		return $this->upload($userId, 'contacts', function (string $id) use ($userId, $keys, $again): array {
			foreach ($this->store->runs($userId) as $run) {
				if ($run['kind'] === 'contacts' && $run['id'] !== $id && !$this->settled($userId, $run['id'])) {
					throw new Refused('list_open');
				}
			}
			$emails = $this->open($userId, $keys, $again);
			if ($emails === []) {
				throw new Refused('nothing_to_check');
			}
			if (count($emails) > self::MAX_ADDRESSES) {
				throw new Refused('too_many');
			}
			return [Client::encode(['emails' => $emails]), 'application/json', []];
		});
	}

	/** Whether nothing of a list is left to start, to wait for or to keep. The answers of a finished one are kept on the way. */
	private function settled(string $userId, string $id): bool {
		try {
			$now = $this->view($userId, $id, true);
		} catch (ApiException $e) {
			if ($e->gone()) {
				return true; // deleted at the service
			}
			throw $e;
		}
		return in_array($now['state'], self::OVER, true) || ($now['state'] === 'completed' && $now['collected']);
	}

	public function fromCsv(string $userId, #[\SensitiveParameter] string $csv, string $column): array {
		if (trim($csv) === '') {
			throw new Refused('empty_file');
		}
		if (strlen($csv) > self::MAX_CSV_BYTES) {
			throw new Refused('too_large');
		}
		return $this->upload($userId, 'csv', static fn (): array => [$csv, 'text/csv', $column === '' ? [] : ['column' => $column]]);
	}

	/** @param \Closure(string): array{string, string, array<string, string>} $content the body, its type and the query */
	private function upload(string $userId, string $kind, \Closure $content): array {
		$region = $this->settings->region();
		if ($region === '') {
			throw new Refused('bad_region');
		}
		$id = $this->random->generate(20, ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS);
		$this->store->addRun($id, $userId, $kind, $region, $this->time->getTime());
		try {
			[$body, $type, $query] = $content($id);
			$this->take($id, $this->client->createJob($region, $body, $type, 'nextcloud-' . $id, $query));
		} catch (\Throwable $e) {
			// a list without a start costs nothing, also when it did arrive
			$this->store->removeRun($userId, $id);
			throw $e;
		}
		return $this->view($userId, $id);
	}

	/** @param array<string, mixed> $job */
	private function take(string $id, array $job): void {
		$error = is_string($job['error_code'] ?? null) && preg_match('/\A[a-z_]{1,64}\z/', $job['error_code']) === 1 ? $job['error_code'] : null;
		$this->store->updateRun($id, $job['id'], substr($job['status'], 0, 16), max(0, (int)($job['unique_emails'] ?? 0)), $error);
	}

	/** @return array<string, mixed> */
	private function own(string $userId, string $id): array {
		return $this->store->run($userId, $id) ?? throw new Refused('not_found');
	}

	/** The list as it is now; the answers of a finished one from contacts are kept on the way. */
	public function view(string $userId, string $id, bool $refresh = false): array {
		$run = $this->own($userId, $id);
		if ($refresh && $run['job_id'] !== null && !in_array($run['state'], self::OVER, true) && !($run['state'] === 'completed' && ($run['kind'] === 'csv' || (int)$run['collected'] === 1))) {
			$this->take($id, $this->client->getJob($run['region'], $run['job_id']));
			$run = $this->own($userId, $id);
			if ($run['state'] === 'completed' && $run['kind'] === 'contacts') {
				$this->collect($userId, $run);
				$run = $this->own($userId, $id);
			}
		}
		if ($run['job_id'] === null && (int)$run['created_at'] < $this->time->getTime() - 600) {
			$run = ['state' => 'failed', 'error' => 'upload_cut_off'] + $run; // this server stopped during the upload
		}
		return [
			'id' => $run['id'],
			'kind' => $run['kind'],
			'region' => $run['region'],
			'state' => $run['state'],
			'error' => $run['error'],
			'credits' => (int)$run['credits'],
			'collected' => (int)$run['collected'] === 1,
			'created_at' => (int)$run['created_at'],
		];
	}

	/** @return list<array<string, mixed>> */
	public function all(string $userId): array {
		return array_map(fn (array $run): array => $this->view($userId, $run['id']), $this->store->runs($userId));
	}

	public function balance(string $region): ?int {
		try {
			return $this->client->balance($region);
		} catch (ApiException) {
			return null; // a key without "Read balance and usage"
		}
	}

	/** The person saw the highest cost and agreed. Two clicks, or a click after a lost answer, start one list once. */
	public function start(string $userId, string $id, int $agreed): array {
		$run = $this->own($userId, $id);
		if ($run['job_id'] === null) {
			throw new Refused('not_ready');
		}
		$this->take($id, $this->client->getJob($run['region'], $run['job_id']));
		$run = $this->own($userId, $id);
		if (in_array($run['state'], self::RUNNING, true)) {
			return $this->view($userId, $id);
		}
		$credits = (int)$run['credits'];
		if ($run['state'] !== 'ready') {
			throw new Refused('not_ready');
		}
		if ($credits !== $agreed) {
			throw new Refused('cost_changed');
		}
		$now = $this->time->getTime();
		if (!$this->store->reserveRun($id, 'user:' . $userId, $credits, $this->settings->dayLimit(), $now)) {
			throw new Refused('day_limit');
		}
		try {
			$this->take($id, $this->client->startJob($run['region'], $run['job_id']));
		} catch (ApiException $e) {
			if (!$e->unclear() && !$e->conflict()) {
				$this->store->releaseRun($id, 'user:' . $userId, $credits, $now);
			}
			throw $e;
		}
		return $this->view($userId, $id);
	}

	/**
	 * Stops a list and takes it off the page. What was checked by then is charged and has no results; the rest is returned.
	 * A list that ended meanwhile is paid in full: its answers are kept first, and a file stays for its download.
	 * Without an answer of our API itself the list stays: it may go on and be charged.
	 */
	public function cancel(string $userId, string $id): void {
		try {
			$this->stop($userId, $this->own($userId, $id));
		} catch (ApiException $e) {
			throw $e->unclear() || $e->later() || $e->errorCode === 'unexpected_response' ? new Refused('not_stopped') : $e;
		}
		$this->store->removeRun($userId, $id);
	}

	/** @param array<string, mixed> $run */
	private function stop(string $userId, array $run): void {
		$ended = $run['state'] === 'completed';
		if ($run['job_id'] !== null && !$ended && !in_array($run['state'], self::OVER, true)) {
			try {
				$job = $this->client->cancelJob($run['region'], $run['job_id']);
				// one that ended while the Stop was on its way is not stopped: the API then answers with how it is
				$over = in_array($job['status'], ['finalizing', 'completed'], true);
			} catch (ApiException $e) {
				if (!$e->gone() && !$e->conflict()) {
					throw $e;
				}
				$over = $e->conflict();
			}
			if ($over && !$this->settled($userId, $run['id'])) {
				throw new Refused('list_ended');
			}
		} elseif ($ended && $run['kind'] === 'contacts') {
			$this->settled($userId, $run['id']);
		}
	}

	/** The results file of a CSV list. Cells that a spreadsheet would run as a formula are escaped by the API. */
	public function results(string $userId, string $id): string {
		$run = $this->own($userId, $id);
		if ($run['state'] !== 'completed') {
			throw new Refused('not_ready');
		}
		return $this->client->results($run['region'], $run['job_id'], false, true);
	}

	/** @param array<string, mixed> $run */
	private function collect(string $userId, array $run): void {
		$file = fopen('php://temp', 'r+');
		fwrite($file, $this->client->results($run['region'], $run['job_id'], true, false));
		rewind($file);
		$names = array_map(static fn (?string $name): string => trim((string)$name, "\u{FEFF} "), fgetcsv($file, null, ',', '"', '') ?: []);
		$status = array_search('ev_status', $names, true);
		if ($status === false || $status === 0) {
			throw new ApiException(200, 'unexpected_response', 'The results file has no column ev_status.');
		}
		$action = array_search('ev_action', $names, true);
		$reason = array_search('ev_reason', $names, true);
		$now = $this->time->getTime();
		$this->store->together(function () use ($file, $status, $action, $reason, $userId, $now, $run): void {
			while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
				$result = Checker::read([
					'status' => $row[$status] ?? null,
					'action' => $action === false ? null : $row[$action] ?? null,
					'reason' => $reason === false ? null : $row[$reason] ?? null,
				]);
				$email = (string)($row[0] ?? '');
				if ($result !== null && $result['status'] !== 'unknown' && $email !== '') {
					$this->store->keep($userId, $email, $result['status'], $result['action'], $result['reason'], $now);
				}
			}
			$this->store->collectedRun($run['id']);
		});
		fclose($file);
	}
}
