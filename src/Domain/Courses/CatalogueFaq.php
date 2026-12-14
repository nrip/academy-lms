<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

use Academy\Domain\Exception\ValidationException;

final class CatalogueFaq
{
    public const MAX_ITEMS = 20;

    /**
     * @param array<mixed>|null $stored
     * @return list<array{question: string, answer: string}>
     */
    public static function fromStored(?array $stored): array
    {
        if ($stored === null) {
            return [];
        }

        $items = [];
        foreach ($stored as $row) {
            if (!is_array($row)) {
                continue;
            }
            $question = trim((string) ($row['question'] ?? ''));
            $answer = trim((string) ($row['answer'] ?? ''));
            if ($question === '' || $answer === '') {
                continue;
            }
            $items[] = ['question' => $question, 'answer' => $answer];
            if (count($items) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $items;
    }

    /**
     * @param mixed $questions
     * @param mixed $answers
     * @return list<array{question: string, answer: string}>|null
     */
    public static function fromInput(mixed $questions, mixed $answers, RestrictedHtmlSanitiser $html): ?array
    {
        $questionList = is_array($questions) ? array_values($questions) : [];
        $answerList = is_array($answers) ? array_values($answers) : [];
        $count = max(count($questionList), count($answerList));
        if ($count > self::MAX_ITEMS) {
            throw new ValidationException('You can add at most ' . (string) self::MAX_ITEMS . ' frequently asked questions.');
        }

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $question = trim((string) ($questionList[$i] ?? ''));
            $answerRaw = (string) ($answerList[$i] ?? '');
            if ($question === '' && trim(strip_tags($answerRaw)) === '') {
                continue;
            }
            if ($question === '') {
                throw new ValidationException('Each FAQ needs a question.');
            }
            if (mb_strlen($question) > 200) {
                throw new ValidationException('FAQ questions must be 200 characters or fewer.');
            }
            $answer = $html->sanitise($answerRaw, true);
            if ($answer === '') {
                throw new ValidationException('Each FAQ needs an answer.');
            }
            $items[] = ['question' => $question, 'answer' => $answer];
        }

        return $items === [] ? null : $items;
    }
}
