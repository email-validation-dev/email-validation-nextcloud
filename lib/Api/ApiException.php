<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Api;

/**
 * A call that did not succeed. `status` is the HTTP status (0 without an answer), `errorCode` the API's error code or
 * one of ours (`timeout`, `connection_error`, `unexpected_response`, `missing_key`, `bad_region`), `requestId` the
 * API's request id. The message never holds the key or an address.
 */
final class ApiException extends \RuntimeException {
	public function __construct(
		public readonly int $status,
		public readonly string $errorCode,
		string $message,
		public readonly ?string $requestId = null,
		public readonly ?int $retryAfter = null,
	) {
		parent::__construct($message);
	}

	/** No answer came: the request may have reached the service, and may have cost a credit. */
	public function unclear(): bool {
		return $this->errorCode === 'timeout' || $this->errorCode === 'connection_error' || $this->status >= 500 && $this->status !== 503;
	}

	/** Not charged, and worth asking again later. */
	public function later(): bool {
		return ($this->status === 429 || $this->status === 503) && $this->errorCode !== 'key_daily_cap';
	}

	/** A short line for the log: the code, the HTTP status and the request id. */
	public function summary(): string {
		return $this->errorCode . ($this->status > 0 ? ' (HTTP ' . $this->status . ')' : '')
			. ($this->requestId !== null ? ', request ' . $this->requestId : '');
	}
}
