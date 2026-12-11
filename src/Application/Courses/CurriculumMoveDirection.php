<?php

declare(strict_types=1);

namespace Academy\Application\Courses;

use Academy\Domain\Exception\ValidationException;

final class CurriculumMoveDirection
{
    /** @return -1|1 */
    public static function step(string $direction): int
    {
        return match (trim($direction)) {
            'up' => -1,
            'down' => 1,
            default => throw new ValidationException('Choose whether to move the item up or down.'),
        };
    }
}
