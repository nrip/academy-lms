<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Domain\Courses;

use Academy\Domain\Courses\CatalogueBlockType;
use Academy\Domain\Courses\CatalogueLayout;
use Academy\Domain\Courses\RestrictedHtmlSanitiser;
use Academy\Domain\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class CatalogueLayoutTest extends TestCase
{
    public function testDefaultStartsWithLiveG02Sections(): void
    {
        $layout = CatalogueLayout::default();
        $types = [];
        foreach ($layout->blocks as $block) {
            $types[] = $block->type;
        }

        self::assertSame(CatalogueBlockType::liveTypes(), $types);
        self::assertTrue($layout->hasType(CatalogueBlockType::HERO));
        self::assertTrue($layout->hasType(CatalogueBlockType::BATCHES));
    }

    public function testNullStoredLayoutUsesDefault(): void
    {
        self::assertSame(
            count(CatalogueLayout::default()->blocks),
            count(CatalogueLayout::fromStored(null)->blocks),
        );
    }

    public function testCustomHtmlIsSanitisedAndScriptStripped(): void
    {
        $layout = CatalogueLayout::fromInput([
            ['id' => 'b1', 'type' => CatalogueBlockType::HERO],
            [
                'id' => 'c1',
                'type' => CatalogueBlockType::HTML,
                'heading' => 'Why this course',
                'body' => '<p>Hello <script>alert(1)</script><strong>there</strong></p>',
            ],
        ], new RestrictedHtmlSanitiser());

        self::assertCount(2, $layout->blocks);
        self::assertSame(CatalogueBlockType::HTML, $layout->blocks[1]->type);
        self::assertSame('Why this course', $layout->blocks[1]->heading);
        self::assertStringContainsString('<strong>there</strong>', $layout->blocks[1]->body);
        self::assertStringNotContainsString('script', $layout->blocks[1]->body);
    }

    public function testDuplicateLiveSectionIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        CatalogueLayout::fromInput([
            ['type' => CatalogueBlockType::HERO],
            ['type' => CatalogueBlockType::HERO],
        ], new RestrictedHtmlSanitiser());
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        CatalogueLayout::fromInput([
            ['type' => 'carousel'],
        ], new RestrictedHtmlSanitiser());
    }
}
