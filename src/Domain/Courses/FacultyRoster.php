<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

use Academy\Domain\Exception\ValidationException;

/**
 * Faculty names shown on the catalogue card and G-02 faculty block.
 */
final class FacultyRoster
{
    public const MAX_MEMBERS = 12;

    /**
     * @param array<mixed>|null $stored
     * @return list<array{name: string, credentials: string, bio: string}>
     */
    public static function fromStored(?array $stored): array
    {
        if ($stored === null) {
            return [];
        }

        $members = [];
        foreach ($stored as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $members[] = [
                'name' => $name,
                'credentials' => trim((string) ($row['credentials'] ?? '')),
                'bio' => (string) ($row['bio'] ?? ''),
            ];
            if (count($members) >= self::MAX_MEMBERS) {
                break;
            }
        }

        return $members;
    }

    /**
     * @param mixed $names
     * @param mixed $credentials
     * @param mixed $bios
     * @return list<array{name: string, credentials: string, bio: string}>|null
     */
    public static function fromInput(mixed $names, mixed $credentials, mixed $bios, RestrictedHtmlSanitiser $html): ?array
    {
        $nameList = is_array($names) ? array_values($names) : [];
        $credList = is_array($credentials) ? array_values($credentials) : [];
        $bioList = is_array($bios) ? array_values($bios) : [];
        $count = max(count($nameList), count($credList), count($bioList));
        if ($count > self::MAX_MEMBERS) {
            throw new ValidationException('You can list at most ' . (string) self::MAX_MEMBERS . ' faculty members.');
        }

        $members = [];
        for ($i = 0; $i < $count; $i++) {
            $name = trim((string) ($nameList[$i] ?? ''));
            $cred = trim((string) ($credList[$i] ?? ''));
            $bio = $html->sanitise((string) ($bioList[$i] ?? ''), true);
            if ($name === '' && $cred === '' && $bio === '') {
                continue;
            }
            if ($name === '') {
                throw new ValidationException('Each faculty member needs a name.');
            }
            if (mb_strlen($name) > 120) {
                throw new ValidationException('Faculty names must be 120 characters or fewer.');
            }
            if (mb_strlen($cred) > 160) {
                throw new ValidationException('Faculty credentials must be 160 characters or fewer.');
            }
            $members[] = [
                'name' => $name,
                'credentials' => $cred,
                'bio' => $bio,
            ];
        }

        return $members === [] ? null : $members;
    }

    /**
     * @param array<mixed>|null $stored
     */
    public static function cardLine(?array $stored): ?string
    {
        $names = [];
        foreach (self::fromStored($stored) as $member) {
            $names[] = $member['name'];
        }
        if ($names === []) {
            return null;
        }

        return implode(', ', $names);
    }
}
