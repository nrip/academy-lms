<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use Academy\Application\Audit\AuditService;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Application\Security\RateLimiter;
use Academy\Domain\Audit\LearningAuditPayload;
use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\AuthorizationException;
use Academy\Domain\Exception\DomainRuleException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Learning\EnrolmentRepository;
use Academy\Domain\Learning\LearningQuestionAudience;
use Academy\Domain\Learning\LearningQuestionBodyPolicy;
use Academy\Domain\Learning\LearningQuestionRepository;
use Academy\Domain\Learning\LearningQuestionResponseAuthorRole;
use Academy\Domain\Learning\LearningQuestionResponseRepository;
use Academy\Domain\Learning\LearningQuestionStatus;
use Academy\Domain\Notifications\TransactionalNotificationEventTypes;
use Academy\Domain\Outbox\OutboxWriter;
use Academy\Domain\Security\AuthContext;
use Academy\Infrastructure\Database\TransactionManager;
use DateTimeImmutable;
use DateTimeZone;

final class ReplyToClassmatesQuestionService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly EnrolmentRepository $enrolments,
        private readonly LearningQuestionRepository $questions,
        private readonly LearningQuestionResponseRepository $responses,
        private readonly OutboxWriter $outbox,
        private readonly AuditService $audit,
        private readonly TransactionManager $transactions,
        private readonly RateLimiter $rateLimiter,
    ) {
    }

    public function reply(AuthContext $auth, int $questionId, string $body): int
    {
        $userId = $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.reply_course');
        $this->rateLimiter->hit('learning.question.peer_reply', [
            ['type' => 'user', 'value' => (string) $userId],
        ]);

        $question = $this->questions->findById($questionId);
        if ($question === null) {
            throw new NotFoundException('Question not found.');
        }
        if ($question->audience !== LearningQuestionAudience::CLASSMATES) {
            throw new DomainRuleException('Only classmates questions accept peer replies.');
        }
        LearningQuestionBodyPolicy::assertCanRespond($question);
        if ($question->belongsToAsker($userId)) {
            throw new DomainRuleException('You cannot reply to your own question as a classmate.');
        }
        if (!$this->enrolments->hasActiveEnrolmentOnCourse($userId, $question->courseId)) {
            throw new AuthorizationException('An active enrolment on this course is required to reply.');
        }

        $normalized = LearningQuestionBodyPolicy::normalizeResponse($body);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $this->transactions->run(function () use ($question, $userId, $normalized, $now): int {
            $responseId = $this->responses->insert(
                $question->questionId,
                $userId,
                $normalized,
                $now,
                LearningQuestionResponseAuthorRole::CLASSMATE,
            );

            $marked = $this->questions->markAnswered($question->questionId, $now);
            $previousStatus = $question->status;
            $nextStatus = $marked ? LearningQuestionStatus::ANSWERED : $question->status;

            $this->outbox->enqueue(
                TransactionalNotificationEventTypes::QUESTION_PEER_REPLIED,
                'learning_question',
                (string) $question->questionId,
                [
                    'question_id' => $question->questionId,
                    'response_id' => $responseId,
                    'enrolment_id' => $question->enrolmentId,
                    'content_id' => $question->contentId,
                    'course_id' => $question->courseId,
                    'recipient_user_id' => $question->askedByUserId,
                ],
                TransactionalNotificationEventTypes::QUESTION_PEER_REPLIED . ':' . $question->questionId . ':' . $responseId,
            );

            $this->audit->record(
                new LearningAuditPayload(
                    action: 'learning.question.peer_replied',
                    entityType: 'learning_question',
                    entityId: (string) $question->questionId,
                    previous: [
                        'status' => $previousStatus,
                    ],
                    next: [
                        'question_id' => $question->questionId,
                        'response_id' => $responseId,
                        'enrolment_id' => $question->enrolmentId,
                        'content_id' => $question->contentId,
                        'course_id' => $question->courseId,
                        'user_id' => $userId,
                        'status' => $nextStatus,
                        'audience' => $question->audience,
                    ],
                ),
                actorType: 'user',
                actorUserId: $userId,
                source: 'learning_qa',
            );

            return $responseId;
        });
    }

    private function requireUser(AuthContext $auth): int
    {
        if ($auth->userId === null) {
            throw new AuthenticationException('Authentication required.');
        }

        return $auth->userId;
    }
}
