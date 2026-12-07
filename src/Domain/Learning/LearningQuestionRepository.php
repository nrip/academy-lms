<?php

declare(strict_types=1);

namespace Academy\Domain\Learning;

use DateTimeImmutable;

interface LearningQuestionRepository
{
    /**
     * @param array{
     *   enrolment_id: int,
     *   content_id: int,
     *   course_id: int,
     *   course_version_id: int,
     *   batch_id: int,
     *   module_id: int,
     *   asked_by_user_id: int,
     *   body: string,
     *   audience: string,
     *   category: ?string,
     *   asked_at: DateTimeImmutable
     * } $data
     */
    public function insert(array $data): int;

    public function findById(int $questionId): ?LearningQuestion;

    /**
     * @return list<LearningQuestion>
     */
    public function listForEnrolmentAndContent(int $enrolmentId, int $contentId): array;

    /**
     * Lesson threads visible on a course player: own private/academy questions plus
     * classmates questions for the same course and lesson.
     *
     * @return list<LearningQuestion>
     */
    public function listVisibleForLesson(int $courseId, int $contentId, int $viewerUserId): array;

    /**
     * @return list<LearningQuestion>
     */
    public function listForEnrolment(int $enrolmentId, int $limit = 50): array;

    /**
     * @param list<int> $courseIds
     * @return list<LearningQuestion>
     */
    public function listOpenForCourses(array $courseIds, int $limit = 50): array;

    /**
     * @param list<int> $courseIds
     * @return list<LearningQuestion>
     */
    public function listForCourses(array $courseIds, int $limit = 50): array;

    public function markAnswered(int $questionId, DateTimeImmutable $at): bool;

    public function markClosed(int $questionId, int $closedByUserId, DateTimeImmutable $at): bool;

    /**
     * Sets helpful_response_id once. Returns false when already set to a different response.
     */
    public function markHelpfulResponse(int $questionId, int $responseId, DateTimeImmutable $at): bool;

    /**
     * @return list<LearningQuestion>
     */
    public function listAcademy(int $limit = 50): array;
}
