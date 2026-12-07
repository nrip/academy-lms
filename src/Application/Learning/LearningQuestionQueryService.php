<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use Academy\Application\Courses\CourseAdminAccessGuard;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Courses\ContentItemType;
use Academy\Domain\Courses\CourseRepository;
use Academy\Domain\Courses\ModuleRepository;
use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Identity\LearnerProfileRepository;
use Academy\Domain\Learning\EnrolmentRepository;
use Academy\Domain\Learning\LearningQuestion;
use Academy\Domain\Learning\LearningQuestionAudience;
use Academy\Domain\Learning\LearningQuestionCategory;
use Academy\Domain\Learning\LearningQuestionRepository;
use Academy\Domain\Learning\LearningQuestionResponseAuthorRole;
use Academy\Domain\Learning\LearningQuestionResponseRepository;
use Academy\Domain\Learning\LearningQuestionStatus;
use Academy\Domain\Learning\PlayerAccessPolicy;
use Academy\Domain\Security\AuthContext;
use Academy\Infrastructure\Database\ConnectionFactory;
use DateTimeImmutable;
use DateTimeZone;

final class LearningQuestionQueryService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly CourseAdminAccessGuard $access,
        private readonly EnrolmentRepository $enrolments,
        private readonly LearningQuestionRepository $questions,
        private readonly LearningQuestionResponseRepository $responses,
        private readonly CourseRepository $courses,
        private readonly ModuleRepository $modules,
        private readonly PlayerAccessPolicy $accessPolicy,
        private readonly LearnerProfileRepository $profiles,
        private readonly ConnectionFactory $connections,
    ) {
    }

    /**
     * @return list<LearningQuestionThreadItemView>
     */
    public function lessonThread(AuthContext $auth, int $enrolmentId, int $contentId): array
    {
        $userId = $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.view_own');

        $enrolment = $this->enrolments->findById($enrolmentId);
        if ($enrolment === null) {
            throw new NotFoundException('Enrolment not found.');
        }
        $this->accessPolicy->assertCanAccessContent($enrolment, $userId);

        $threads = [];
        foreach ($this->questions->listVisibleForLesson($enrolment->courseId, $contentId, $userId) as $question) {
            if (!$question->isVisibleToLearner($userId)) {
                continue;
            }
            $threads[] = $this->threadItem($auth, $question, $userId);
        }

        return $threads;
    }

    /**
     * Own-question counts for an enrolment (dashboard / outline).
     *
     * @return array{open: int, answered: int, closed: int, recent: list<LearningQuestionThreadItemView>}
     */
    public function enrolmentStatusSummary(AuthContext $auth, int $enrolmentId): array
    {
        $userId = $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.view_own');

        $enrolment = $this->enrolments->findById($enrolmentId);
        if ($enrolment === null) {
            throw new NotFoundException('Enrolment not found.');
        }
        $this->accessPolicy->assertCanAccessContent($enrolment, $userId);

        $open = 0;
        $answered = 0;
        $closed = 0;
        $recent = [];
        foreach ($this->questions->listForEnrolment($enrolmentId, 20) as $question) {
            if (!$question->belongsToAsker($userId)) {
                continue;
            }
            if ($question->status === LearningQuestionStatus::OPEN) {
                ++$open;
            } elseif ($question->status === LearningQuestionStatus::ANSWERED) {
                ++$answered;
            } else {
                ++$closed;
            }
            if (count($recent) < 5) {
                $recent[] = $this->threadItem($auth, $question, $userId);
            }
        }

        return [
            'open' => $open,
            'answered' => $answered,
            'closed' => $closed,
            'recent' => $recent,
        ];
    }

    public function canAskOnLesson(string $contentType): bool
    {
        return $contentType !== ContentItemType::MCQ_ASSESSMENT;
    }

    /**
     * @param list<int> $courseIds
     * @return list<FacultyQuestionQueueItemView>
     */
    public function facultyQueue(AuthContext $auth, array $courseIds): array
    {
        $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.view_scoped');

        $items = [];
        foreach ($this->questions->listForCourses($courseIds, 40) as $question) {
            $items[] = $this->queueItem($question);
        }

        return $items;
    }

    public function facultyDetail(AuthContext $auth, int $questionId): FacultyQuestionDetailView
    {
        $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.view_scoped');

        $question = $this->questions->findById($questionId);
        if ($question === null) {
            throw new NotFoundException('Question not found.');
        }
        if ($question->audience === LearningQuestionAudience::ACADEMY) {
            throw new NotFoundException('Question not found.');
        }

        $at = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->access->requireCourseInScope($auth, $question->courseId, $at);

        return $this->staffDetail($auth, $question, 'learning.question.respond');
    }

    /**
     * @return list<FacultyQuestionQueueItemView>
     */
    public function academyQueue(AuthContext $auth): array
    {
        $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.respond_academy');

        $items = [];
        foreach ($this->questions->listAcademy(40) as $question) {
            $items[] = $this->queueItem($question);
        }

        return $items;
    }

    public function academyDetail(AuthContext $auth, int $questionId): FacultyQuestionDetailView
    {
        $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.respond_academy');

        $question = $this->questions->findById($questionId);
        if ($question === null || $question->audience !== LearningQuestionAudience::ACADEMY) {
            throw new NotFoundException('Question not found.');
        }

        return $this->staffDetail($auth, $question, 'learning.question.respond_academy');
    }

    private function staffDetail(AuthContext $auth, LearningQuestion $question, string $respondPermission): FacultyQuestionDetailView
    {
        $labels = $this->contextLabels($question);
        $canRespond = !$question->isClosed() && $this->authorization->check($auth, $respondPermission);

        return new FacultyQuestionDetailView(
            questionId: $question->questionId,
            courseTitle: $labels['course_title'],
            chapterTitle: $labels['chapter_title'],
            lessonTitle: $labels['lesson_title'],
            learnerName: $this->displayName($question->askedByUserId),
            body: $question->body,
            status: $question->status,
            statusLabel: $this->statusLabel($question->status),
            categoryLabel: $question->category !== null ? LearningQuestionCategory::label($question->category) : null,
            askedAt: $question->askedAt,
            canRespond: $canRespond,
            canClose: !$question->isClosed(),
            responses: $this->responseViews($question, null),
        );
    }

    private function threadItem(AuthContext $auth, LearningQuestion $question, int $viewerUserId): LearningQuestionThreadItemView
    {
        $isOwn = $question->belongsToAsker($viewerUserId);
        $canReply = $question->isClassmatesAudience()
            && !$question->isClosed()
            && !$isOwn
            && $this->authorization->check($auth, 'learning.question.reply_course')
            && $this->enrolments->hasActiveEnrolmentOnCourse($viewerUserId, $question->courseId);

        return new LearningQuestionThreadItemView(
            questionId: $question->questionId,
            body: $question->body,
            status: $question->status,
            statusLabel: $this->statusLabel($question->status),
            audience: $question->audience,
            audienceLabel: LearningQuestionAudience::label($question->audience),
            categoryLabel: $question->category !== null ? LearningQuestionCategory::label($question->category) : null,
            visibilityCopy: LearningQuestionAudience::visibilityCopy($question->audience),
            askerName: $this->displayName($question->askedByUserId),
            isOwn: $isOwn,
            canReply: $canReply,
            askedAt: $question->askedAt,
            canClose: $isOwn && !$question->isClosed(),
            responses: $this->responseViews($question, $viewerUserId),
        );
    }

    private function queueItem(LearningQuestion $question): FacultyQuestionQueueItemView
    {
        $labels = $this->contextLabels($question);

        return new FacultyQuestionQueueItemView(
            questionId: $question->questionId,
            courseTitle: $labels['course_title'],
            chapterTitle: $labels['chapter_title'],
            lessonTitle: $labels['lesson_title'],
            learnerName: $this->displayName($question->askedByUserId),
            status: $question->status,
            statusLabel: $this->statusLabel($question->status),
            categoryLabel: $question->category !== null ? LearningQuestionCategory::label($question->category) : null,
            askedAt: $question->askedAt,
        );
    }

    /**
     * @return list<LearningQuestionResponseItemView>
     */
    private function responseViews(LearningQuestion $question, ?int $viewerUserId): array
    {
        $canMarkHelpful = $viewerUserId !== null
            && $question->belongsToAsker($viewerUserId)
            && $question->isClassmatesAudience()
            && !$question->isClosed()
            && $question->helpfulResponseId === null;

        $views = [];
        foreach ($this->responses->listForQuestion($question->questionId) as $response) {
            $isHelpful = $question->helpfulResponseId === $response->responseId;
            $views[] = new LearningQuestionResponseItemView(
                responseId: $response->responseId,
                body: $response->body,
                responderName: $this->displayName($response->respondedByUserId),
                authorRole: $response->authorRole,
                authorRoleLabel: LearningQuestionResponseAuthorRole::label($response->authorRole),
                isHelpful: $isHelpful,
                canMarkHelpful: $canMarkHelpful && !$isHelpful,
                respondedAt: $response->respondedAt,
            );
        }

        return $views;
    }

    /**
     * @return array{course_title: string, chapter_title: string, lesson_title: string}
     */
    private function contextLabels(LearningQuestion $question): array
    {
        $course = $this->courses->findById($question->courseId);
        $module = $this->modules->findById($question->moduleId);
        $pdo = $this->connections->connection();
        $stmt = $pdo->prepare('SELECT title FROM content_items WHERE content_id = :id LIMIT 1');
        $stmt->execute(['id' => $question->contentId]);
        $lessonTitle = (string) ($stmt->fetchColumn() ?: 'Lesson');

        return [
            'course_title' => $course->masterTitle ?? 'Course',
            'chapter_title' => $module->title ?? 'Chapter',
            'lesson_title' => $lessonTitle,
        ];
    }

    private function displayName(int $userId): string
    {
        $profile = $this->profiles->findByUserId($userId);
        if ($profile !== null && $profile->preferredDisplayName !== null && trim($profile->preferredDisplayName) !== '') {
            return trim($profile->preferredDisplayName);
        }

        $pdo = $this->connections->connection();
        $stmt = $pdo->prepare('SELECT email FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $email = (string) ($stmt->fetchColumn() ?: '');

        return $email !== '' ? $email : 'Learner';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            LearningQuestionStatus::OPEN => 'Waiting for a response',
            LearningQuestionStatus::ANSWERED => 'Responded',
            LearningQuestionStatus::CLOSED => 'Closed',
            default => $status,
        };
    }

    private function requireUser(AuthContext $auth): int
    {
        if ($auth->userId === null) {
            throw new AuthenticationException('Authentication required.');
        }

        return $auth->userId;
    }
}
