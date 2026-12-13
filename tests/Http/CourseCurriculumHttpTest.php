<?php

declare(strict_types=1);

namespace Academy\Tests\Http;

use Academy\Domain\Identity\AuthStage;
use Academy\Domain\RBAC\RoleKeys;
use Academy\Infrastructure\RBAC\PdoPermissionRepository;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class CourseCurriculumHttpTest extends TestCase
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

    public function testCourseAdminCanBuildDraftCurriculumHierarchy(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);

        $suffix = bin2hex(random_bytes(3));
        $create = $this->request('POST', '/admin/courses', $boot, [
            'course_code' => 'CUR-' . strtoupper($suffix),
            'slug' => 'curriculum-' . $suffix,
            'master_title' => 'Certificate Course in Obesity and Metabolic Health ' . $suffix,
        ]);
        self::assertSame(303, $create->getStatusCode());
        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $create->getHeaderLine('Location'), $m);
        $courseId = (int) $m[1];
        $versionId = (int) $m[2];
        $curriculumPath = '/admin/courses/' . $courseId . '/versions/' . $versionId . '/curriculum';

        $page = $this->request('GET', $curriculumPath, $boot);
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('Curriculum', (string) $page->getBody());

        $m1 = $this->request('POST', '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules', $boot, [
            'title' => 'Module 1',
            'description' => 'Foundations',
            'release_rule' => 'immediate',
            'mandatory_flag' => '1',
        ]);
        self::assertSame(303, $m1->getStatusCode());

        $m2 = $this->request('POST', '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules', $boot, [
            'title' => 'Module 2',
            'description' => 'Clinical',
            'release_rule' => 'sequential',
            'mandatory_flag' => '1',
        ]);
        self::assertSame(303, $m2->getStatusCode());

        $pdo = DatabaseTestCase::pdo();
        $moduleRows = $pdo->prepare('SELECT module_id, title, sequence FROM modules WHERE course_version_id = :v ORDER BY sequence');
        $moduleRows->execute(['v' => $versionId]);
        $modules = $moduleRows->fetchAll();
        self::assertCount(2, $modules);
        $module1Id = (int) $modules[0]['module_id'];
        $module2Id = (int) $modules[1]['module_id'];

        $c1 = $this->request(
            'POST',
            '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules/' . $module1Id . '/content',
            $boot,
            [
                'content_type' => 'text_lesson',
                'title' => 'Introduction to Metabolic Health',
                'body_text' => 'Metabolic health overview for clinicians.',
            ],
        );
        self::assertSame(303, $c1->getStatusCode());

        $c2 = $this->request(
            'POST',
            '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules/' . $module1Id . '/content',
            $boot,
            [
                'content_type' => 'text_lesson',
                'title' => 'Understanding Obesity',
                'body_text' => 'Obesity definitions and phenotypes.',
            ],
        );
        self::assertSame(303, $c2->getStatusCode());

        $c3 = $this->request(
            'POST',
            '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules/' . $module2Id . '/content',
            $boot,
            [
                'content_type' => 'text_lesson',
                'title' => 'Clinical Assessment',
                'body_text' => 'Assessment approach in practice.',
            ],
        );
        self::assertSame(303, $c3->getStatusCode());

        $rich = $this->request(
            'POST',
            '/admin/courses/' . $courseId . '/versions/' . $versionId . '/modules/' . $module2Id . '/content',
            $boot,
            [
                'lesson_kind' => 'rich_text',
                'title' => 'Rich notes',
                'lesson_body_rich' => '<p>Use <strong>bold</strong> and <em>italic</em>.</p><script>alert(1)</script>',
            ],
        );
        self::assertSame(303, $rich->getStatusCode());
        $stored = $pdo->query(
            "SELECT body_text FROM content_items WHERE module_id = {$module2Id} AND title = 'Rich notes'",
        )->fetchColumn();
        self::assertIsString($stored);
        self::assertStringContainsString('<strong>bold</strong>', $stored);
        self::assertStringNotContainsString('<script>', $stored);

        $outline = $this->request('GET', $curriculumPath, $boot);
        $html = (string) $outline->getBody();
        self::assertSame(200, $outline->getStatusCode());
        self::assertStringContainsString('Introduction to Metabolic Health', $html);
        self::assertStringContainsString('Understanding Obesity', $html);
        self::assertStringContainsString('Clinical Assessment', $html);
        self::assertStringContainsString('Module 1', $html);
        self::assertStringContainsString('Module 2', $html);
        self::assertStringContainsString('Video upload', $html);
        self::assertStringContainsString('Use the toolbar', $html);
        self::assertStringContainsString('data-acad-rich', $html);
        self::assertStringContainsString('trumbowyg.min.js', $html);
        self::assertStringContainsString('Rich notes', $html);
        self::assertStringContainsString('Live session', $html);
        self::assertStringContainsString('Audio upload', $html);
        self::assertStringNotContainsString('Object key', $html);
        self::assertStringNotContainsString('video_delivery_mode', $html);
        self::assertStringContainsString('100 MB', $html);
        self::assertStringContainsString('500 MB', $html);
    }

    public function testCurriculumMutationBlockedOnLockedVersion(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $seeded = DatabaseTestCase::seedPublishedCourse();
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
            'admin' => $admin['user_id'],
            'type' => 'course',
            'course_id' => $seeded['course_id'],
            'from' => $now,
            'admin2' => $admin['user_id'],
            'created' => $now,
            'updated' => $now,
        ]);

        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $response = $this->request(
            'POST',
            '/admin/courses/' . $seeded['course_id'] . '/versions/' . $seeded['version_id'] . '/modules',
            $boot,
            [
                'title' => 'Should fail',
                'description' => 'locked',
                'release_rule' => 'immediate',
                'mandatory_flag' => '1',
            ],
        );
        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('immutable', (string) $response->getBody());
    }

    public function testChaptersAndLessonsCanBeReorderedAndAudited(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        [$courseId, $versionId] = $this->createDraftCourse($boot);
        $versionPath = '/admin/courses/' . $courseId . '/versions/' . $versionId;

        foreach (['Alpha' => 'immediate', 'Beta' => 'sequential', 'Gamma' => 'sequential'] as $name => $rule) {
            $created = $this->request('POST', $versionPath . '/modules', $boot, [
                'title' => $name,
                'release_rule' => $rule,
                'mandatory_flag' => '1',
            ]);
            self::assertSame(303, $created->getStatusCode());
        }
        $pdo = DatabaseTestCase::pdo();
        $titles = static function () use ($pdo, $versionId): array {
            $stmt = $pdo->prepare('SELECT title FROM modules WHERE course_version_id = :v ORDER BY sequence');
            $stmt->execute(['v' => $versionId]);

            return $stmt->fetchAll(\PDO::FETCH_COLUMN);
        };
        self::assertSame(['Alpha', 'Beta', 'Gamma'], $titles());

        $betaId = (int) $pdo->query("SELECT module_id FROM modules WHERE course_version_id = {$versionId} AND title = 'Beta'")->fetchColumn();
        $moved = $this->request('POST', $versionPath . '/modules/' . $betaId . '/move', $boot, ['direction' => 'down']);
        self::assertSame(303, $moved->getStatusCode());
        self::assertSame(['Alpha', 'Gamma', 'Beta'], $titles());

        // Moving the last chapter further down is a harmless no-op.
        $noop = $this->request('POST', $versionPath . '/modules/' . $betaId . '/move', $boot, ['direction' => 'down']);
        self::assertSame(303, $noop->getStatusCode());
        self::assertSame(['Alpha', 'Gamma', 'Beta'], $titles());

        // The "sequential" prerequisite follows the new order: Beta now sits after Gamma.
        $gammaId = (int) $pdo->query("SELECT module_id FROM modules WHERE course_version_id = {$versionId} AND title = 'Gamma'")->fetchColumn();
        $prereq = $pdo->query("SELECT prerequisite_module_id FROM modules WHERE module_id = {$betaId}")->fetchColumn();
        self::assertSame($gammaId, (int) $prereq);

        $bad = $this->request('POST', $versionPath . '/modules/' . $betaId . '/move', $boot, ['direction' => 'sideways']);
        self::assertSame(422, $bad->getStatusCode());

        foreach (['Lesson one', 'Lesson two'] as $lessonTitle) {
            $lesson = $this->request('POST', $versionPath . '/modules/' . $betaId . '/content', $boot, [
                'lesson_kind' => 'text',
                'lesson_body_text' => 'Body',
                'title' => $lessonTitle,
            ]);
            self::assertSame(303, $lesson->getStatusCode());
        }
        $lessonTitles = static function () use ($pdo, $betaId): array {
            $stmt = $pdo->prepare('SELECT title FROM content_items WHERE module_id = :m ORDER BY sequence');
            $stmt->execute(['m' => $betaId]);

            return $stmt->fetchAll(\PDO::FETCH_COLUMN);
        };
        self::assertSame(['Lesson one', 'Lesson two'], $lessonTitles());
        $secondId = (int) $pdo->query("SELECT content_id FROM content_items WHERE module_id = {$betaId} AND title = 'Lesson two'")->fetchColumn();
        $up = $this->request('POST', $versionPath . '/modules/' . $betaId . '/content/' . $secondId . '/move', $boot, ['direction' => 'up']);
        self::assertSame(303, $up->getStatusCode());
        self::assertSame(['Lesson two', 'Lesson one'], $lessonTitles());

        $audits = $pdo->query("SELECT COUNT(*) FROM audit_log WHERE action IN ('module.reordered', 'content_item.reordered')")->fetchColumn();
        self::assertGreaterThanOrEqual(2, (int) $audits);

        $page = $this->request('GET', $versionPath . '/curriculum', $boot);
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('Chapter settings', (string) $page->getBody());
    }

    public function testReorderIsBlockedOnLockedVersionAndForLearners(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $seeded = DatabaseTestCase::seedPublishedCourse();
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
            'admin' => $admin['user_id'],
            'type' => 'course',
            'course_id' => $seeded['course_id'],
            'from' => $now,
            'admin2' => $admin['user_id'],
            'created' => $now,
            'updated' => $now,
        ]);
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $path = '/admin/courses/' . $seeded['course_id'] . '/versions/' . $seeded['version_id'];
        $moduleId = (int) $pdo->query('SELECT module_id FROM modules WHERE course_version_id = ' . $seeded['version_id'] . ' LIMIT 1')->fetchColumn();

        if ($moduleId > 0) {
            $locked = $this->request('POST', $path . '/modules/' . $moduleId . '/move', $boot, ['direction' => 'up']);
            self::assertSame(409, $locked->getStatusCode());
        }

        $learner = DatabaseTestCase::applicantFixture();
        $bootLearner = DatabaseTestCase::bindSessionForUser($learner['user_id'], $learner['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $denied = $this->request('POST', $path . '/modules/' . max($moduleId, 1) . '/move', $bootLearner, ['direction' => 'up']);
        self::assertSame(403, $denied->getStatusCode());
    }

    /**
     * @param array{session: string, csrf: string} $boot
     * @return array{0: int, 1: int}
     */
    private function createDraftCourse(array $boot): array
    {
        $suffix = bin2hex(random_bytes(3));
        $create = $this->request('POST', '/admin/courses', $boot, [
            'course_code' => 'ORD-' . strtoupper($suffix),
            'slug' => 'ordering-' . $suffix,
            'master_title' => 'Ordering ' . $suffix,
        ]);
        self::assertSame(303, $create->getStatusCode());
        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $create->getHeaderLine('Location'), $m);

        return [(int) $m[1], (int) $m[2]];
    }

    public function testLearnerForbiddenOnCurriculum(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $bootAdmin = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $suffix = bin2hex(random_bytes(2));
        $create = $this->request('POST', '/admin/courses', $bootAdmin, [
            'course_code' => 'L3-' . strtoupper($suffix),
            'slug' => 'l3-' . $suffix,
            'master_title' => 'L3 Forbidden ' . $suffix,
        ]);
        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $create->getHeaderLine('Location'), $m);

        $learner = DatabaseTestCase::applicantFixture();
        $bootLearner = DatabaseTestCase::bindSessionForUser($learner['user_id'], $learner['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $response = $this->request(
            'GET',
            '/admin/courses/' . $m[1] . '/versions/' . $m[2] . '/curriculum',
            $bootLearner,
        );
        self::assertSame(403, $response->getStatusCode());
    }

    public function testCourseAdminHasModuleAndContentPermissions(): void
    {
        $repo = new PdoPermissionRepository(DatabaseTestCase::connectionFactory());
        $keys = $repo->permissionKeysForRoleKey(RoleKeys::COURSE_ADMIN);
        self::assertContains('module.manage', $keys);
        self::assertContains('content.manage', $keys);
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
