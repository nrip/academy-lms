<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Application\Admissions;

use Academy\Application\Admissions\ApplicationSubmissionBlockerPresenter;
use PHPUnit\Framework\TestCase;

final class ApplicationSubmissionBlockerPresenterTest extends TestCase
{
    public function testKnownBlockersUseFriendlyLabelsAndActions(): void
    {
        $mobile = ApplicationSubmissionBlockerPresenter::present('mobile_unverified', 14);
        self::assertSame('Verify your mobile number', $mobile['label']);
        self::assertSame('/verify-mobile', $mobile['href']);
        self::assertSame('Verify mobile', $mobile['action']);

        $declaration = ApplicationSubmissionBlockerPresenter::present('declaration_required', 14);
        self::assertSame('/applications/14/edit', $declaration['href']);

        $profile = ApplicationSubmissionBlockerPresenter::present('profile_incomplete', 14);
        self::assertSame('/profile', $profile['href']);
    }

    public function testDocumentBlockersLinkToRequirementAnchor(): void
    {
        $missing = ApplicationSubmissionBlockerPresenter::present('document_missing:9', 14);
        self::assertSame('Upload a required document', $missing['label']);
        self::assertSame('/applications/14/documents#requirement-9', $missing['href']);
    }

    public function testUnknownBlockerFallsBackSafely(): void
    {
        $unknown = ApplicationSubmissionBlockerPresenter::present('custom_future_blocker', 14);
        self::assertStringContainsString('submission requirement', strtolower($unknown['label']));
        self::assertSame('/applications/14', $unknown['href']);
    }
}
