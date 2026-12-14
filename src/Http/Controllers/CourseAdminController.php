<?php

declare(strict_types=1);

namespace Academy\Http\Controllers;

use Academy\Application\Courses\AssignCourseAdminScopeService;
use Academy\Application\Courses\CatalogueAuthoringQueryService;
use Academy\Application\Courses\CourseAdminQueryService;
use Academy\Application\Courses\CourseCoverService;
use Academy\Application\Courses\CourseOperationsQueryService;
use Academy\Application\Courses\CreateCourseService;
use Academy\Application\Courses\UpdateDraftCataloguePageService;
use Academy\Application\Courses\UpdateDraftCourseVersionService;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Courses\BatchRepository;
use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\AuthorizationException;
use Academy\Domain\Exception\ConflictException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Security\AuthContext;
use Academy\Http\Middleware\AuthenticationMiddleware;
use Academy\Http\Middleware\SessionMiddleware;
use Academy\Infrastructure\View\PhpRenderer;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

final class CourseAdminController
{
    public function __construct(
        private readonly CourseAdminQueryService $query,
        private readonly CreateCourseService $createCourse,
        private readonly UpdateDraftCourseVersionService $updateDraft,
        private readonly UpdateDraftCataloguePageService $updateCatalogue,
        private readonly CatalogueAuthoringQueryService $catalogueAuthoring,
        private readonly AssignCourseAdminScopeService $assignScope,
        private readonly BatchRepository $batches,
        private readonly CourseCoverService $covers,
        private readonly CourseOperationsQueryService $operations,
        private readonly AuthorizationService $authorization,
        private readonly PhpRenderer $renderer,
    ) {
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $published = isset($params['published']) && is_string($params['published']) ? $params['published'] : null;
        $filter = match ($published) {
            '1' => 'published',
            '0' => 'draft',
            default => null,
        };
        $home = $this->operations->adminHome($this->auth($request), $filter);
        $html = $this->renderer->render('pages/admin/courses/index', [
            'title' => 'Courses',
            'csrf' => $this->csrf($request),
            'view' => $home,
            'flash' => $this->flash($request),
        ]);

        return new HtmlResponse($html);
    }

    public function newForm(ServerRequestInterface $request): ResponseInterface
    {
        $html = $this->renderer->render('pages/admin/courses/new', [
            'title' => 'New course',
            'csrf' => $this->csrf($request),
            'values' => [
                'course_code' => '',
                'slug' => '',
                'master_title' => '',
            ],
            'error' => null,
        ]);

        return new HtmlResponse($html);
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $values = [
            'course_code' => (string) ($body['course_code'] ?? ''),
            'slug' => (string) ($body['slug'] ?? ''),
            'master_title' => (string) ($body['master_title'] ?? ''),
        ];

        try {
            $result = $this->createCourse->create(
                $this->auth($request),
                $values['course_code'],
                $values['slug'],
                $values['master_title'],
            );
        } catch (ValidationException | ConflictException $exception) {
            $html = $this->renderer->render('pages/admin/courses/new', [
                'title' => 'New course',
                'csrf' => $this->csrf($request),
                'values' => $values,
                'error' => $exception->getMessage(),
            ]);

            return new HtmlResponse($html, 422);
        }

        return new RedirectResponse(
            '/admin/courses/' . $result['course']->courseId . '/versions/' . $result['version_id'],
            303,
        );
    }

    /**
     * @param array<string, string> $args
     */
    public function showCourse(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        $auth = $this->auth($request);
        $detail = $this->query->courseDetail($auth, $courseId);
        $html = $this->renderer->render('pages/admin/courses/show', [
            'title' => $detail->course->masterTitle,
            'csrf' => $this->csrf($request),
            'detail' => $detail,
            'flash' => $this->flash($request),
            'error' => null,
            'canUploadCover' => $this->authorization->check($auth, 'course.version.edit'),
            'coverLimit' => $this->covers->limitMegabytes(),
        ]);

        return new HtmlResponse($html);
    }

    /**
     * @param array<string, string> $args
     */
    public function analytics(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        $view = $this->operations->courseAnalytics($this->auth($request), $courseId);
        $html = $this->renderer->render('pages/admin/courses/analytics', [
            'title' => 'Insights · ' . $view->courseTitle,
            'csrf' => $this->csrf($request),
            'view' => $view,
        ]);

        return new HtmlResponse($html);
    }

    /**
     * @param array<string, string> $args
     */
    public function cover(ServerRequestInterface $request, array $args): ResponseInterface
    {
        try {
            $image = $this->covers->readForAdmin($this->auth($request), (int) ($args['courseId'] ?? 0));
        } catch (NotFoundException) {
            return new EmptyResponse(404);
        }

        return $this->imageResponse($image['bytes'], $image['mime']);
    }

    /**
     * @param array<string, string> $args
     */
    public function updateCover(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        try {
            $uploaded = $request->getUploadedFiles()['cover_image'] ?? null;
            if (!$uploaded instanceof UploadedFileInterface || $uploaded->getError() === UPLOAD_ERR_NO_FILE) {
                throw new ValidationException('Choose an image to upload.');
            }
            $error = $uploaded->getError();
            if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                throw new ValidationException(
                    'The file is larger than the server can accept. ' . $this->covers->uploadLimitMessage(),
                );
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new ValidationException('The image could not be read. Please try again.');
            }
            $this->covers->replace(
                $this->auth($request),
                $courseId,
                $uploaded->getStream()->getContents(),
                $uploaded->getClientFilename(),
            );
        } catch (ValidationException $exception) {
            $auth = $this->auth($request);
            $detail = $this->query->courseDetail($auth, $courseId);
            $html = $this->renderer->render('pages/admin/courses/show', [
                'title' => $detail->course->masterTitle,
                'csrf' => $this->csrf($request),
                'detail' => $detail,
                'flash' => null,
                'error' => $exception->getMessage(),
                'canUploadCover' => $this->authorization->check($auth, 'course.version.edit'),
                'coverLimit' => $this->covers->limitMegabytes(),
            ]);

            return new HtmlResponse($html, 422);
        }

        return new RedirectResponse('/admin/courses/' . $courseId . '?cover_saved=1', 303);
    }

    /**
     * @param array<string, string> $args
     */
    public function showVersion(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        $versionId = (int) ($args['versionId'] ?? 0);
        $detail = $this->query->courseDetail($this->auth($request), $courseId);
        $version = null;
        foreach ($detail->versions as $candidate) {
            if ($candidate->versionId === $versionId) {
                $version = $candidate;
                break;
            }
        }
        if ($version === null) {
            throw new NotFoundException('Course version not found.');
        }

        $html = $this->renderer->render('pages/admin/courses/version', [
            'title' => $version->title,
            'csrf' => $this->csrf($request),
            'course' => $detail->course,
            'version' => $version,
            'batches' => $this->batches->listByCourseVersionId($versionId),
            'outline' => $this->operations->outlineCounts($this->auth($request), $courseId, $versionId),
            'readiness' => $this->operations->publishReadiness($this->auth($request), $courseId, $versionId),
            'error' => null,
            'flash' => $this->flash($request),
        ]);

        return new HtmlResponse($html);
    }

    /**
     * @param array<string, string> $args
     */
    public function updateVersion(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        $versionId = (int) ($args['versionId'] ?? 0);
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        try {
            $version = $this->updateDraft->update($this->auth($request), $courseId, $versionId, $body);
        } catch (ValidationException | ConflictException $exception) {
            $detail = $this->query->courseDetail($this->auth($request), $courseId);
            $version = null;
            foreach ($detail->versions as $candidate) {
                if ($candidate->versionId === $versionId) {
                    $version = $candidate;
                    break;
                }
            }
            if ($version === null) {
                throw new NotFoundException('Course version not found.');
            }

            $html = $this->renderer->render('pages/admin/courses/version', [
                'title' => $version->title,
                'csrf' => $this->csrf($request),
                'course' => $detail->course,
                'version' => $version,
                'batches' => $this->batches->listByCourseVersionId($versionId),
                'outline' => $this->operations->outlineCounts($this->auth($request), $courseId, $versionId),
                'readiness' => $this->operations->publishReadiness($this->auth($request), $courseId, $versionId),
                'error' => $exception->getMessage(),
                'flash' => null,
                'posted' => $body,
            ]);

            return new HtmlResponse($html, $exception instanceof ConflictException ? 409 : 422);
        }

        return new RedirectResponse(
            '/admin/courses/' . $courseId . '/versions/' . $version->versionId . '?saved=1',
            303,
        );
    }

    /**
     * @param array<string, string> $args
     */
    public function showCatalogue(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        $versionId = (int) ($args['versionId'] ?? 0);
        $preview = $this->catalogueAuthoring->preview($this->auth($request), $courseId, $versionId);

        $html = $this->renderer->render('pages/admin/courses/catalogue', [
            'title' => 'Catalogue page — ' . $preview['version']->title,
            'csrf' => $this->csrf($request),
            'course' => $preview['course'],
            'version' => $preview['version'],
            'eligibilityRules' => $preview['eligibilityRules'],
            'documentRequirements' => $preview['documentRequirements'],
            'batches' => $preview['batches'],
            'outline' => $this->operations->outlineCounts($this->auth($request), $courseId, $versionId),
            'readiness' => $this->operations->publishReadiness($this->auth($request), $courseId, $versionId),
            'error' => null,
            'flash' => $this->flash($request),
            'posted' => null,
        ]);

        return new HtmlResponse($html);
    }

    /**
     * @param array<string, string> $args
     */
    public function updateCatalogue(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $courseId = (int) ($args['courseId'] ?? 0);
        $versionId = (int) ($args['versionId'] ?? 0);
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        try {
            $this->updateCatalogue->update($this->auth($request), $courseId, $versionId, $body);
        } catch (ValidationException | ConflictException $exception) {
            $preview = $this->catalogueAuthoring->preview($this->auth($request), $courseId, $versionId);
            $html = $this->renderer->render('pages/admin/courses/catalogue', [
                'title' => 'Catalogue page — ' . $preview['version']->title,
                'csrf' => $this->csrf($request),
                'course' => $preview['course'],
                'version' => $preview['version'],
                'eligibilityRules' => $preview['eligibilityRules'],
                'documentRequirements' => $preview['documentRequirements'],
                'batches' => $preview['batches'],
                'outline' => $this->operations->outlineCounts($this->auth($request), $courseId, $versionId),
                'readiness' => $this->operations->publishReadiness($this->auth($request), $courseId, $versionId),
                'error' => $exception->getMessage(),
                'flash' => null,
                'posted' => $body,
            ]);

            return new HtmlResponse($html, $exception instanceof ConflictException ? 409 : 422);
        }

        return new RedirectResponse(
            '/admin/courses/' . $courseId . '/versions/' . $versionId . '/catalogue?catalogue_saved=1',
            303,
        );
    }

    public function scopeForm(ServerRequestInterface $request): ResponseInterface
    {
        $html = $this->renderer->render('pages/admin/courses/scope_assign', [
            'title' => 'Assign Course Admin scope',
            'csrf' => $this->csrf($request),
            'values' => [
                'admin_email' => '',
                'course_id' => '',
                'include_future_versions' => '0',
            ],
            'error' => null,
            'flash' => $this->flash($request),
        ]);

        return new HtmlResponse($html);
    }

    public function assignScope(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $values = [
            'admin_email' => (string) ($body['admin_email'] ?? ''),
            'course_id' => (string) ($body['course_id'] ?? ''),
            'include_future_versions' => isset($body['include_future_versions']) ? '1' : '0',
        ];

        try {
            $this->assignScope->assignCourseScope(
                $this->auth($request),
                $values['admin_email'],
                (int) $values['course_id'],
                $values['include_future_versions'] === '1',
            );
        } catch (ValidationException | ConflictException | NotFoundException | AuthorizationException $exception) {
            $html = $this->renderer->render('pages/admin/courses/scope_assign', [
                'title' => 'Assign Course Admin scope',
                'csrf' => $this->csrf($request),
                'values' => $values,
                'error' => $exception->getMessage(),
                'flash' => null,
            ]);

            return new HtmlResponse($html, 422);
        }

        return new RedirectResponse('/admin/course-admin-scopes?assigned=1', 303);
    }

    private function auth(ServerRequestInterface $request): AuthContext
    {
        $auth = $request->getAttribute(AuthenticationMiddleware::ATTR_AUTH);
        if (!$auth instanceof AuthContext) {
            throw new AuthenticationException('Authentication required.');
        }

        return $auth;
    }

    private function imageResponse(string $bytes, string $mime): ResponseInterface
    {
        $stream = new Stream('php://temp', 'wb+');
        $stream->write($bytes);
        $stream->rewind();

        return new Response($stream, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline',
        ]);
    }

    private function csrf(ServerRequestInterface $request): string
    {
        return (string) $request->getAttribute(SessionMiddleware::ATTR_RAW_CSRF, '');
    }

    private function flash(ServerRequestInterface $request): ?string
    {
        $params = $request->getQueryParams();
        if (isset($params['cover_saved'])) {
            return 'Course image saved. It appears on the public course page when the course is published.';
        }
        if (isset($params['saved'])) {
            return 'Draft version saved.';
        }
        if (isset($params['catalogue_saved'])) {
            return 'Catalogue page saved. The public course page uses this layout after you publish.';
        }
        if (isset($params['assigned'])) {
            return 'Course Admin scope assigned.';
        }
        if (isset($params['published'])) {
            return 'Course version published. It is now locked and listed in the catalogue.';
        }
        if (isset($params['cloned'])) {
            return 'A new draft edition is ready. It is a copy of the one you selected — you can edit this copy. The original edition is unchanged.';
        }
        if (isset($params['batch_created'])) {
            return 'Batch created and open for applications.';
        }

        return null;
    }
}
