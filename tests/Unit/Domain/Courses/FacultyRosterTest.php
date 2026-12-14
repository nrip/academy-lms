<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Courses;

use Academy\Domain\Courses\FacultyRoster;
use Academy\Domain\Courses\RestrictedHtmlSanitiser;
use Academy\Domain\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class FacultyRosterTest extends TestCase
{
    public function testFromInputDropsBlankRowsAndJoinsCardLine(): void
    {
        $roster = FacultyRoster::fromInput(
            ['Dr A', '', 'Dr B'],
            ['MD', '', 'MS'],
            ['<p>Lead</p>', '', '<p>Faculty</p>'],
            new RestrictedHtmlSanitiser(),
        );

        self::assertNotNull($roster);
        self::assertCount(2, $roster);
        self::assertSame('Dr A, Dr B', FacultyRoster::cardLine($roster));
    }

    public function testNamedRowWithoutNameIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        FacultyRoster::fromInput(
            [''],
            ['MD'],
            ['<p>Bio</p>'],
            new RestrictedHtmlSanitiser(),
        );
    }

    public function testEmptyInputStoresNull(): void
    {
        self::assertNull(FacultyRoster::fromInput([''], [''], [''], new RestrictedHtmlSanitiser()));
    }
}
