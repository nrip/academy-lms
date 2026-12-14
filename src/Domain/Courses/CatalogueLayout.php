<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

use Academy\Domain\Exception\ValidationException;

/**
 * Ordered blocks for one CourseVersion public page. Null stored JSON means default.
 */
final class CatalogueLayout
{
    public const SCHEMA_VERSION = 1;
    public const MAX_BLOCKS = 30;

    /**
     * @param list<CatalogueBlock> $blocks
     */
    public function __construct(
        public readonly array $blocks,
    ) {
    }

    public static function default(): self
    {
        $blocks = [];
        foreach (CatalogueBlockType::liveTypes() as $type) {
            $blocks[] = new CatalogueBlock(self::newId(), $type);
        }

        return new self($blocks);
    }

    /**
     * @param array<string, mixed>|null $stored
     */
    public static function fromStored(?array $stored): self
    {
        if ($stored === null || $stored === []) {
            return self::default();
        }

        $rawBlocks = $stored['blocks'] ?? null;
        if (!is_array($rawBlocks)) {
            return self::default();
        }

        $blocks = [];
        $seenLive = [];
        foreach ($rawBlocks as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = trim((string) ($row['type'] ?? ''));
            if (!CatalogueBlockType::isKnown($type)) {
                continue;
            }
            if (CatalogueBlockType::isLive($type)) {
                if (isset($seenLive[$type])) {
                    continue;
                }
                $seenLive[$type] = true;
            }
            $id = self::normaliseId((string) ($row['id'] ?? ''));
            $heading = CatalogueBlockType::isLive($type) ? '' : trim((string) ($row['heading'] ?? ''));
            $body = CatalogueBlockType::isLive($type) ? '' : (string) ($row['body'] ?? '');
            $blocks[] = new CatalogueBlock($id, $type, $heading, $body);
            if (count($blocks) >= self::MAX_BLOCKS) {
                break;
            }
        }

        return $blocks === [] ? self::default() : new self($blocks);
    }

    /**
     * @param mixed $rawBlocks
     */
    public static function fromInput(mixed $rawBlocks, RestrictedHtmlSanitiser $html): self
    {
        if (!is_array($rawBlocks)) {
            throw new ValidationException('Catalogue page layout is required.');
        }

        $blocks = [];
        $seenLive = [];
        foreach ($rawBlocks as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = trim((string) ($row['type'] ?? ''));
            if (!CatalogueBlockType::isKnown($type)) {
                throw new ValidationException('Unknown catalogue section.');
            }
            if (CatalogueBlockType::isLive($type)) {
                if (isset($seenLive[$type])) {
                    throw new ValidationException('Each standard section can only appear once.');
                }
                $seenLive[$type] = true;
                $blocks[] = new CatalogueBlock(self::normaliseId((string) ($row['id'] ?? '')), $type);
            } else {
                $heading = trim((string) ($row['heading'] ?? ''));
                if (mb_strlen($heading) > 120) {
                    throw new ValidationException('Custom section heading must be 120 characters or fewer.');
                }
                $body = $html->sanitise((string) ($row['body'] ?? ''), true);
                if ($heading === '' && $body === '') {
                    throw new ValidationException('A custom section needs a heading or some text.');
                }
                $blocks[] = new CatalogueBlock(
                    self::normaliseId((string) ($row['id'] ?? '')),
                    CatalogueBlockType::HTML,
                    $heading,
                    $body,
                );
            }
            if (count($blocks) > self::MAX_BLOCKS) {
                throw new ValidationException('The catalogue page can have at most ' . (string) self::MAX_BLOCKS . ' sections.');
            }
        }

        if ($blocks === []) {
            throw new ValidationException('Add at least one section to the catalogue page.');
        }

        return new self($blocks);
    }

    /**
     * @return array{v: int, blocks: list<array{id: string, type: string, heading: string, body: string}>}
     */
    public function toArray(): array
    {
        $blocks = [];
        foreach ($this->blocks as $block) {
            $blocks[] = $block->toArray();
        }

        return ['v' => self::SCHEMA_VERSION, 'blocks' => $blocks];
    }

    public function hasType(string $type): bool
    {
        foreach ($this->blocks as $block) {
            if ($block->type === $type) {
                return true;
            }
        }

        return false;
    }

    public static function newId(): string
    {
        return 'b' . bin2hex(random_bytes(4));
    }

    private static function normaliseId(string $id): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,32}$/', $id) === 1) {
            return $id;
        }

        return self::newId();
    }
}
