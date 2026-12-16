<?php

declare(strict_types=1);

namespace Academy\Tests\Http;

use Academy\Application\Notifications\TransactionalNotificationDeliveryWorker;
use Academy\Domain\Identity\AuthStage;
use Academy\Domain\Notifications\StaffBroadcastAudienceType;
use Academy\Infrastructure\Notifications\RecordingEmailAdapter;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class StaffBroadcastHttpTest extends TestCase
{
    private string $sessionCookieName;
    private string $csrfCookieName;

    protected function setUp(): void
    {
        if (!DatabaseTestCase::available()) {
            self::markTestSkipped('MySQL is not available.');
        }
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';
        putenv('NOTIFICATION_EMAIL_ADAPTER=recording');
        $_ENV['NOTIFICATION_EMAIL_ADAPTER'] = 'recording';
        DatabaseTestCase::migrate();
        DatabaseTestCase::truncateAllTestTables();

        $cookies = ApplicationFactory::securityConfig('testing')['session']['cookies'];
        $this->sessionCookieName = $cookies['session_name'];
        $this->csrfCookieName = $cookies['csrf_name'];
    }

    protected function tearDown(): void
    {
        putenv('NOTIFICATION_EMAIL_ADAPTER');
        unset($_ENV['NOTIFICATION_EMAIL_ADAPTER'], $_SERVER['NOTIFICATION_EMAIL_ADAPTER']);
        parent::tearDown();
    }

    public function testFinanceAndReviewerCannotOpenCompose(): void
    {
        foreach ([DatabaseTestCase::financeFixture(), DatabaseTestCase::reviewerFixture()] as $user) {
            $boot = DatabaseTestCase::bindSessionForUser($user['user_id'], $user['auth_version'], AuthStage::FULLY_AUTHENTICATED);
            $response = $this->request('GET', '/admin/messages', $boot);
            self::assertSame(403, $response->getStatusCode());
        }
    }

    public function testCourseAdminCannotSendAllLearners(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $learner = DatabaseTestCase::applicantFixture();
        $seeded = DatabaseTestCase::seedPublishedCourse();
        $this->assignCourseScope($admin['user_id'], $seeded['course_id']);
        DatabaseTestCase::seedActiveEnrolment($learner['user_id'], $seeded['course_id'], $seeded['version_id']);

        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $compose = $this->request('GET', '/admin/messages', $boot);
        self::assertSame(200, $compose->getStatusCode());
        self::assertStringNotContainsString('All active learners', (string) $compose->getBody());

        $denied = $this->request('POST', '/admin/messages', $boot, [
            'audience_type' => StaffBroadcastAudienceType::ALL_LEARNERS,
            'course_id' => '',
            'subject' => 'Should fail',
            'body' => 'Course admins cannot blast the whole academy.',
        ]);
        self::assertSame(403, $denied->getStatusCode());
    }

    public function testCourseAdminCanSendToScopedCourseAndLearnerGetsInbox(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $learner = DatabaseTestCase::applicantFixture();
        $seeded = DatabaseTestCase::seedPublishedCourse();
        $this->assignCourseScope($admin['user_id'], $seeded['course_id']);
        DatabaseTestCase::seedActiveEnrolment($learner['user_id'], $seeded['course_id'], $seeded['version_id']);

        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $response = $this->request('POST', '/admin/messages', $boot, [
            'audience_type' => StaffBroadcastAudienceType::COURSE,
            'course_id' => (string) $seeded['course_id'],
            'subject' => 'Batch update for your course',
            'body' => 'Please review the updated timetable for next week.',
        ]);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/admin/messages?sent=1', $response->getHeaderLine('Location'));

        $container = ApplicationFactory::container('testing');
        $container->get(TransactionalNotificationDeliveryWorker::class)->run('staff-broadcast-http', 20);

        /** @var RecordingEmailAdapter $mail */
        $mail = $container->get(RecordingEmailAdapter::class);
        self::assertNotEmpty($mail->recorded());
        self::assertStringContainsString('Batch update for your course', $mail->recorded()[0]->subject);

        $learnerBoot = DatabaseTestCase::bindSessionForUser(
            $learner['user_id'],
            $learner['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $inbox = $this->request('GET', '/notifications', $learnerBoot);
        self::assertSame(200, $inbox->getStatusCode());
        self::assertStringContainsString('Batch update for your course', (string) $inbox->getBody());
    }

    public function testSuperAdminCanSendToAllLearners(): void
    {
        $admin = DatabaseTestCase::superAdminFixture();
        $learner = DatabaseTestCase::applicantFixture();

        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $compose = $this->request('GET', '/admin/messages', $boot);
        self::assertSame(200, $compose->getStatusCode());
        self::assertStringContainsString('All active learners', (string) $compose->getBody());

        $response = $this->request('POST', '/admin/messages', $boot, [
            'audience_type' => StaffBroadcastAudienceType::ALL_LEARNERS,
            'course_id' => '',
            'subject' => 'Academy-wide notice',
            'body' => 'Maintenance window this Sunday evening.',
        ]);
        self::assertSame(303, $response->getStatusCode());

        $pdo = DatabaseTestCase::pdo();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM staff_broadcasts')->fetchColumn();
        self::assertSame(1, $count);
        $recipients = (int) $pdo->query('SELECT recipient_count FROM staff_broadcasts ORDER BY staff_broadcast_id DESC LIMIT 1')->fetchColumn();
        self::assertGreaterThanOrEqual(1, $recipients);

        // Ensure the learner is among recipients (active + verified).
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM staff_broadcast_recipients WHERE user_id = ?',
        );
        $stmt->execute([$learner['user_id']]);
        self::assertSame(1, (int) $stmt->fetchColumn());
    }

    public function testCourseAdminCannotSendOutsideScope(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $learner = DatabaseTestCase::applicantFixture();
        $inScope = DatabaseTestCase::seedPublishedCourse(['master_title' => 'In scope']);
        $outOfScope = DatabaseTestCase::seedPublishedCourse(['master_title' => 'Out of scope']);
        $this->assignCourseScope($admin['user_id'], $inScope['course_id']);
        DatabaseTestCase::seedActiveEnrolment($learner['user_id'], $outOfScope['course_id'], $outOfScope['version_id']);

        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $response = $this->request('POST', '/admin/messages', $boot, [
            'audience_type' => StaffBroadcastAudienceType::COURSE,
            'course_id' => (string) $outOfScope['course_id'],
            'subject' => 'Should fail',
            'body' => 'Outside scope should be rejected.',
        ]);
        self::assertSame(403, $response->getStatusCode());
    }

    private function assignCourseScope(int $adminUserId, int $courseId): void
    {
        $pdo = DatabaseTestCase::pdo();
        $now = gmdate('Y-m-d H:i:s.u');
        $pdo->prepare(
            'INSERT INTO course_admin_scope_assignments (
                admin_user_id, scope_type, course_id, course_version_id, include_future_versions,
                effective_from, effective_to, created_by_user_id, created_at, updated_at
             ) VALUES (
                :admin, :type, :course_id, NULL, 1, :from, NULL, :admin2, :created, :updated
             )',
        )->execute([
            'admin' => $adminUserId,
            'type' => 'course',
            'course_id' => $courseId,
            'from' => $now,
            'admin2' => $adminUserId,
            'created' => $now,
            'updated' => $now,
        ]);
    }

    /**
     * @param array{session: string, csrf: string} $boot
     * @param array<string, string> $body
     */
    private function request(string $method, string $path, array $boot, array $body = []): ResponseInterface
    {
        $request = (new ServerRequest([], [], 'http://localhost' . $path, $method))
            ->withCookieParams([
                $this->sessionCookieName => $boot['session'],
                $this->csrfCookieName => $boot['csrf'],
            ]);
        if ($method !== 'GET') {
            $request = $request->withParsedBody($body + ['_csrf' => $boot['csrf']]);
        }

        return ApplicationFactory::handle($request);
    }
}
