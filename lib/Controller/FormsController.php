<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\FormChecks;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

final class FormsController extends Answers {
	public function __construct(
		IRequest $request,
		Access $access,
		?string $userId,
		private FormChecks $checks,
	) {
		parent::__construct($request, $access, $userId);
	}

	#[NoAdminRequired]
	public function index(): Response {
		return $this->answer(fn (string $userId): array => ['forms' => $this->checks->overview($userId)]);
	}

	#[NoAdminRequired]
	public function save(int $formId, int $question = 0, int $dayLimit = 0): Response {
		return $this->answer(function (string $userId) use ($formId, $question, $dayLimit): array {
			$this->checks->save($userId, $formId, $question, $dayLimit);
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function remove(int $formId): Response {
		return $this->answer(function (string $userId) use ($formId): array {
			$this->checks->remove($userId, $formId);
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function answers(int $formId): Response {
		return $this->answer(fn (string $userId): array => ['answers' => $this->checks->unresolved($userId, $formId)]);
	}

	#[NoAdminRequired]
	public function again(int $formId, int $answerId): Response {
		return $this->answer(function (string $userId) use ($formId, $answerId): array {
			$this->checks->again($userId, $formId, $answerId);
			return ['ok' => true];
		});
	}
}
