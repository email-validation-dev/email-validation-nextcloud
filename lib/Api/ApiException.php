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

	/**
	 * Our API itself said no, so nothing was charged: a 4xx or a 503 with one of its codes and its request id. The same
	 * status from anything in between (a proxy) says nothing about the request.
	 */
	private function refused(): bool {
		return ($this->status === 503 || $this->status >= 400 && $this->status < 500)
			&& $this->errorCode !== 'unexpected_response' && $this->requestId !== null;
	}

	/**
	 * No answer of ours came: the request may have reached the service, and may have cost a credit. A redirect is not
	 * followed, so that request did not reach it.
	 */
	public function unclear(): bool {
		$redirected = $this->status >= 300 && $this->status < 400;
		return $this->errorCode === 'timeout' || $this->errorCode === 'connection_error'
			|| $this->status > 0 && !$redirected && !$this->refused();
	}

	/** Not charged, and worth asking again later. */
	public function later(): bool {
		return $this->refused() && ($this->status === 429 || $this->status === 503) && $this->errorCode !== 'key_daily_cap';
	}

	/** Our API itself says that it does not have this list (any more). A 404 of anything in between says nothing about it. */
	public function gone(): bool {
		return $this->refused() && $this->status === 404;
	}

	/** Our API itself says that a list cannot do this in its state, for one because it has ended. */
	public function conflict(): bool {
		return $this->refused() && $this->status === 409;
	}

	/** A short line for the log: the code, the HTTP status and the request id. */
	public function summary(): string {
		return $this->errorCode . ($this->status > 0 ? ' (HTTP ' . $this->status . ')' : '')
			. ($this->requestId !== null ? ', request ' . $this->requestId : '');
	}
}
