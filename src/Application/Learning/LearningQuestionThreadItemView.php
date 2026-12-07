<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use DateTimeImmutable;

final class LearningQuestionThreadItemView
{
    /**
     * @param list<LearningQuestionResponseItemView> $responses
     */
    public function __construct(
        public readonly int $questionId,
        public readonly string $body,
        public readonly string $status,
        public readonly string $statusLabel,
        public readonly string $audience,
        public readonly string $audienceLabel,
        public readonly ?string $categoryLabel,
        public readonly string $visibilityCopy,
        public readonly string $askerName,
        public readonly bool $isOwn,
        public readonly bool $canReply,
        public readonly DateTimeImmutable $askedAt,
        public readonly bool $canClose,
        public readonly array $responses,
    ) {
    }
}
