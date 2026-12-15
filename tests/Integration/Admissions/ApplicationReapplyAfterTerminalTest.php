<?php

declare(strict_types=1);

namespace Academy\Tests\Integration\Admissions;

use Academy\Application\Admissions\DraftApplicationService;
use Academy\Domain\Admissions\ApplicationStatus;
use Academy\Domain\Exception\ConflictException;
use Academy\Domain\Identity\AuthStage;
use Academy\Domain\Security\AuthContext;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\TestCase;

final class ApplicationReapplyAfterTerminalTest extends TestCase
{
    protected function setUp(): void
    {
        if (!DatabaseTestCase::available()) {
            self::markTestSkipped('MySQL is not available.');
        }
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';
        DatabaseTestCase::migrate();
        DatabaseTestCase::truncateAllTestTables();
    }

    public function testRejectedApplicationAllowsNewDraftForSameBatch(): void
    {
        $seeded = DatabaseTestCase::seedPublishedCatalogue();
        $user = DatabaseTestCase::applicantFixture();
        $auth = AuthContext::authenticated(
            userId: $user['user_id'],
            sessionId: 1,
            authStage: AuthStage::FULLY_AUTHENTICATED,
            authVersion: $user['auth_version'],
            hasPrivilegedRole: false,
            accountStatus: 'active',
        );

        $container = ApplicationFactory::container('testing');
        /** @var DraftApplicationService $drafts */
        $drafts = $container->get(DraftApplicationService::class);
        $first = $drafts->createDraft($auth, $seeded['batch_id']);

        $pdo = DatabaseTestCase::pdo();
        $pdo->prepare(
            'UPDATE applications SET status = ?, updated_at = UTC_TIMESTAMP(6) WHERE application_id = ?',
        )->execute([ApplicationStatus::REJECTED, $first->applicationId]);

        $second = $drafts->createDraft($auth, $seeded['batch_id']);

        self::assertNotSame($first->applicationId, $second->applicationId);
        self::assertSame(ApplicationStatus::DRAFT, $second->status);
        self::assertSame($seeded['batch_id'], $second->batchId);

        $count = $pdo->prepare('SELECT COUNT(*) FROM applications WHERE user_id = ? AND batch_id = ?');
        $count->execute([$user['user_id'], $seeded['batch_id']]);
        self::assertSame(2, (int) $count->fetchColumn());
    }

    public function testUnderReviewStillBlocksSecondDraft(): void
    {
        $seeded = DatabaseTestCase::seedPublishedCatalogue();
        $user = DatabaseTestCase::applicantFixture();
        $auth = AuthContext::authenticated(
            userId: $user['user_id'],
            sessionId: 1,
            authStage: AuthStage::FULLY_AUTHENTICATED,
            authVersion: $user['auth_version'],
            hasPrivilegedRole: false,
            accountStatus: 'active',
        );

        $container = ApplicationFactory::container('testing');
        /** @var DraftApplicationService $drafts */
        $drafts = $container->get(DraftApplicationService::class);
        $first = $drafts->createDraft($auth, $seeded['batch_id']);

        $pdo = DatabaseTestCase::pdo();
        $pdo->prepare(
            'UPDATE applications SET status = ?, updated_at = UTC_TIMESTAMP(6) WHERE application_id = ?',
        )->execute([ApplicationStatus::UNDER_REVIEW, $first->applicationId]);

        $this->expectException(ConflictException::class);
        $drafts->createDraft($auth, $seeded['batch_id']);
    }

    public function testAdmittedStillBlocksSecondDraft(): void
    {
        $seeded = DatabaseTestCase::seedPublishedCatalogue();
        $user = DatabaseTestCase::applicantFixture();
        $auth = AuthContext::authenticated(
            userId: $user['user_id'],
            sessionId: 1,
            authStage: AuthStage::FULLY_AUTHENTICATED,
            authVersion: $user['auth_version'],
            hasPrivilegedRole: false,
            accountStatus: 'active',
        );

        $container = ApplicationFactory::container('testing');
        /** @var DraftApplicationService $drafts */
        $drafts = $container->get(DraftApplicationService::class);
        $first = $drafts->createDraft($auth, $seeded['batch_id']);

        $pdo = DatabaseTestCase::pdo();
        $pdo->prepare(
            'UPDATE applications SET status = ?, updated_at = UTC_TIMESTAMP(6) WHERE application_id = ?',
        )->execute([ApplicationStatus::ADMITTED, $first->applicationId]);

        $this->expectException(ConflictException::class);
        $drafts->createDraft($auth, $seeded['batch_id']);
    }
}
