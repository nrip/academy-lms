<?php

declare(strict_types=1);

namespace Academy\Tests\Http;

use Academy\Domain\Identity\AuthStage;
use Academy\Domain\Notifications\TransactionalNotificationEventTypes;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class LearningQuestionHttpTest extends TestCase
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
        DatabaseTestCase::migrate();
        DatabaseTestCase::truncateAllTestTables();

        $cookies = ApplicationFactory::securityConfig('testing')['session']['cookies'];
        $this->sessionCookieName = $cookies['session_name'];
        $this->csrfCookieName = $cookies['csrf_name'];
    }

    public function testLearnerAsksFacultyRespondsAndPeersAreIsolated(): void
    {
        $learner = DatabaseTestCase::applicantFixture();
        $peer = DatabaseTestCase::applicantFixture();
        $faculty = DatabaseTestCase::courseAdminFixture();
        $outsider = DatabaseTestCase::courseAdminFixture();
        $finance = DatabaseTestCase::financeFixture();
        $reviewer = DatabaseTestCase::reviewerFixture();

        $course = DatabaseTestCase::seedPublishedCourseWithCurriculum(['Intro lesson', 'Next lesson']);
        $enrolment = DatabaseTestCase::seedActiveEnrolment(
            $learner['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $peerEnrolment = DatabaseTestCase::seedActiveEnrolment(
            $peer['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $this->assign($faculty['user_id'], (int) $course['course_id']);
        $this->assign($outsider['user_id'], (int) DatabaseTestCase::seedPublishedCourse()['course_id']);

        $enrolmentId = (int) $enrolment['enrolment_id'];
        $contentId = (int) $course['content_ids'][0];
        $learnerBoot = DatabaseTestCase::bindSessionForUser(
            $learner['user_id'],
            $learner['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );

        $item = $this->request('GET', '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId, $learnerBoot);
        self::assertSame(200, $item->getStatusCode());
        self::assertStringContainsString('Ask a question', (string) $item->getBody());
        self::assertStringNotContainsString('Answer', (string) $item->getBody());

        $ask = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions',
            $learnerBoot,
            ['body' => 'How does titration dosing work in this lesson?'],
        );
        self::assertSame(303, $ask->getStatusCode());

        $pdo = DatabaseTestCase::pdo();
        $questionId = (int) $pdo->query('SELECT question_id FROM learning_questions ORDER BY question_id DESC LIMIT 1')->fetchColumn();
        self::assertGreaterThan(0, $questionId);

        $askedEvents = $pdo->prepare(
            'SELECT COUNT(*) FROM outbox_messages WHERE event_type = :type AND idempotency_key = :key',
        );
        $askedEvents->execute([
            'type' => TransactionalNotificationEventTypes::QUESTION_ASKED,
            'key' => TransactionalNotificationEventTypes::QUESTION_ASKED . ':' . $questionId . ':' . $faculty['user_id'],
        ]);
        self::assertSame(1, (int) $askedEvents->fetchColumn());

        $thread = $this->request('GET', '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '?asked=1', $learnerBoot);
        self::assertStringContainsString('Waiting for a response', (string) $thread->getBody());
        self::assertStringContainsString('How does titration dosing work', (string) $thread->getBody());

        $peerBoot = DatabaseTestCase::bindSessionForUser($peer['user_id'], $peer['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $peerItem = $this->request(
            'GET',
            '/learning/enrolments/' . (int) $peerEnrolment['enrolment_id'] . '/items/' . $contentId,
            $peerBoot,
        );
        self::assertStringNotContainsString('How does titration dosing work', (string) $peerItem->getBody());

        $facultyBoot = DatabaseTestCase::bindSessionForUser(
            $faculty['user_id'],
            $faculty['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $facultyHome = $this->request('GET', '/faculty', $facultyBoot);
        self::assertSame(200, $facultyHome->getStatusCode());
        $facultyHomeBody = (string) $facultyHome->getBody();
        self::assertStringContainsString('Intro lesson', $facultyHomeBody);
        self::assertStringContainsString('/faculty/questions/' . $questionId, $facultyHomeBody);

        $detail = $this->request('GET', '/faculty/questions/' . $questionId, $facultyBoot);
        self::assertSame(200, $detail->getStatusCode());
        $detailBody = (string) $detail->getBody();
        self::assertStringContainsString('Intro lesson', $detailBody);
        self::assertStringContainsString('Response', $detailBody);
        self::assertStringNotContainsString('Answer', $detailBody);

        $respond = $this->request(
            'POST',
            '/faculty/questions/' . $questionId . '/responses',
            $facultyBoot,
            ['body' => 'Start low and titrate carefully as discussed in the lesson.'],
        );
        self::assertSame(303, $respond->getStatusCode());

        $second = $this->request(
            'POST',
            '/faculty/questions/' . $questionId . '/responses',
            $facultyBoot,
            ['body' => 'Also review the accompanying notes.'],
        );
        self::assertSame(303, $second->getStatusCode());
        self::assertSame(
            2,
            (int) $pdo->query('SELECT COUNT(*) FROM learning_question_responses WHERE question_id = ' . $questionId)->fetchColumn(),
        );

        $respondedEvents = (int) $pdo->query(
            "SELECT COUNT(*) FROM outbox_messages WHERE event_type = '"
            . TransactionalNotificationEventTypes::QUESTION_RESPONDED . "'",
        )->fetchColumn();
        self::assertSame(2, $respondedEvents);

        $learnerView = $this->request('GET', '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId, $learnerBoot);
        $learnerBody = (string) $learnerView->getBody();
        self::assertStringContainsString('Responded', $learnerBody);
        self::assertStringContainsString('Start low and titrate', $learnerBody);
        self::assertStringContainsString('Also review the accompanying notes', $learnerBody);

        $outsiderBoot = DatabaseTestCase::bindSessionForUser(
            $outsider['user_id'],
            $outsider['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        self::assertSame(403, $this->request('GET', '/faculty/questions/' . $questionId, $outsiderBoot)->getStatusCode());

        $financeBoot = DatabaseTestCase::bindSessionForUser(
            $finance['user_id'],
            $finance['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        self::assertSame(403, $this->request('GET', '/faculty/questions/' . $questionId, $financeBoot)->getStatusCode());

        $reviewerBoot = DatabaseTestCase::bindSessionForUser(
            $reviewer['user_id'],
            $reviewer['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        self::assertSame(403, $this->request('GET', '/faculty/questions/' . $questionId, $reviewerBoot)->getStatusCode());
    }

    public function testClassmatesAudienceIsVisibleToPeersAndAcademyStaysPrivate(): void
    {
        $learner = DatabaseTestCase::applicantFixture();
        $peer = DatabaseTestCase::applicantFixture();
        $faculty = DatabaseTestCase::courseAdminFixture();

        $course = DatabaseTestCase::seedPublishedCourseWithCurriculum(['Intro lesson']);
        $enrolment = DatabaseTestCase::seedActiveEnrolment(
            $learner['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $peerEnrolment = DatabaseTestCase::seedActiveEnrolment(
            $peer['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $this->assign($faculty['user_id'], (int) $course['course_id']);

        $enrolmentId = (int) $enrolment['enrolment_id'];
        $peerEnrolmentId = (int) $peerEnrolment['enrolment_id'];
        $contentId = (int) $course['content_ids'][0];
        $learnerBoot = DatabaseTestCase::bindSessionForUser(
            $learner['user_id'],
            $learner['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $peerBoot = DatabaseTestCase::bindSessionForUser(
            $peer['user_id'],
            $peer['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $facultyBoot = DatabaseTestCase::bindSessionForUser(
            $faculty['user_id'],
            $faculty['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );

        $item = $this->request('GET', '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId, $learnerBoot);
        $itemBody = (string) $item->getBody();
        self::assertStringContainsString('Ask classmates', $itemBody);
        self::assertStringContainsString('Ask the academy', $itemBody);
        self::assertStringContainsString('Visible to you and the assigned course instructor(s).', $itemBody);

        $classmatesAsk = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions',
            $learnerBoot,
            [
                'body' => 'Can classmates see this titration question?',
                'audience' => 'classmates',
            ],
        );
        self::assertSame(303, $classmatesAsk->getStatusCode());

        $pdo = DatabaseTestCase::pdo();
        $classmatesId = (int) $pdo->query(
            "SELECT question_id FROM learning_questions WHERE audience = 'classmates' ORDER BY question_id DESC LIMIT 1",
        )->fetchColumn();
        self::assertGreaterThan(0, $classmatesId);

        $peerSees = $this->request(
            'GET',
            '/learning/enrolments/' . $peerEnrolmentId . '/items/' . $contentId,
            $peerBoot,
        );
        $peerBody = (string) $peerSees->getBody();
        self::assertStringContainsString('Can classmates see this titration question?', $peerBody);
        self::assertStringContainsString('Ask classmates', $peerBody);
        self::assertStringContainsString('Visible to students and instructors in this course.', $peerBody);
        self::assertStringNotContainsString('Close question', $peerBody);

        $facultyHome = (string) $this->request('GET', '/faculty', $facultyBoot)->getBody();
        self::assertStringContainsString('/faculty/questions/' . $classmatesId, $facultyHome);

        $academyAsk = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions',
            $learnerBoot,
            [
                'body' => 'When does my certificate get issued by the academy?',
                'audience' => 'academy',
                'category' => 'certificate',
            ],
        );
        self::assertSame(303, $academyAsk->getStatusCode());

        $academyId = (int) $pdo->query(
            "SELECT question_id FROM learning_questions WHERE audience = 'academy' ORDER BY question_id DESC LIMIT 1",
        )->fetchColumn();
        self::assertGreaterThan(0, $academyId);

        $askedEvents = $pdo->prepare(
            'SELECT COUNT(*) FROM outbox_messages WHERE event_type = :type AND aggregate_id = :id',
        );
        $askedEvents->execute([
            'type' => TransactionalNotificationEventTypes::QUESTION_ASKED,
            'id' => (string) $academyId,
        ]);
        self::assertSame(0, (int) $askedEvents->fetchColumn());

        $peerAfterAcademy = (string) $this->request(
            'GET',
            '/learning/enrolments/' . $peerEnrolmentId . '/items/' . $contentId,
            $peerBoot,
        )->getBody();
        self::assertStringNotContainsString('When does my certificate get issued by the academy?', $peerAfterAcademy);

        $learnerSeesOwnAcademy = (string) $this->request(
            'GET',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId,
            $learnerBoot,
        )->getBody();
        self::assertStringContainsString('When does my certificate get issued by the academy?', $learnerSeesOwnAcademy);
        self::assertStringContainsString('Ask the academy', $learnerSeesOwnAcademy);

        $facultyAfter = (string) $this->request('GET', '/faculty', $facultyBoot)->getBody();
        self::assertStringNotContainsString('/faculty/questions/' . $academyId, $facultyAfter);
    }

    public function testPeerCanReplyAndAskerMarksHelpfulWhileFinanceIsDenied(): void
    {
        $learner = DatabaseTestCase::applicantFixture();
        $peer = DatabaseTestCase::applicantFixture();
        $outsider = DatabaseTestCase::applicantFixture();
        $finance = DatabaseTestCase::financeFixture();

        $course = DatabaseTestCase::seedPublishedCourseWithCurriculum(['Intro lesson']);
        $otherCourse = DatabaseTestCase::seedPublishedCourseWithCurriculum(['Other lesson']);
        $enrolment = DatabaseTestCase::seedActiveEnrolment(
            $learner['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $peerEnrolment = DatabaseTestCase::seedActiveEnrolment(
            $peer['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $outsiderEnrolment = DatabaseTestCase::seedActiveEnrolment(
            $outsider['user_id'],
            $otherCourse['course_id'],
            $otherCourse['version_id'],
        );

        $enrolmentId = (int) $enrolment['enrolment_id'];
        $peerEnrolmentId = (int) $peerEnrolment['enrolment_id'];
        $contentId = (int) $course['content_ids'][0];
        $learnerBoot = DatabaseTestCase::bindSessionForUser(
            $learner['user_id'],
            $learner['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $peerBoot = DatabaseTestCase::bindSessionForUser(
            $peer['user_id'],
            $peer['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $outsiderBoot = DatabaseTestCase::bindSessionForUser(
            $outsider['user_id'],
            $outsider['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $financeBoot = DatabaseTestCase::bindSessionForUser(
            $finance['user_id'],
            $finance['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );

        $ask = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions',
            $learnerBoot,
            [
                'body' => 'How do classmates explain titration here?',
                'audience' => 'classmates',
            ],
        );
        self::assertSame(303, $ask->getStatusCode());

        $pdo = DatabaseTestCase::pdo();
        $questionId = (int) $pdo->query(
            "SELECT question_id FROM learning_questions WHERE audience = 'classmates' ORDER BY question_id DESC LIMIT 1",
        )->fetchColumn();
        self::assertGreaterThan(0, $questionId);

        $peerSeesReplyForm = (string) $this->request(
            'GET',
            '/learning/enrolments/' . $peerEnrolmentId . '/items/' . $contentId,
            $peerBoot,
        )->getBody();
        self::assertStringContainsString('Reply as a classmate', $peerSeesReplyForm);

        $reply = $this->request(
            'POST',
            '/learning/enrolments/' . $peerEnrolmentId . '/items/' . $contentId . '/questions/' . $questionId . '/peer-responses',
            $peerBoot,
            ['body' => 'Start with the titration section in this lesson.'],
        );
        self::assertSame(303, $reply->getStatusCode());

        $responseId = (int) $pdo->query(
            'SELECT response_id FROM learning_question_responses WHERE question_id = ' . $questionId . ' ORDER BY response_id DESC LIMIT 1',
        )->fetchColumn();
        self::assertGreaterThan(0, $responseId);
        self::assertSame(
            'classmate',
            (string) $pdo->query(
                'SELECT author_role FROM learning_question_responses WHERE response_id = ' . $responseId,
            )->fetchColumn(),
        );

        $peerEvents = $pdo->prepare(
            'SELECT COUNT(*) FROM outbox_messages WHERE event_type = :type AND idempotency_key = :key',
        );
        $peerEvents->execute([
            'type' => TransactionalNotificationEventTypes::QUESTION_PEER_REPLIED,
            'key' => TransactionalNotificationEventTypes::QUESTION_PEER_REPLIED . ':' . $questionId . ':' . $responseId,
        ]);
        self::assertSame(1, (int) $peerEvents->fetchColumn());

        $outsiderReply = $this->request(
            'POST',
            '/learning/enrolments/' . (int) $outsiderEnrolment['enrolment_id'] . '/items/' . $contentId . '/questions/' . $questionId . '/peer-responses',
            $outsiderBoot,
            ['body' => 'I am not on this course.'],
        );
        self::assertContains($outsiderReply->getStatusCode(), [403, 404, 422]);

        $financeReply = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions/' . $questionId . '/peer-responses',
            $financeBoot,
            ['body' => 'Finance should not reply.'],
        );
        self::assertSame(403, $financeReply->getStatusCode());

        $askerView = (string) $this->request(
            'GET',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId,
            $learnerBoot,
        )->getBody();
        self::assertStringContainsString('Start with the titration section', $askerView);
        self::assertStringContainsString('Mark helpful', $askerView);
        self::assertStringContainsString('Classmate', $askerView);

        $mark = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions/' . $questionId . '/responses/' . $responseId . '/helpful',
            $learnerBoot,
        );
        self::assertSame(303, $mark->getStatusCode());
        self::assertSame(
            $responseId,
            (int) $pdo->query(
                'SELECT helpful_response_id FROM learning_questions WHERE question_id = ' . $questionId,
            )->fetchColumn(),
        );

        $secondPeer = DatabaseTestCase::applicantFixture();
        $secondPeerEnrolment = DatabaseTestCase::seedActiveEnrolment(
            $secondPeer['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $secondBoot = DatabaseTestCase::bindSessionForUser(
            $secondPeer['user_id'],
            $secondPeer['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $secondReply = $this->request(
            'POST',
            '/learning/enrolments/' . (int) $secondPeerEnrolment['enrolment_id'] . '/items/' . $contentId . '/questions/' . $questionId . '/peer-responses',
            $secondBoot,
            ['body' => 'Another classmate view on titration.'],
        );
        self::assertSame(303, $secondReply->getStatusCode());
        $secondResponseId = (int) $pdo->query(
            'SELECT response_id FROM learning_question_responses WHERE question_id = ' . $questionId . ' ORDER BY response_id DESC LIMIT 1',
        )->fetchColumn();

        $secondMark = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions/' . $questionId . '/responses/' . $secondResponseId . '/helpful',
            $learnerBoot,
        );
        self::assertSame(409, $secondMark->getStatusCode());
    }

    public function testAcademyAudienceGoesToStaffInboxAndFinanceIsDenied(): void
    {
        $learner = DatabaseTestCase::applicantFixture();
        $staff = DatabaseTestCase::superAdminFixture();
        $finance = DatabaseTestCase::financeFixture();
        $faculty = DatabaseTestCase::courseAdminFixture();

        $course = DatabaseTestCase::seedPublishedCourseWithCurriculum(['Intro lesson']);
        $enrolment = DatabaseTestCase::seedActiveEnrolment(
            $learner['user_id'],
            $course['course_id'],
            $course['version_id'],
        );
        $this->assign($faculty['user_id'], (int) $course['course_id']);

        $enrolmentId = (int) $enrolment['enrolment_id'];
        $contentId = (int) $course['content_ids'][0];
        $learnerBoot = DatabaseTestCase::bindSessionForUser(
            $learner['user_id'],
            $learner['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $staffBoot = DatabaseTestCase::bindSessionForUser(
            $staff['user_id'],
            $staff['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $financeBoot = DatabaseTestCase::bindSessionForUser(
            $finance['user_id'],
            $finance['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );
        $facultyBoot = DatabaseTestCase::bindSessionForUser(
            $faculty['user_id'],
            $faculty['auth_version'],
            AuthStage::FULLY_AUTHENTICATED,
        );

        $ask = $this->request(
            'POST',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/questions',
            $learnerBoot,
            [
                'body' => 'When will my certificate be ready after I finish?',
                'audience' => 'academy',
                'category' => 'certificate',
            ],
        );
        self::assertSame(303, $ask->getStatusCode());

        $pdo = DatabaseTestCase::pdo();
        $questionId = (int) $pdo->query(
            "SELECT question_id FROM learning_questions WHERE audience = 'academy' ORDER BY question_id DESC LIMIT 1",
        )->fetchColumn();
        self::assertGreaterThan(0, $questionId);
        self::assertSame(
            'certificate',
            (string) $pdo->query('SELECT category FROM learning_questions WHERE question_id = ' . $questionId)->fetchColumn(),
        );

        $askedEvents = $pdo->prepare(
            'SELECT COUNT(*) FROM outbox_messages WHERE event_type = :type AND idempotency_key = :key',
        );
        $askedEvents->execute([
            'type' => TransactionalNotificationEventTypes::QUESTION_ASKED,
            'key' => TransactionalNotificationEventTypes::QUESTION_ASKED . ':' . $questionId . ':' . $staff['user_id'],
        ]);
        self::assertSame(1, (int) $askedEvents->fetchColumn());

        $facultyHome = (string) $this->request('GET', '/faculty', $facultyBoot)->getBody();
        self::assertStringNotContainsString('/faculty/questions/' . $questionId, $facultyHome);

        $inbox = $this->request('GET', '/admin/academy-questions', $staffBoot);
        self::assertSame(200, $inbox->getStatusCode());
        $inboxBody = (string) $inbox->getBody();
        self::assertStringContainsString('Ask the academy', $inboxBody);
        self::assertStringContainsString('/admin/academy-questions/' . $questionId, $inboxBody);
        self::assertStringContainsString('Certificate', $inboxBody);

        self::assertSame(403, $this->request('GET', '/admin/academy-questions', $financeBoot)->getStatusCode());
        self::assertSame(403, $this->request('GET', '/admin/academy-questions/' . $questionId, $financeBoot)->getStatusCode());

        $respond = $this->request(
            'POST',
            '/admin/academy-questions/' . $questionId . '/responses',
            $staffBoot,
            ['body' => 'Certificates issue after completion checks finish.'],
        );
        self::assertSame(303, $respond->getStatusCode());

        $responseId = (int) $pdo->query(
            'SELECT response_id FROM learning_question_responses WHERE question_id = ' . $questionId . ' ORDER BY response_id DESC LIMIT 1',
        )->fetchColumn();
        $academyEvents = $pdo->prepare(
            'SELECT COUNT(*) FROM outbox_messages WHERE event_type = :type AND idempotency_key = :key',
        );
        $academyEvents->execute([
            'type' => TransactionalNotificationEventTypes::QUESTION_ACADEMY_REPLIED,
            'key' => TransactionalNotificationEventTypes::QUESTION_ACADEMY_REPLIED . ':' . $questionId . ':' . $responseId,
        ]);
        self::assertSame(1, (int) $academyEvents->fetchColumn());

        $learnerView = (string) $this->request(
            'GET',
            '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId,
            $learnerBoot,
        )->getBody();
        self::assertStringContainsString('Certificates issue after completion checks finish.', $learnerView);
        self::assertStringContainsString('Certificate', $learnerView);
    }

    private function assign(int $adminUserId, int $courseId): void
    {
        $now = gmdate('Y-m-d H:i:s.u');
        DatabaseTestCase::pdo()->prepare(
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
