<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use DateTimeImmutable;

final class LearningQuestionResponseItemView
{
    public function __construct(
        public readonly int $responseId,
        public readonly string $body,
        public readonly string $responderName,
        public readonly string $authorRole,
        public readonly string $authorRoleLabel,
        public readonly bool $isHelpful,
        public readonly bool $canMarkHelpful,
        public readonly DateTimeImmutable $respondedAt,
    ) {
    }
}
