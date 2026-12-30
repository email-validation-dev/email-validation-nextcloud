<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

/** What an answer means here, and the one key of an address. */
final class Policy {
	public const STATUSES = ['valid', 'invalid', 'catch_all', 'unknown', 'disposable'];
	public const ACTIONS = ['send', 'send_with_caution', 'remove', 'retry_later'];
	/** The statuses that are flagged by themselves. */
	public const FLAGGED = ['invalid', 'disposable'];
	/** Reasons that can be another tomorrow: kept for a day. */
	public const ONE_DAY = ['mailbox_full', 'catch_all', 'role_catch_all', 'forwarding_domain'];

	/** Whether an address should not be written to. `unknown` never is: nobody knows yet. */
	public static function flagged(string $status, ?string $action, bool $stopOnRemove): bool {
		return in_array($status, self::FLAGGED, true) || ($stopOnRemove && $action === 'remove' && $status !== 'unknown');
	}

	/** One @, a local part, a domain with a dot, no spaces: only that is sent. */
	public static function looksLikeAddress(#[\SensitiveParameter] string $email): bool {
		return strlen($email) <= 254 && preg_match('/\A[^@\s]{1,64}@[^@\s.][^@\s]*\.[^@\s]+\z/u', $email) === 1;
	}

	/** The key of a kept answer: the one form for every package of ours. Nextcloud requires mbstring. */
	public static function addressKey(#[\SensitiveParameter] string $address): string {
		$text = trim($address);
		$at = strrpos($text, '@');
		$at = $at === false ? 0 : $at + 1;
		$name = strtr(substr($text, 0, $at), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
		$typed = substr($text, $at);
		$domain = preg_replace_callback('/[^\x{0530}-\x{1DFF}\x{1F00}-\x{10FFFF}]+/u', static function (array $typed): string {
			return mb_strtolower($typed[0], 'UTF-8');
		}, $typed);
		if ($domain === null) {
			return $name . $typed . ' '; // no valid UTF-8
		}
		$loose = class_exists('Normalizer')
			? !\Normalizer::isNormalized($domain, \Normalizer::FORM_C)
			: preg_match('/\p{M}/u', $domain) === 1;
		$own = $loose || strpos($domain, "\u{03C2}") !== false;
		return $name . ($own ? $typed . ' ' : $domain);
	}
}
