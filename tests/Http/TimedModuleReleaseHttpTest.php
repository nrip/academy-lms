<?php

declare(strict_types=1);

namespace Academy\Tests\Http;

use Academy\Domain\Courses\ContentCompletionRule;
use Academy\Domain\Courses\ContentItemType;
use Academy\Domain\Courses\CourseVersionStatus;
use Academy\Domain\Courses\ModuleReleaseRule;
use Academy\Domain\Identity\AuthStage;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Time-based chapter release (SRS REQ-MOD-3 "N days after enrolment activation").
 */
final class TimedModuleReleaseHttpTest extends TestCase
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

        $cookies = ApplicationFactory::securityConfig('testing')['session']['cookies'];
        $this->sessionCookieName = $cookies['session_name'];
        $this->csrfCookieName = $cookies['csrf_name'];
    }

    public function testCourseAdminCanDesignTimedChaptersAndInvalidInputIsRejected(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);

        $suffix = bin2hex(random_bytes(3));
        $create = $this->request('POST', '/admin/courses', $boot, [
            'course_code' => 'TMR-' . strtoupper($suffix),
            'slug' => 'timed-' . $suffix,
            'master_title' => 'Six Month Programme ' . $suffix,
        ]);
        self::assertSame(303, $create->getStatusCode());
        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $create->getHeaderLine('Location'), $m);
        $courseId = (int) $m[1];
        $versionId = (int) $m[2];
        $modulesPath = '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules';

        $first = $this->request('POST', $modulesPath, $boot, [
            'title' => 'Month 1',
            'release_rule' => 'immediate',
            'release_day' => '99',
            'mandatory_flag' => '1',
        ]);
        self::assertSame(303, $first->getStatusCode());

        $second = $this->request('POST', $modulesPath, $boot, [
            'title' => 'Month 2',
            'release_rule' => 'days_after_start',
            'release_day' => '31',
            'mandatory_flag' => '1',
        ]);
        self::assertSame(303, $second->getStatusCode());

        $missingDay = $this->request('POST', $modulesPath, $boot, [
            'title' => 'Month 3',
            'release_rule' => 'days_after_start',
            'release_day' => '',
        ]);
        self::assertSame(422, $missingDay->getStatusCode());
        self::assertStringContainsString('course day', (string) $missingDay->getBody());

        $zeroDay = $this->request('POST', $modulesPath, $boot, [
            'title' => 'Month 3',
            'release_rule' => 'days_after_start',
            'release_day' => '0',
        ]);
        self::assertSame(422, $zeroDay->getStatusCode());

        $rows = DatabaseTestCase::pdo()->prepare(
            'SELECT title, release_rule, release_day, prerequisite_module_id
             FROM modules WHERE course_version_id = :v ORDER BY sequence',
        );
        $rows->execute(['v' => $versionId]);
        $modules = $rows->fetchAll();
        self::assertCount(2, $modules);
        self::assertSame('immediate', $modules[0]['release_rule']);
        self::assertNull($modules[0]['release_day'], 'A day number is ignored unless the rule is days_after_start.');
        self::assertSame('days_after_start', $modules[1]['release_rule']);
        self::assertSame(31, (int) $modules[1]['release_day']);
        self::assertNull($modules[1]['prerequisite_module_id']);

        $secondModuleId = (int) DatabaseTestCase::pdo()
            ->query("SELECT module_id FROM modules WHERE title = 'Month 2' ORDER BY module_id DESC LIMIT 1")
            ->fetchColumn();
        $edit = $this->request('POST', $modulesPath . '/' . $secondModuleId, $boot, [
            'title' => 'Month 2',
            'release_rule' => 'days_after_start',
            'release_day' => '45',
            'mandatory_flag' => '1',
        ]);
        self::assertSame(303, $edit->getStatusCode());
        $day = DatabaseTestCase::pdo()->prepare('SELECT release_day FROM modules WHERE module_id = :id');
        $day->execute(['id' => $secondModuleId]);
        self::assertSame(45, (int) $day->fetchColumn());

        $page = $this->request('GET', '/admin/courses/' . $courseId . '/versions/' . $versionId . '/curriculum', $boot);
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('Opens on day 45', (string) $page->getBody());
        self::assertStringContainsString('On a set day of the course', (string) $page->getBody());
    }

    public function testDatabaseRejectsTimedRuleWithoutDay(): void
    {
        $pdo = DatabaseTestCase::pdo();

        // Defence in depth: the CHECK constraint holds even if application validation is bypassed.
        $ids = DatabaseTestCase::seedPublishedCourse([
            'locked' => false,
            'version_status' => CourseVersionStatus::DRAFT,
            'set_current_published_version' => false,
        ]);
        $now = gmdate('Y-m-d H:i:s.u');
        $insert = $pdo->prepare(
            'INSERT INTO modules (
                course_version_id, sequence, title, description, mandatory_flag, release_rule, release_day,
                prerequisite_module_id, created_at, updated_at
             ) VALUES (:v, 1, :t, :d, 1, :rule, :day, NULL, :c, :u)',
        );

        $this->expectException(\PDOException::class);
        $insert->execute(['v' => $ids['version_id'], 't' => 'bad', 'd' => '', 'rule' => 'days_after_start', 'day' => null, 'c' => $now, 'u' => $now]);
    }

    public function testLearnerCannotOpenTimedChapterBeforeItsDayAndCanAfter(): void
    {
        $learner = DatabaseTestCase::applicantFixture();
        $boot = DatabaseTestCase::bindSessionForUser($learner['user_id'], $learner['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $course = $this->seedTimedCourse();
        $enrolment = DatabaseTestCase::seedActiveEnrolment($learner['user_id'], $course['course_id'], $course['version_id']);
        $enrolmentId = $enrolment['enrolment_id'];
        $base = '/learning/enrolments/' . $enrolmentId;

        // Day 1: only the first chapter is open; progress in chapter 1 does not open chapter 2.
        $outline = $this->request('GET', $base, $boot);
        self::assertSame(200, $outline->getStatusCode());
        $html = (string) $outline->getBody();
        self::assertStringContainsString('(day 31 of your course)', $html);
        self::assertStringContainsString('Locked', $html);

        self::assertSame(200, $this->request('GET', $base . '/items/' . $course['content_ids'][0], $boot)->getStatusCode());
        self::assertSame(303, $this->request('POST', $base . '/items/' . $course['content_ids'][0] . '/complete', $boot)->getStatusCode());

        $lockedItem = $this->request('GET', $base . '/items/' . $course['content_ids'][1], $boot);
        self::assertSame(409, $lockedItem->getStatusCode());
        $lockedComplete = $this->request('POST', $base . '/items/' . $course['content_ids'][1] . '/complete', $boot);
        self::assertSame(409, $lockedComplete->getStatusCode());

        // Day 30: still closed. Day 31: open.
        $this->setActivatedDaysAgo($enrolmentId, 29);
        self::assertSame(409, $this->request('GET', $base . '/items/' . $course['content_ids'][1], $boot)->getStatusCode());

        $this->setActivatedDaysAgo($enrolmentId, 31);
        self::assertSame(200, $this->request('GET', $base . '/items/' . $course['content_ids'][1], $boot)->getStatusCode());
        $openOutline = (string) $this->request('GET', $base, $boot)->getBody();
        self::assertStringNotContainsString('(day 31 of your course)', $openOutline);
    }

    private function setActivatedDaysAgo(int $enrolmentId, int $days): void
    {
        $at = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . $days . ' days')->format('Y-m-d H:i:s.u');
        DatabaseTestCase::pdo()
            ->prepare('UPDATE enrolments SET activated_at = :at WHERE enrolment_id = :id')
            ->execute(['at' => $at, 'id' => $enrolmentId]);
    }

    /**
     * Published, locked course: chapter 1 immediate, chapter 2 opens on course day 31.
     *
     * @return array{course_id: int, version_id: int, content_ids: list<int>}
     */
    private function seedTimedCourse(): array
    {
        $ids = DatabaseTestCase::seedPublishedCourse([
            'locked' => false,
            'version_status' => CourseVersionStatus::DRAFT,
            'set_current_published_version' => false,
        ]);
        $pdo = DatabaseTestCase::pdo();
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        $module = $pdo->prepare(
            'INSERT INTO modules (
                course_version_id, sequence, title, description, mandatory_flag, release_rule, release_day,
                prerequisite_module_id, created_at, updated_at
             ) VALUES (:v, :seq, :title, \'\', 1, :rule, :day, NULL, :c, :u)',
        );
        $item = $pdo->prepare(
            'INSERT INTO content_items (
                module_id, sequence, content_type, title, body_text, object_key,
                mandatory_flag, completion_rule, created_at, updated_at
             ) VALUES (:m, 1, :type, :title, :body, NULL, 1, :rule, :c, :u)',
        );

        $contentIds = [];
        $plan = [
            ['Month 1', ModuleReleaseRule::IMMEDIATE, null],
            ['Month 2', ModuleReleaseRule::DAYS_AFTER_START, 31],
        ];
        foreach ($plan as $index => [$title, $rule, $day]) {
            $module->execute([
                'v' => $ids['version_id'], 'seq' => $index + 1, 'title' => $title,
                'rule' => $rule, 'day' => $day, 'c' => $now, 'u' => $now,
            ]);
            $moduleId = (int) $pdo->lastInsertId();
            $item->execute([
                'm' => $moduleId, 'type' => ContentItemType::TEXT_LESSON, 'title' => $title . ' lesson',
                'body' => 'Body for ' . $title, 'rule' => ContentCompletionRule::MARK_COMPLETE, 'c' => $now, 'u' => $now,
            ]);
            $contentIds[] = (int) $pdo->lastInsertId();
        }

        $pdo->prepare(
            'UPDATE course_versions
             SET status = :status, published_at = :p, locked_at = :l, locked_reason = :r, updated_at = :u
             WHERE version_id = :id',
        )->execute([
            'status' => CourseVersionStatus::PUBLISHED, 'p' => $now, 'l' => $now, 'r' => 'published',
            'u' => $now, 'id' => $ids['version_id'],
        ]);
        $pdo->prepare('UPDATE courses SET current_published_version_id = :v WHERE course_id = :c')
            ->execute(['v' => $ids['version_id'], 'c' => $ids['course_id']]);

        return ['course_id' => $ids['course_id'], 'version_id' => $ids['version_id'], 'content_ids' => $contentIds];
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
