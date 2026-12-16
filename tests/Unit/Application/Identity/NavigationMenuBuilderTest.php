<?php

declare(strict_types=1);

namespace Academy\Tests\Unit\Application\Identity;

use Academy\Application\Identity\NavigationMenuBuilder;
use Academy\Application\Identity\PostLoginDestinationResolver;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Identity\AccountStatus;
use Academy\Domain\Identity\AuthStage;
use Academy\Domain\Notifications\InAppNotification;
use Academy\Domain\Notifications\InAppNotificationRepository;
use Academy\Domain\Notifications\LearnerInboxCopy;
use Academy\Domain\RBAC\PermissionRepository;
use Academy\Domain\Security\AuthContext;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class NavigationMenuBuilderTest extends TestCase
{
    public function testLearnerNav(): void
    {
        $items = $this->builder(['dashboard.view_own', 'profile.personal.view_own'])->build($this->auth());
        $labels = array_column($items, 'label');

        self::assertSame(['Courses', 'My Applications', 'Updates', 'Profile', 'Logout'], $labels);
        self::assertSame(PostLoginDestinationResolver::LEARNER_DASHBOARD, $items[1]['href']);
        self::assertArrayNotHasKey('badge', $items[2]);
    }

    public function testLearnerUpdatesNavShowsUnreadBadge(): void
    {
        $items = $this->builder(
            ['dashboard.view_own', 'profile.personal.view_own'],
            unread: 3,
        )->build($this->auth());

        self::assertSame('Updates', $items[2]['label']);
        self::assertSame(3, $items[2]['badge'] ?? null);
    }

    public function testFinanceNav(): void
    {
        $labels = array_column(
            $this->builder(['finance.payment.view', 'finance.payment.reconcile'])->build($this->auth()),
            'label',
        );
        self::assertSame(['Payments', 'Reconciliation', 'Logout'], $labels);
    }

    public function testReviewerNav(): void
    {
        $labels = array_column(
            $this->builder(['reviewer.queue.view'])->build($this->auth()),
            'label',
        );
        self::assertSame(['Reviewer Queue', 'Logout'], $labels);
    }

    public function testCourseAdminNav(): void
    {
        $labels = array_column(
            $this->builder(['course.view_assigned', 'course.create'])->build($this->auth()),
            'label',
        );
        self::assertSame(['Faculty', 'Course Admin', 'Logout'], $labels);
    }

    public function testBroadcastPermissionAddsMessageLearnersNav(): void
    {
        $labels = array_column(
            $this->builder(['notification.broadcast.send', 'course.view_assigned'])->build($this->auth()),
            'label',
        );
        self::assertSame(['Message learners', 'Faculty', 'Course Admin', 'Logout'], $labels);
    }

    /**
     * @param list<string> $keys
     */
    private function builder(array $keys, int $unread = 0): NavigationMenuBuilder
    {
        $repo = new class ($keys) implements PermissionRepository {
            public function listUserIdsWithPermission(string $permissionKey): array
            {
                return [];
            }

            /** @param list<string> $keys */
            public function __construct(private readonly array $keys)
            {
            }

            public function permissionKeysForUser(int $userId): array
            {
                unset($userId);

                return $this->keys;
            }

            public function permissionKeysForRoleKey(string $roleKey): array
            {
                unset($roleKey);

                return $this->keys;
            }
        };

        $inbox = new class ($unread) implements InAppNotificationRepository {
            public function __construct(private readonly int $unread)
            {
            }

            public function record(LearnerInboxCopy $copy, DateTimeImmutable $now): void
            {
                unset($copy, $now);
            }

            public function listForUser(int $userId, int $limit): array
            {
                unset($userId, $limit);

                return [];
            }

            public function countUnread(int $userId): int
            {
                unset($userId);

                return $this->unread;
            }

            public function findForUser(int $id, int $userId): ?InAppNotification
            {
                unset($id, $userId);

                return null;
            }

            public function markRead(int $id, int $userId, DateTimeImmutable $now): bool
            {
                unset($id, $userId, $now);

                return false;
            }
        };

        return new NavigationMenuBuilder(new AuthorizationService($repo), $inbox);
    }

    private function auth(): AuthContext
    {
        return AuthContext::authenticated(
            userId: 1,
            sessionId: 1,
            authStage: AuthStage::FULLY_AUTHENTICATED,
            authVersion: 1,
            hasPrivilegedRole: true,
            accountStatus: AccountStatus::ACTIVE,
        );
    }
}
