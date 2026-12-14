<?php

declare(strict_types=1);

namespace Academy\Domain\Courses;

/**
 * Turns stored catalogue copy into escaped HTML for templates.
 * Plain text keeps line breaks; HTML is re-sanitised on output.
 */
final class CatalogueCopyHtml
{
    public function __construct(
        private readonly RestrictedHtmlSanitiser $html = new RestrictedHtmlSanitiser(),
    ) {
    }

    public function toSafeHtml(string $stored): string
    {
        $trimmed = trim($stored);
        if ($trimmed === '') {
            return '';
        }

        if ($trimmed !== strip_tags($trimmed)) {
            try {
                return $this->html->sanitise($trimmed);
            } catch (\Throwable) {
                return nl2br(htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
            }
        }

        return nl2br(htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }
}
