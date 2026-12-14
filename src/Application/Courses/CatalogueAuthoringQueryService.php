<?php

declare(strict_types=1);

namespace Academy\Application\Courses;

use Academy\Domain\Courses\BatchAvailabilityEvaluator;
use Academy\Domain\Courses\BatchRepository;
use Academy\Domain\Courses\CourseDocumentRequirementRepository;
use Academy\Domain\Courses\CourseRepository;
use Academy\Domain\Courses\EligibilityRuleRepository;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Security\AuthContext;

final class CatalogueAuthoringQueryService
{
    public function __construct(
        private readonly CourseAdminAccessGuard $access,
        private readonly CourseRepository $courses,
        private readonly EligibilityRuleRepository $eligibilityRules,
        private readonly CourseDocumentRequirementRepository $documentRequirements,
        private readonly BatchRepository $batches,
        private readonly BatchAvailabilityEvaluator $availability,
    ) {
    }

    /**
     * @return array{
     *   course: \Academy\Domain\Courses\Course,
     *   version: \Academy\Domain\Courses\CourseVersion,
     *   eligibilityRules: list<\Academy\Domain\Courses\EligibilityRule>,
     *   documentRequirements: list<\Academy\Domain\Courses\CourseDocumentRequirement>,
     *   batches: list<array{batch: \Academy\Domain\Courses\Batch, availability: \Academy\Domain\Courses\BatchAvailability}>
     * }
     */
    public function preview(AuthContext $auth, int $courseId, int $versionId): array
    {
        $at = $this->access->nowUtc();
        $version = $this->access->requireVersionViewable($auth, $courseId, $versionId, $at);
        $course = $this->courses->findById($courseId);
        if ($course === null) {
            throw new NotFoundException('Course not found.');
        }

        $batches = [];
        foreach ($this->batches->listByCourseVersionId($versionId) as $batch) {
            $batches[] = [
                'batch' => $batch,
                'availability' => $this->availability->evaluate($course, $version, $batch),
            ];
        }

        return [
            'course' => $course,
            'version' => $version,
            'eligibilityRules' => $this->eligibilityRules->listByCourseVersionId($versionId),
            'documentRequirements' => $this->documentRequirements->listByCourseVersionId($versionId),
            'batches' => $batches,
        ];
    }
}
