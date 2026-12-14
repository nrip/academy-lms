<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

/**
 * Allow-listed blocks for a CourseVersion catalogue page (G-02).
 * Live types read edition data; html is author-written allow-listed markup.
 */
final class CatalogueBlockType
{
    public const HERO = 'hero';
    public const OVERVIEW = 'overview';
    public const OBJECTIVES = 'objectives';
    public const AUDIENCE = 'audience';
    public const SYLLABUS = 'syllabus';
    public const FACULTY = 'faculty';
    public const ELIGIBILITY = 'eligibility';
    public const DOCUMENTS = 'documents';
    public const FAQ = 'faq';
    public const BATCHES = 'batches';
    public const HTML = 'html';

    /** @return list<string> */
    public static function liveTypes(): array
    {
        return [
            self::HERO,
            self::OVERVIEW,
            self::OBJECTIVES,
            self::AUDIENCE,
            self::SYLLABUS,
            self::FACULTY,
            self::ELIGIBILITY,
            self::DOCUMENTS,
            self::FAQ,
            self::BATCHES,
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(self::liveTypes(), [self::HTML]);
    }

    public static function isKnown(string $type): bool
    {
        return in_array($type, self::all(), true);
    }

    public static function isLive(string $type): bool
    {
        return in_array($type, self::liveTypes(), true);
    }

    public static function allowsMultiple(string $type): bool
    {
        return $type === self::HTML;
    }

    public static function label(string $type): string
    {
        return match ($type) {
            self::HERO => 'Title, image and fee',
            self::OVERVIEW => 'Overview',
            self::OBJECTIVES => 'What you will learn',
            self::AUDIENCE => 'Who should attend',
            self::SYLLABUS => 'Syllabus summary',
            self::FACULTY => 'Faculty',
            self::ELIGIBILITY => 'Eligibility',
            self::DOCUMENTS => 'Required documents',
            self::FAQ => 'Frequently asked questions',
            self::BATCHES => 'Batches and apply',
            self::HTML => 'Custom section',
            default => 'Section',
        };
    }
}
