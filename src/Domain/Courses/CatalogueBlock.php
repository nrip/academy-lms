<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

final class CatalogueBlock
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $heading = '',
        public readonly string $body = '',
    ) {
    }

    /**
     * @return array{id: string, type: string, heading: string, body: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'heading' => $this->heading,
            'body' => $this->body,
        ];
    }
}
