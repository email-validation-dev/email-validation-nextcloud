<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Controller;

use OCA\EmailValidationOrg\Db\Store;
use OCA\EmailValidationOrg\Service\Access;
use OCA\EmailValidationOrg\Service\ContactBooks;
use OCA\EmailValidationOrg\Service\Policy;
use OCA\EmailValidationOrg\Service\Refused;
use OCA\EmailValidationOrg\Service\Settings;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

final class ContactsController extends Answers {
	/** Contacts on the review page at once; the counts are of all. */
	private const SHOWN = 200;

	public function __construct(
		IRequest $request,
		Access $access,
		?string $userId,
		private ContactBooks $books,
		private Store $store,
		private Settings $settings,
		private ITimeFactory $time,
	) {
		parent::__construct($request, $access, $userId);
	}

	#[NoAdminRequired]
	public function books(): Response {
		return $this->answer(fn (string $userId): array => ['books' => $this->books->all()]);
	}

	/**
	 * What is known about the contacts of the chosen books. It checks nothing and costs nothing.
	 *
	 * @param list<string> $books
	 */
	#[NoAdminRequired]
	public function review(array $books = [], bool $all = false): Response {
		return $this->answer(function (string $userId) use ($books, $all): array {
			$counts = ['contacts' => 0, 'addresses' => 0, 'open' => 0, 'old' => 0, 'flagged' => 0];
			$cards = [];
			$open = [];
			$old = [];
			$batch = [];
			$look = function () use (&$batch, &$counts, &$cards, &$open, &$old, $userId, $all): void {
				foreach ($this->withAnswers($userId, $batch) as $card) {
					$flagged = false;
					foreach ($card['emails'] as $email) {
						$counts['addresses']++;
						$flagged = $flagged || ($email['answer']['flagged'] ?? false);
						if ($email['answer'] === null) {
							$open[Policy::addressKey($email['email'])] = true;
						} elseif ($email['answer']['old']) {
							$old[Policy::addressKey($email['email'])] = true;
						}
					}
					$counts['flagged'] += $flagged ? 1 : 0;
					if (($flagged || $all || $card['aside']) && count($cards) < self::SHOWN) {
						$cards[] = $card;
					}
				}
				$batch = [];
			};
			foreach ($this->books->cards(array_map(strval(...), $books)) as $card) {
				$counts['contacts']++;
				$batch[] = $card;
				if (count($batch) === 250) {
					$look();
				}
			}
			$look();
			$counts['open'] = count($open);
			$counts['old'] = count($old);
			return ['counts' => $counts, 'cards' => $cards];
		});
	}

	/** One contact, from the button in Contacts or the contacts menu. */
	#[NoAdminRequired]
	public function card(string $uid, string $book): Response {
		return $this->answer(function (string $userId) use ($uid, $book): array {
			$card = $this->books->one($uid, $book) ?? throw new Refused('not_found');
			return ['card' => $this->withAnswers($userId, [$card])[0]];
		});
	}

	/** @param list<array<string, mixed>> $cards */
	private function withAnswers(string $userId, array $cards): array {
		$answers = $this->store->answers($userId, array_values(array_unique(array_merge([], ...array_column($cards, 'emails')))), $this->time->getTime());
		$stop = $this->settings->stopOnRemove();
		foreach ($cards as &$card) {
			$card['emails'] = array_map(static fn (string $email): array => ['email' => $email, 'answer' => isset($answers[$email])
				? $answers[$email] + ['flagged' => Policy::flagged($answers[$email]['status'], $answers[$email]['action'], $stop)]
				: null], $card['emails']);
		}
		return $cards;
	}
}
