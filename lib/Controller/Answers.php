<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\Api\ApiException;
use OCA\EmailValidationOrg\AppInfo\Application;
use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\Refused;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/** What our controllers share: who may call them, and one shape for what went wrong (a code, never a text of the API). */
abstract class Answers extends Controller {
	public function __construct(
		IRequest $request,
		protected Access $access,
		protected ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** @param \Closure(string): (Response|array<mixed>) $do */
	protected function answer(\Closure $do): Response {
		if (!$this->access->allowed($this->userId)) {
			return new JSONResponse(['error' => 'not_allowed'], Http::STATUS_FORBIDDEN);
		}
		try {
			$out = $do((string)$this->userId);
			return $out instanceof Response ? $out : new JSONResponse($out);
		} catch (Refused $e) {
			return new JSONResponse(['error' => $e->getMessage()], $e->getMessage() === 'not_found' ? Http::STATUS_NOT_FOUND : Http::STATUS_CONFLICT);
		} catch (ApiException $e) {
			return new JSONResponse(['error' => $e->errorCode, 'request_id' => $e->requestId], Http::STATUS_BAD_GATEWAY);
		}
	}
}
