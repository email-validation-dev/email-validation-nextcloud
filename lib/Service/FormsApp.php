<?php

declare(strict_types=1);

namespace OCA\EmailValidationOrg\Service;

use OCA\Forms\Db\AnswerMapper;
use OCA\Forms\Db\FormMapper;
use OCA\Forms\Db\QuestionMapper;
use Psr\Container\ContainerInterface;

/**
 * The Forms app, when it is there. It has no public PHP interface for its answers, so this one class reads them through
 * its mappers (Forms 5): the forms a person owns, their email questions, and one answer by its numbers.
 */
class FormsApp {
	public function __construct(
		private ContainerInterface $container,
	) {
	}

	public function present(): bool {
		return class_exists(FormMapper::class) && class_exists(QuestionMapper::class) && class_exists(AnswerMapper::class);
	}

	/** @return list<array{id: int, title: string, hash: string}> */
	public function owned(string $userId): array {
		if (!$this->present()) {
			return [];
		}
		return array_map(
			static fn ($form): array => ['id' => (int)$form->getId(), 'title' => (string)$form->getTitle(), 'hash' => (string)$form->getHash()],
			array_values($this->container->get(FormMapper::class)->findAllByOwnerId($userId)),
		);
	}

	/** Only whose form it is: Forms lets everybody who answered a form see "results", so its own check is too wide here. */
	public function owns(string $userId, int $formId): bool {
		return in_array($formId, array_column($this->owned($userId), 'id'), true);
	}

	/** The questions whose answer Forms itself takes for an email address. */
	public function emailQuestions(int $formId): array {
		$out = [];
		foreach ($this->container->get(QuestionMapper::class)->findByForm($formId) as $question) {
			$read = $question->read();
			if ($read['type'] === 'short' && ($read['extraSettings']['validationType'] ?? null) === 'email') {
				$out[] = ['id' => (int)$read['id'], 'text' => (string)$read['text']];
			}
		}
		return $out;
	}

	/** @return array<int, string> the answers to this one question in a response, by answer number */
	public function answers(int $submissionId, int $questionId): array {
		$out = [];
		foreach ($this->container->get(AnswerMapper::class)->findBySubmission($submissionId) as $answer) {
			if ((int)$answer->getQuestionId() === $questionId) {
				$out[(int)$answer->getId()] = (string)$answer->getText();
			}
		}
		return $out;
	}

	/** @return list<int> the numbers of all answers to this question */
	public function answerIds(int $questionId): array {
		return array_map(static fn ($answer): int => (int)$answer->getId(), array_values($this->container->get(AnswerMapper::class)->findByQuestion($questionId)));
	}
}
