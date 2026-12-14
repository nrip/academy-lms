<?php

declare(strict_types=1);

namespace Academy\Tests\Http;

use Academy\Domain\Identity\AuthStage;
use Academy\Domain\RBAC\RoleKeys;
use Academy\Infrastructure\RBAC\PdoPermissionRepository;
use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Stream;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class CourseAdminHttpTest extends TestCase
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

    public function testCourseAdminCanCreateAndEditDraft(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);

        $suffix = bin2hex(random_bytes(3));
        $create = $this->request('POST', '/admin/courses', $boot, [
            'course_code' => 'CA-' . strtoupper($suffix),
            'slug' => 'ca-demo-' . $suffix,
            'master_title' => 'Course Admin Demo ' . $suffix,
        ]);
        self::assertSame(303, $create->getStatusCode());
        $location = $create->getHeaderLine('Location');
        self::assertMatchesRegularExpression('#^/admin/courses/\d+/versions/\d+$#', $location);

        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $location, $m);
        $courseId = (int) $m[1];
        $versionId = (int) $m[2];

        $show = $this->request('GET', $location, $boot);
        self::assertSame(200, $show->getStatusCode());
        self::assertStringContainsString('Draft, you can edit', (string) $show->getBody());

        $update = $this->request('POST', '/admin/courses/' . $courseId . '/versions/' . $versionId, $boot, [
            'title' => 'Updated title ' . $suffix,
            'description' => 'Updated description for demo course.',
            'learning_objectives' => 'Updated objectives.',
            'intended_audience' => 'Clinicians.',
            'syllabus_summary' => 'Module overview.',
            'delivery_type' => 'online',
            'duration_text' => '4 weeks',
            'validity_period_days' => '180',
            'standard_fee' => '12000.00',
            'gst_rate' => '18.00',
            'currency' => 'INR',
            'certificate_type' => 'Certificate of Completion',
        ]);
        self::assertSame(303, $update->getStatusCode());

        $catalogue = $this->request('GET', '/admin/courses/' . $courseId . '/versions/' . $versionId . '/catalogue', $boot);
        self::assertSame(200, $catalogue->getStatusCode());
        $catalogueHtml = (string) $catalogue->getBody();
        self::assertStringContainsString('Catalogue page', $catalogueHtml);
        self::assertStringContainsString('Page sections', $catalogueHtml);
        self::assertStringContainsString('Title, image and fee', $catalogueHtml);
        self::assertStringContainsString('trumbowyg.min.js', $catalogueHtml);
        self::assertStringContainsString('Faculty', $catalogueHtml);
    }

    public function testLearnerFinanceReviewerForbiddenOnAdminCourses(): void
    {
        foreach ([
            DatabaseTestCase::applicantFixture(),
            DatabaseTestCase::financeFixture(),
            DatabaseTestCase::reviewerFixture(),
        ] as $user) {
            $boot = DatabaseTestCase::bindSessionForUser($user['user_id'], $user['auth_version'], AuthStage::FULLY_AUTHENTICATED);
            $response = $this->request('GET', '/admin/courses', $boot);
            self::assertSame(403, $response->getStatusCode(), 'Expected 403 for unauthorized role');
        }
    }

    public function testCourseAdminCannotEditLockedPublishedVersion(): void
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
            '/admin/courses/' . $seeded['course_id'] . '/versions/' . $seeded['version_id'],
            $boot,
            [
                'title' => 'Should fail',
                'description' => 'Should fail',
                'learning_objectives' => 'Should fail',
                'intended_audience' => 'Should fail',
                'syllabus_summary' => 'Should fail',
                'delivery_type' => 'online',
                'duration_text' => '1 week',
                'validity_period_days' => '',
                'standard_fee' => '1.00',
                'gst_rate' => '18.00',
                'currency' => 'INR',
                'certificate_type' => 'Certificate of Completion',
            ],
        );
        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('immutable', (string) $response->getBody());

        $edition = $this->request(
            'GET',
            '/admin/courses/' . $seeded['course_id'] . '/versions/' . $seeded['version_id'],
            $boot,
        );
        self::assertSame(200, $edition->getStatusCode());
        $editionBody = (string) $edition->getBody();
        self::assertStringContainsString('Create the next edition', $editionBody);
        self::assertStringContainsString('start from a copy', $editionBody);
        self::assertStringContainsString('/clone', $editionBody);
        self::assertStringNotContainsString('CourseVersion', $editionBody);

        $lockedCatalogue = $this->request(
            'POST',
            '/admin/courses/' . $seeded['course_id'] . '/versions/' . $seeded['version_id'] . '/catalogue',
            $boot,
            $this->cataloguePostBody(),
        );
        self::assertSame(409, $lockedCatalogue->getStatusCode());
        self::assertStringContainsString('immutable', (string) $lockedCatalogue->getBody());

        $show = $this->request('GET', '/admin/courses/' . $seeded['course_id'], $boot);
        self::assertSame(200, $show->getStatusCode());
        self::assertStringContainsString('Create the next edition', (string) $show->getBody());
    }

    public function testCoverIsPublicOnlyAfterPublishAndNeverExposesTheStorageKey(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );
        self::assertIsString($png);

        $suffix = bin2hex(random_bytes(3));
        $create = $this->request('POST', '/admin/courses', $boot, [
            'course_code' => 'CV-' . strtoupper($suffix),
            'slug' => 'cover-draft-' . $suffix,
            'master_title' => 'Cover Draft ' . $suffix,
        ]);
        self::assertSame(303, $create->getStatusCode());
        preg_match('#^/admin/courses/(\d+)/versions/#', $create->getHeaderLine('Location'), $m);
        $draftId = (int) $m[1];

        $uploadDraft = $this->request('POST', '/admin/courses/' . $draftId . '/cover', $boot, [], $png);
        self::assertSame(303, $uploadDraft->getStatusCode());

        $hidden = ApplicationFactory::handle(new ServerRequest([], [], 'http://localhost/courses/cover-draft-' . $suffix . '/cover', 'GET'));
        self::assertSame(404, $hidden->getStatusCode());

        $preview = $this->request('GET', '/admin/courses/' . $draftId . '/cover', $boot);
        self::assertSame(200, $preview->getStatusCode());
        self::assertSame('image/png', $preview->getHeaderLine('Content-Type'));

        $published = DatabaseTestCase::seedPublishedCourse([
            'slug' => 'cover-live-' . $suffix,
            'title' => 'Cover Live ' . $suffix,
        ]);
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
            'course_id' => $published['course_id'],
            'from' => $now,
            'admin2' => $admin['user_id'],
            'created' => $now,
            'updated' => $now,
        ]);

        $upload = $this->request('POST', '/admin/courses/' . $published['course_id'] . '/cover', $boot, [], $png);
        self::assertSame(303, $upload->getStatusCode());

        $public = ApplicationFactory::handle(
            new ServerRequest([], [], 'http://localhost/courses/cover-live-' . $suffix . '/cover', 'GET'),
        );
        self::assertSame(200, $public->getStatusCode());
        self::assertSame('image/png', $public->getHeaderLine('Content-Type'));
        self::assertSame($png, (string) $public->getBody());

        $catalogue = ApplicationFactory::handle(new ServerRequest([], [], 'http://localhost/courses', 'GET'));
        $html = (string) $catalogue->getBody();
        self::assertStringContainsString('/courses/cover-live-' . $suffix . '/cover', $html);
        self::assertStringNotContainsString('learning/catalogue/', $html);
    }

    public function testCourseAdminRoleLacksDocumentAndRefundPermissions(): void
    {
        $repo = new PdoPermissionRepository(DatabaseTestCase::connectionFactory());
        $keys = $repo->permissionKeysForRoleKey(RoleKeys::COURSE_ADMIN);
        self::assertContains('course.create', $keys);
        self::assertContains('course.version.edit', $keys);
        self::assertNotContains('document.signed_url.generate', $keys);
        self::assertNotContains('document.metadata.view', $keys);
        self::assertNotContains('finance.refund.approve', $keys);
        self::assertNotContains('reviewer.document.review', $keys);
    }

    public function testCataloguePageSavesFacultyCustomSectionAndShowsOnPublicCourse(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $boot = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $suffix = bin2hex(random_bytes(3));
        $slug = 'cat-page-' . $suffix;
        $create = $this->request('POST', '/admin/courses', $boot, [
            'course_code' => 'CAT-' . strtoupper($suffix),
            'slug' => $slug,
            'master_title' => 'Catalogue Page ' . $suffix,
        ]);
        self::assertSame(303, $create->getStatusCode());
        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $create->getHeaderLine('Location'), $m);
        $courseId = (int) $m[1];
        $versionId = (int) $m[2];

        $save = $this->request(
            'POST',
            '/admin/courses/' . $courseId . '/versions/' . $versionId . '/catalogue',
            $boot,
            $this->cataloguePostBody([
                'description' => 'A clear overview of this programme.',
                'learning_objectives' => 'Assess obesity with a structured approach.',
                'intended_audience' => 'Doctors and nurses.',
                'syllabus_summary' => 'Clinical assessment and follow-up.',
                'faculty_name' => ['Dr Test Faculty'],
                'faculty_credentials' => ['MD'],
                'faculty_bio' => ['<p>Programme lead.</p>'],
                'faq_question' => ['Is this accredited?'],
                'faq_answer' => ['<p>Yes, CME points apply on completion.</p>'],
                'blocks' => [
                    ['id' => 'bhero', 'type' => 'hero'],
                    ['id' => 'bobj', 'type' => 'objectives'],
                    ['id' => 'bfac', 'type' => 'faculty'],
                    ['id' => 'bfaq', 'type' => 'faq'],
                    [
                        'id' => 'bhtml',
                        'type' => 'html',
                        'heading' => 'Why this course',
                        'body' => '<p>Built for busy clinicians.</p><script>alert(1)</script>',
                    ],
                    ['id' => 'bbatch', 'type' => 'batches'],
                ],
            ]),
        );
        self::assertSame(303, $save->getStatusCode());

        $preview = $this->request('GET', '/admin/courses/' . $courseId . '/versions/' . $versionId . '/catalogue', $boot);
        $previewHtml = (string) $preview->getBody();
        self::assertSame(200, $preview->getStatusCode());
        self::assertStringContainsString('Dr Test Faculty', $previewHtml);
        self::assertStringContainsString('Why this course', $previewHtml);
        self::assertStringContainsString('Built for busy clinicians.', $previewHtml);
        self::assertStringNotContainsString('alert(1)', $previewHtml);

        $pdo = DatabaseTestCase::pdo();
        $now = gmdate('Y-m-d H:i:s.u');
        $pdo->prepare(
            'UPDATE course_versions
             SET status = :status, published_at = :published, locked_at = :locked, locked_reason = :reason, updated_at = :updated
             WHERE version_id = :id',
        )->execute([
            'status' => 'published',
            'published' => $now,
            'locked' => $now,
            'reason' => 'published',
            'updated' => $now,
            'id' => $versionId,
        ]);
        $pdo->prepare(
            'UPDATE courses SET current_published_version_id = :version_id, updated_at = :updated WHERE course_id = :course_id',
        )->execute([
            'version_id' => $versionId,
            'updated' => $now,
            'course_id' => $courseId,
        ]);

        $public = ApplicationFactory::handle(new ServerRequest([], [], 'http://localhost/courses/' . $slug, 'GET'));
        $publicHtml = (string) $public->getBody();
        self::assertSame(200, $public->getStatusCode());
        self::assertStringContainsString('Dr Test Faculty', $publicHtml);
        self::assertStringContainsString('Why this course', $publicHtml);
        self::assertStringContainsString('Is this accredited?', $publicHtml);
        self::assertStringNotContainsString('alert(1)', $publicHtml);
        self::assertStringNotContainsString('A clear overview of this programme.', $publicHtml);

        $listing = ApplicationFactory::handle(new ServerRequest([], [], 'http://localhost/courses', 'GET'));
        self::assertStringContainsString('Dr Test Faculty', (string) $listing->getBody());
    }

    public function testFinanceCannotOpenCatalogueEditor(): void
    {
        $admin = DatabaseTestCase::courseAdminFixture();
        $bootAdmin = DatabaseTestCase::bindSessionForUser($admin['user_id'], $admin['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $create = $this->request('POST', '/admin/courses', $bootAdmin, [
            'course_code' => 'FIN-CAT-' . strtoupper(bin2hex(random_bytes(2))),
            'slug' => 'fin-cat-' . bin2hex(random_bytes(3)),
            'master_title' => 'Finance blocked catalogue',
        ]);
        preg_match('#^/admin/courses/(\d+)/versions/(\d+)$#', $create->getHeaderLine('Location'), $m);
        $finance = DatabaseTestCase::financeFixture();
        $bootFinance = DatabaseTestCase::bindSessionForUser($finance['user_id'], $finance['auth_version'], AuthStage::FULLY_AUTHENTICATED);
        $response = $this->request('GET', '/admin/courses/' . $m[1] . '/versions/' . $m[2] . '/catalogue', $bootFinance);
        self::assertSame(403, $response->getStatusCode());
    }

    /**
     * @param array{session: string, csrf: string} $boot
     * @param array<string, mixed> $body
     */
    private function request(string $method, string $path, array $boot, array $body = [], ?string $coverBytes = null): ResponseInterface
    {
        $request = (new ServerRequest([], [], 'http://localhost' . $path, $method))
            ->withCookieParams([
                $this->sessionCookieName => $boot['session'],
                $this->csrfCookieName => $boot['csrf'],
            ]);
        if ($method !== 'GET') {
            $request = $request->withParsedBody($body + ['_csrf' => $boot['csrf']]);
        }
        if ($coverBytes !== null) {
            $stream = new Stream('php://temp', 'wb+');
            $stream->write($coverBytes);
            $stream->rewind();
            $request = $request->withUploadedFiles([
                'cover_image' => new UploadedFile($stream, strlen($coverBytes), UPLOAD_ERR_OK, 'cover.png', 'image/png'),
            ]);
        }

        return ApplicationFactory::handle($request);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function cataloguePostBody(array $overrides = []): array
    {
        $blocks = $overrides['blocks'] ?? [
            ['id' => 'b1', 'type' => 'hero'],
            ['id' => 'b2', 'type' => 'overview'],
            ['id' => 'b3', 'type' => 'objectives'],
            ['id' => 'b4', 'type' => 'audience'],
            ['id' => 'b5', 'type' => 'syllabus'],
            ['id' => 'b6', 'type' => 'faculty'],
            ['id' => 'b7', 'type' => 'eligibility'],
            ['id' => 'b8', 'type' => 'documents'],
            ['id' => 'b9', 'type' => 'faq'],
            ['id' => 'b10', 'type' => 'batches'],
        ];

        return [
            'description' => $overrides['description'] ?? 'Overview copy for the catalogue page.',
            'learning_objectives' => $overrides['learning_objectives'] ?? 'Learning objectives for the catalogue page.',
            'intended_audience' => $overrides['intended_audience'] ?? 'Clinicians.',
            'syllabus_summary' => $overrides['syllabus_summary'] ?? 'Syllabus summary.',
            'faculty_name' => $overrides['faculty_name'] ?? [''],
            'faculty_credentials' => $overrides['faculty_credentials'] ?? [''],
            'faculty_bio' => $overrides['faculty_bio'] ?? [''],
            'faq_question' => $overrides['faq_question'] ?? [''],
            'faq_answer' => $overrides['faq_answer'] ?? [''],
            'blocks' => $blocks,
        ];
    }
}
