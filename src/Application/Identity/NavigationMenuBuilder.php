<?php

declare(strict_types=1);

namespace Academy\Application\Identity;

use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Identity\AccountStatus;
use Academy\Domain\Notifications\InAppNotificationRepository;
use Academy\Domain\Security\AuthContext;

/**
 * Permission-based navigation for the authenticated shell.
 * Shows only links the caller is authorized to use.
 */
final class NavigationMenuBuilder
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly ?InAppNotificationRepository $inbox = null,
    ) {
    }

    /**
     * @return list<array{label: string, href: string, method?: string, badge?: int}>
     */
    public function build(?AuthContext $auth): array
    {
        if ($auth === null || !$auth->authenticated || $auth->userId === null) {
            return [
                ['label' => 'Courses', 'href' => '/courses'],
                ['label' => 'Sign in', 'href' => '/login'],
            ];
        }

        $items = [];

        if ($auth->accountStatus === AccountStatus::ACTIVE) {
            // Public catalogue is readable without a dedicated permission; show to learners.
            if ($this->authorization->check($auth, 'dashboard.view_own')) {
                $items[] = ['label' => 'Courses', 'href' => PostLoginDestinationResolver::COURSES];
                $items[] = ['label' => 'My Applications', 'href' => PostLoginDestinationResolver::LEARNER_DASHBOARD];
                $updates = ['label' => 'Updates', 'href' => '/notifications'];
                $unread = $this->unreadCount($auth->userId);
                if ($unread > 0) {
                    $updates['badge'] = $unread;
                }
                $items[] = $updates;
            }
            if ($this->authorization->check($auth, 'profile.personal.view_own')
                && $this->authorization->check($auth, 'dashboard.view_own')
            ) {
                $items[] = ['label' => 'Profile', 'href' => PostLoginDestinationResolver::PROFILE];
            }
            if ($this->authorization->check($auth, 'reviewer.queue.view')) {
                $items[] = ['label' => 'Reviewer Queue', 'href' => PostLoginDestinationResolver::REVIEWER_QUEUE];
            }
            if ($this->authorization->check($auth, 'finance.payment.view')) {
                $items[] = ['label' => 'Payments', 'href' => PostLoginDestinationResolver::FINANCE_PAYMENTS];
            }
            if ($this->authorization->check($auth, 'finance.payment.reconcile')) {
                $items[] = ['label' => 'Reconciliation', 'href' => PostLoginDestinationResolver::FINANCE_RECONCILIATION];
            }
            if ($this->authorization->check($auth, 'notification.view')) {
                $items[] = ['label' => 'Notifications', 'href' => PostLoginDestinationResolver::NOTIFICATION_OPS];
            }
            if ($this->authorization->check($auth, 'learning.question.respond_academy')) {
                $items[] = ['label' => 'Academy Q&A', 'href' => '/admin/academy-questions'];
            }
            if ($this->authorization->check($auth, 'notification.broadcast.send')) {
                $items[] = ['label' => 'Message learners', 'href' => '/admin/messages'];
            }
            if ($this->authorization->check($auth, 'course.view_assigned')) {
                $items[] = ['label' => 'Faculty', 'href' => PostLoginDestinationResolver::FACULTY_HOME];
                $items[] = ['label' => 'Course Admin', 'href' => PostLoginDestinationResolver::COURSE_ADMIN];
            }
            if ($this->authorization->check($auth, 'course.admin.scope.assign')) {
                $items[] = ['label' => 'Course Admin scope', 'href' => '/admin/course-admin-scopes'];
            }
        }

        $items[] = ['label' => 'Logout', 'href' => '/logout', 'method' => 'post'];

        return $items;
    }

    private function unreadCount(int $userId): int
    {
        if ($this->inbox === null) {
            return 0;
        }

        return max(0, $this->inbox->countUnread($userId));
    }
}
