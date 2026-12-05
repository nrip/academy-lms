<?php

declare(strict_types=1);

namespace Academy\Application\Dashboard;

use Academy\Domain\Identity\LearnerProfile;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Time-of-day greeting for the learner dashboard (HF L-01: "Good afternoon, Dr. Sharma").
 */
final class LearnerGreeting
{
    public static function displayName(?LearnerProfile $profile): ?string
    {
        if ($profile === null) {
            return null;
        }

        $preferred = $profile->preferredDisplayName !== null ? trim($profile->preferredDisplayName) : '';
        if ($preferred !== '') {
            return $preferred;
        }

        $first = $profile->firstName !== null ? trim($profile->firstName) : '';
        if ($first !== '') {
            return $first;
        }

        return null;
    }

    /**
     * @return array{headline: string, salutation: string, displayName: ?string}
     */
    public static function forProfile(
        ?LearnerProfile $profile,
        ?DateTimeImmutable $now = null,
        string $timezone = 'Asia/Kolkata',
    ): array {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $local = $now->setTimezone(new DateTimeZone($timezone));
        $hour = (int) $local->format('G');

        $salutation = match (true) {
            $hour >= 5 && $hour < 12 => 'Good morning',
            $hour >= 12 && $hour < 17 => 'Good afternoon',
            $hour >= 17 && $hour < 22 => 'Good evening',
            default => 'Hello',
        };

        $displayName = self::displayName($profile);
        $headline = $displayName !== null
            ? $salutation . ', ' . $displayName
            : $salutation;

        return [
            'headline' => $headline,
            'salutation' => $salutation,
            'displayName' => $displayName,
        ];
    }
}
