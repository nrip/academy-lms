<?php

declare(strict_types=1);

namespace Academy\Application\Courses;

use Academy\Application\Audit\AuditService;
use Academy\Domain\Audit\CoursesAuditPayload;
use Academy\Domain\Courses\CatalogueFaq;
use Academy\Domain\Courses\CatalogueLayout;
use Academy\Domain\Courses\CourseVersion;
use Academy\Domain\Courses\CourseVersionRepository;
use Academy\Domain\Courses\FacultyRoster;
use Academy\Domain\Courses\RestrictedHtmlSanitiser;
use Academy\Domain\Exception\ConflictException;
use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Security\AuthContext;
use Academy\Infrastructure\Database\ConnectionFactory;

final class UpdateDraftCataloguePageService
{
    public function __construct(
        private readonly CourseAdminAccessGuard $access,
        private readonly CourseVersionRepository $courseVersions,
        private readonly ConnectionFactory $connections,
        private readonly AuditService $audit,
        private readonly RestrictedHtmlSanitiser $html = new RestrictedHtmlSanitiser(),
    ) {
    }

    /**
     * @param array<string, mixed> $input
     */
    public function update(AuthContext $auth, int $courseId, int $versionId, array $input): CourseVersion
    {
        $actorUserId = $this->access->requireUserId($auth);
        $at = $this->access->nowUtc();
        $before = $this->access->requireVersionEditable($auth, $courseId, $versionId, $at);

        $fields = $this->normalize($input);

        $pdo = $this->connections->connection();
        $pdo->beginTransaction();
        try {
            $updated = $this->courseVersions->updateDraftCataloguePage($versionId, $fields);
            if (!$updated) {
                throw new ConflictException(
                    'This CourseVersion is locked and immutable. Create Version N+1 to make changes.',
                );
            }

            $this->audit->record(
                new CoursesAuditPayload(
                    action: 'course_version.catalogue_updated',
                    entityType: 'course_version',
                    entityId: (string) $versionId,
                    previous: [
                        'version_id' => $before->versionId,
                        'block_count' => count($before->cataloguePage()->blocks),
                        'faculty_count' => count($before->facultyMembers()),
                    ],
                    next: [
                        'version_id' => $versionId,
                        'block_count' => count($fields['catalogue_layout']['blocks'] ?? []),
                        'faculty_count' => is_array($fields['faculty']) ? count($fields['faculty']) : 0,
                    ],
                ),
                actorType: 'user',
                actorUserId: $actorUserId,
                source: 'course_admin',
            );

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        $after = $this->courseVersions->findById($versionId);
        if ($after === null) {
            throw new ConflictException('Course version could not be loaded after update.');
        }

        return $after;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *   description: string,
     *   learning_objectives: string,
     *   intended_audience: string,
     *   syllabus_summary: string,
     *   faq: ?array<int, mixed>,
     *   faculty: ?array<int, mixed>,
     *   catalogue_layout: array<string, mixed>
     * }
     */
    private function normalize(array $input): array
    {
        $description = $this->requiredCopy((string) ($input['description'] ?? ''), 'Overview');
        $objectives = $this->requiredCopy((string) ($input['learning_objectives'] ?? ''), 'What you will learn');
        $audience = $this->requiredCopy((string) ($input['intended_audience'] ?? ''), 'Who should attend');
        $syllabus = $this->requiredCopy((string) ($input['syllabus_summary'] ?? ''), 'Syllabus summary');

        $reset = isset($input['reset_layout']) && (string) $input['reset_layout'] === '1';
        $layout = $reset
            ? CatalogueLayout::default()
            : CatalogueLayout::fromInput($input['blocks'] ?? null, $this->html);

        return [
            'description' => $description,
            'learning_objectives' => $objectives,
            'intended_audience' => $audience,
            'syllabus_summary' => $syllabus,
            'faq' => CatalogueFaq::fromInput($input['faq_question'] ?? null, $input['faq_answer'] ?? null, $this->html),
            'faculty' => FacultyRoster::fromInput(
                $input['faculty_name'] ?? null,
                $input['faculty_credentials'] ?? null,
                $input['faculty_bio'] ?? null,
                $this->html,
            ),
            'catalogue_layout' => $layout->toArray(),
        ];
    }

    private function requiredCopy(string $raw, string $label): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            throw new ValidationException($label . ' is required.');
        }
        if ($trimmed !== strip_tags($trimmed)) {
            return $this->html->sanitise($trimmed);
        }

        return $trimmed;
    }
}
