<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Api;

use OCA\EmailValidationOrg\Service\Settings;
use OCP\Http\Client\IClientService;

/**
 * The email-validation.org calls the app makes, over Nextcloud's own HTTP client (so the server's proxy settings
 * count). The key goes only to our two API hosts, in the Authorization header; a redirect is never followed; every call
 * is sent once. Every failure is an ApiException that holds neither the key nor an address, and the client's own
 * exception (which holds the request) is never passed on.
 */
class Client {
	public const VERSION = '1.0.1';

	/** Seconds the API may spend on one check: its minimum. */
	public const CHECK_TIMEOUT_S = 5;
	/** Seconds this server waits for that answer, for the other calls, and for a file. */
	public const CHECK_WIRE_S = 8;
	public const JSON_S = 20;
	public const FILE_S = 120;
	public const CONNECT_S = 4;

	public const JOB_ID = '/\Ajob_[0-9A-Za-z]{22}\z/';

	/** The API's error codes; another code reads as unexpected_response. */
	public const ERROR_CODES = [
		'invalid_request', 'unauthorized', 'insufficient_credits', 'forbidden', 'forbidden_origin', 'not_found',
		'conflict', 'length_required', 'payload_too_large', 'rate_limited', 'abuse_throttled', 'key_daily_cap',
		'internal_error', 'service_unavailable', 'upstream_capacity',
	];

	public function __construct(
		private Settings $settings,
		private IClientService $clients,
	) {
	}

	/**
	 * Checks one address: at most one credit.
	 *
	 * @return array<string, mixed>
	 */
	public function validate(#[\SensitiveParameter] string $email): array {
		$body = self::encode(['email' => $email, 'timeout' => self::CHECK_TIMEOUT_S]);
		$out = $this->json('POST', '/v1/validate', $this->settings->region(), $body, 'application/json', self::CHECK_WIRE_S);
		if (!is_string($out['status'] ?? null)) {
			throw self::unexpected(200);
		}
		return $out;
	}

	/** The credits left (free). */
	public function balance(string $region): int {
		$out = $this->json('GET', '/v1/credits', $region);
		if (!is_numeric($out['balance'] ?? null)) {
			throw self::unexpected(200);
		}
		return (int)$out['balance'];
	}

	/**
	 * Uploads a list that waits for its start: nothing is checked or charged by this call.
	 *
	 * @param array<string, string> $query
	 * @return array<string, mixed> the job
	 */
	public function createJob(string $region, #[\SensitiveParameter] string $body, string $type, string $idempotencyKey, array $query = []): array {
		$path = '/v1/bulk?' . http_build_query(['start' => 'false'] + $query, '', '&', PHP_QUERY_RFC3986);
		return self::job($this->json('POST', $path, $region, $body, $type, self::FILE_S, ['Idempotency-Key' => $idempotencyKey]));
	}

	/** @return array<string, mixed> */
	public function getJob(string $region, string $id): array {
		return self::job($this->json('GET', self::jobPath($id), $region));
	}

	/** @return array<string, mixed> */
	public function startJob(string $region, string $id): array {
		return self::job($this->json('POST', self::jobPath($id) . '/start', $region));
	}

	/** @return array<string, mixed> */
	public function cancelJob(string $region, string $id): array {
		return self::job($this->json('DELETE', self::jobPath($id), $region));
	}

	/** The results file, as the API sends it. */
	public function results(string $region, string $id, bool $emailOnly, bool $escapeFormulas): string {
		$query = http_build_query(['columns' => $emailOnly ? 'email_only' : 'original', 'escape_formulas' => $escapeFormulas ? 'true' : 'false']);
		return $this->send('GET', self::jobPath($id) . '/results?' . $query, $region, null, null, self::FILE_S, ['Accept' => 'text/csv']);
	}

	private static function jobPath(string $id): string {
		if (preg_match(self::JOB_ID, $id) !== 1) {
			throw new ApiException(0, 'invalid_request', 'Not a list id.');
		}
		return '/v1/bulk/' . $id;
	}

	/**
	 * @param array<string, mixed> $job
	 * @return array<string, mixed>
	 */
	private static function job(array $job): array {
		if (!is_string($job['id'] ?? null) || preg_match(self::JOB_ID, $job['id']) !== 1 || !is_string($job['status'] ?? null)) {
			throw self::unexpected(200);
		}
		return $job;
	}

	/** @param array<string, mixed> $value */
	public static function encode(#[\SensitiveParameter] array $value): string {
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * @param array<string, string> $headers
	 * @return array<string, mixed>
	 */
	private function json(string $method, string $path, string $region, #[\SensitiveParameter] ?string $body = null, ?string $type = null, int $timeout = self::JSON_S, array $headers = []): array {
		$answer = $this->send($method, $path, $region, $body, $type, $timeout, $headers);
		$decoded = json_decode($answer, true);
		if (!is_array($decoded)) {
			throw self::unexpected(200);
		}
		return self::withoutKey($decoded, $this->settings->apiKey());
	}

	/** @param array<string, string> $headers */
	private function send(string $method, string $path, string $region, #[\SensitiveParameter] ?string $body, ?string $type, int $timeout, array $headers): string {
		$key = $this->settings->apiKey();
		if ($key === '') {
			throw new ApiException(0, 'missing_key', 'No API key is set.');
		}
		$host = Settings::HOSTS[$region] ?? throw new ApiException(0, 'bad_region', 'The region is neither us nor eu.');
		$options = [
			'headers' => $headers + [
				'Accept' => 'application/json',
				'Authorization' => 'Bearer ' . $key,
				'User-Agent' => 'email-validation-nextcloud/' . self::VERSION,
			],
			'allow_redirects' => false,
			'http_errors' => false,
			'timeout' => $timeout,
			'connect_timeout' => self::CONNECT_S,
		];
		if ($body !== null) {
			$options['headers']['Content-Type'] = $type;
			$options['body'] = $body;
		}
		$failure = null;
		$response = null;
		try {
			$response = $this->clients->newClient()->request($method, $host . $path, $options);
			$status = $response->getStatusCode();
			$answer = $response->getBody();
			$answer = is_resource($answer) ? (string)stream_get_contents($answer) : (string)$answer;
		} catch (\Throwable $e) {
			// read by its words only: it holds the request, so it goes no further
			$failure = preg_match('/\btimed out\b|cURL error 28\b/i', $e->getMessage()) === 1 ? 'timeout' : 'connection_error';
		}
		if ($failure !== null || $response === null) {
			unset($e, $options);
			throw new ApiException(0, $failure ?? 'connection_error', $failure === 'timeout' ? 'The API did not answer in time.' : 'The API could not be reached.');
		}
		if ($status < 200 || $status >= 300) {
			[$code, $requestId] = self::failure($answer, (string)$response->getHeader('X-Request-Id'), $key);
			unset($options);
			if ($requestId === null && ($status === 429 || $status === 503)) {
				$code = 'unexpected_response'; // something in between answered: whether the check ran is not known
			}
			throw new ApiException($status, $code, 'The API answered ' . $code . ' (HTTP ' . $status . ').', $requestId, self::retryAfter((string)$response->getHeader('Retry-After')));
		}
		return $answer;
	}

	/** @return array{string, ?string} the code and the request id, only in our own shapes */
	private static function failure(string $answer, string $header, #[\SensitiveParameter] string $key): array {
		$error = json_decode($answer, true)['error'] ?? null;
		$code = is_array($error) && in_array($error['code'] ?? null, self::ERROR_CODES, true) ? $error['code'] : 'unexpected_response';
		foreach ([is_array($error) ? $error['request_id'] ?? null : null, $header] as $id) {
			if (is_string($id) && preg_match('/\Areq_[A-Za-z0-9]{1,60}\z/', $id) === 1 && !self::sharesKey($id, $key)) {
				return [$code, $id];
			}
		}
		return [$code, null];
	}

	/** True when `$text` holds 12 or more characters of the key in a row (a proxy that quotes our request back). */
	private static function sharesKey(string $text, #[\SensitiveParameter] string $key): bool {
		for ($i = 0; $i + 12 <= strlen($key); $i++) {
			if (str_contains($text, substr($key, $i, 12))) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<mixed> $value
	 * @return array<mixed>
	 */
	private static function withoutKey(array $value, #[\SensitiveParameter] string $key): array {
		foreach ($value as $name => $v) {
			if (is_array($v)) {
				$value[$name] = self::withoutKey($v, $key);
			} elseif (is_string($v) && self::sharesKey($v, $key)) {
				$value[$name] = null;
			}
			if (is_string($name) && self::sharesKey($name, $key)) {
				unset($value[$name]);
			}
		}
		return $value;
	}

	/** Whole seconds from `Retry-After` (seconds, or an HTTP date), else null. */
	public static function retryAfter(string $value, ?int $now = null): ?int {
		$value = trim($value);
		if (preg_match('/\A\d{1,9}\z/', $value) === 1) {
			return (int)$value;
		}
		$at = preg_match('/\A[A-Za-z]{3,9},? .*\d{2}:\d{2}:\d{2}/', $value) === 1 ? strtotime($value) : false;
		return $at === false ? null : max(0, $at - ($now ?? time()));
	}

	private static function unexpected(int $status): ApiException {
		return new ApiException($status, 'unexpected_response', 'The API answered with something else than expected.');
	}
}
