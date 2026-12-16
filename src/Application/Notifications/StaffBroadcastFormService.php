<?php

declare(strict_types=1);

namespace Academy\Application\Notifications;

use Academy\Application\Courses\CourseAdminQueryService;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Courses\Course;
use Academy\Domain\Courses\CourseRepository;
use Academy\Domain\Notifications\StaffBroadcast;
use Academy\Domain\Notifications\StaffBroadcastRepository;
use Academy\Domain\Security\AuthContext;

final class StaffBroadcastFormService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly CourseAdminQueryService $courseAdmin,
        private readonly CourseRepository $courses,
        private readonly StaffBroadcastRepository $broadcasts,
    ) {
    }

    /**
     * @return array{
     *   can_send_all: bool,
     *   courses: list<Course>,
     *   recent: list<StaffBroadcast>
     * }
     */
    public function composeContext(AuthContext $auth): array
    {
        $this->authorization->require($auth, 'notification.broadcast.send');
        $canSendAll = $this->authorization->check($auth, 'notification.broadcast.send_all');

        $courseList = $canSendAll
            ? $this->courses->listActive()
            : $this->courseAdmin->listAssignedCourses($auth);

        return [
            'can_send_all' => $canSendAll,
            'courses' => $courseList,
            'recent' => $this->broadcasts->listRecentForActor((int) $auth->userId, 20),
        ];
    }
}
