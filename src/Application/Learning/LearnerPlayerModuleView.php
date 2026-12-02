<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use Academy\Domain\Courses\Module;
use DateTimeImmutable;

final class LearnerPlayerModuleView
{
    /**
     * @param list<LearnerPlayerItemView> $items
     * @param ?DateTimeImmutable $unlocksAt when a days_after_start chapter opens for this learner; null for other rules
     */
    public function __construct(
        public readonly Module $module,
        public readonly bool $unlocked,
        public readonly array $items,
        public readonly ?DateTimeImmutable $unlocksAt = null,
    ) {
    }
}
