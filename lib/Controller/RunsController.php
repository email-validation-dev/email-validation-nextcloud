<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\Refused;
use OCA\EmailValidationOrg\Service\Runs;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

final class RunsController extends Answers {
	public function __construct(
		IRequest $request,
		Access $access,
		?string $userId,
		private Runs $runs,
	) {
		parent::__construct($request, $access, $userId);
	}

	#[NoAdminRequired]
	public function index(): Response {
		return $this->answer(fn (string $userId): array => ['runs' => $this->runs->all($userId)]);
	}

	/**
	 * `again`: the addresses whose answer is old, and only those.
	 *
	 * @param list<string> $books
	 */
	#[NoAdminRequired]
	public function contacts(array $books = [], bool $again = false): Response {
		return $this->answer(fn (string $userId): array => $this->runs->fromContacts($userId, array_map(strval(...), $books), $again));
	}

	#[NoAdminRequired]
	public function csv(string $column = ''): Response {
		return $this->answer(function (string $userId) use ($column): array {
			$file = $this->request->getUploadedFile('file');
			if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
				throw new Refused(in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'too_large' : 'empty_file');
			}
			if ((int)$file['size'] > Runs::MAX_CSV_BYTES) {
				throw new Refused('too_large');
			}
			return $this->runs->fromCsv($userId, (string)file_get_contents($file['tmp_name']), trim($column));
		});
	}

	/** The list as it is now, and the credits left while it waits for a start. */
	#[NoAdminRequired]
	public function show(string $id): Response {
		return $this->answer(function (string $userId) use ($id): array {
			$run = $this->runs->view($userId, $id, true);
			return $run + ['balance' => $run['state'] === 'ready' ? $this->runs->balance($run['region']) : null];
		});
	}

	#[NoAdminRequired]
	public function start(string $id, int $credits = -1): Response {
		return $this->answer(fn (string $userId): array => $this->runs->start($userId, $id, $credits));
	}

	#[NoAdminRequired]
	public function cancel(string $id): Response {
		return $this->answer(function (string $userId) use ($id): array {
			$this->runs->cancel($userId, $id);
			return ['ok' => true];
		});
	}

	/** A plain link: it changes nothing and costs nothing. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function results(string $id): Response {
		return $this->answer(fn (string $userId): Response => new DataDownloadResponse($this->runs->results($userId, $id), 'checked-contacts.csv', 'text/csv; charset=utf-8'));
	}
}
