<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCP\Constants;
use OCP\Contacts\IManager;
use OCP\IAddressBook;

/**
 * The person's own address books, over Nextcloud's public contacts interface. Only a book the person chose is read. A
 * shared book counts only with write permission, and the server's own list of accounts never does.
 */
class ContactBooks {
	private const PAGE = 500;

	public function __construct(
		private IManager $contacts,
	) {
	}

	/** @return list<array{key: string, uri: string, name: string, shared: bool, usable: bool}> */
	public function all(): array {
		$out = [];
		foreach ($this->contacts->getUserAddressBooks() as $book) {
			if (!$book->isSystemAddressBook()) {
				$out[] = [
					'key' => (string)$book->getKey(),
					'uri' => $book->getUri(),
					'name' => (string)$book->getDisplayName(),
					'shared' => $book->isShared(),
					'usable' => self::usable($book),
				];
			}
		}
		return $out;
	}

	private static function usable(IAddressBook $book): bool {
		return !$book->isSystemAddressBook() && ((int)$book->getPermissions() & Constants::PERMISSION_UPDATE) !== 0;
	}

	/**
	 * The contacts of the chosen books that have an email address, or one we set aside. The search asks for FN too: a
	 * contact whose only address is set aside has no EMAIL any more.
	 *
	 * @param list<string> $keys
	 * @return \Generator<array{book: string, uri: string, uid: string, name: string, emails: list<string>, aside: bool, marked: bool}>
	 */
	public function cards(array $keys): \Generator {
		foreach ($this->contacts->getUserAddressBooks() as $book) {
			if (!in_array((string)$book->getKey(), $keys, true) || !self::usable($book)) {
				continue;
			}
			$seen = [];
			for ($offset = 0; ; $offset += self::PAGE) {
				$page = $book->search('', ['EMAIL', 'FN'], ['limit' => self::PAGE, 'offset' => $offset]);
				foreach ($page as $card) {
					$read = self::card($book, $card);
					if ($read !== null && !isset($seen[$read['uri']])) {
						$seen[$read['uri']] = true;
						yield $read;
					}
				}
				if (count($page) < self::PAGE) {
					break;
				}
			}
		}
	}

	/** One contact by its UID, in the book with this URI. */
	public function one(string $uid, string $bookUri): ?array {
		foreach ($this->contacts->getUserAddressBooks() as $book) {
			if ($uid === '' || $book->getUri() !== $bookUri || !self::usable($book)) {
				continue;
			}
			foreach ($book->search($uid, ['UID'], ['limit' => 50]) as $card) {
				if (($card['UID'] ?? null) === $uid) {
					return self::card($book, $card);
				}
			}
		}
		return null;
	}

	/** @param array<string, mixed> $card */
	private static function card(IAddressBook $book, array $card): ?array {
		$emails = [];
		foreach ((array)($card['EMAIL'] ?? []) as $email) {
			$email = trim((string)(is_array($email) ? $email['value'] ?? '' : $email));
			if (Policy::looksLikeAddress($email)) {
				$emails[Policy::addressKey($email)] ??= $email;
			}
		}
		$aside = isset($card['X-EV-EMAIL']);
		if (($emails === [] && !$aside) || !is_string($card['URI'] ?? null)) {
			return null;
		}
		return [
			'book' => $book->getUri(),
			'uri' => $card['URI'],
			'uid' => (string)($card['UID'] ?? ''),
			'name' => is_string($card['FN'] ?? null) ? $card['FN'] : '',
			'emails' => array_values($emails),
			'aside' => $aside,
			'marked' => isset($card['X-EV-ADDRESS']),
		];
	}
}
