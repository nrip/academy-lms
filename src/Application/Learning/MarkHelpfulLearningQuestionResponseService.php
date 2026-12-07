<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use Academy\Application\Audit\AuditService;
use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Audit\LearningAuditPayload;
use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\AuthorizationException;
use Academy\Domain\Exception\ConflictException;
use Academy\Domain\Exception\DomainRuleException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Learning\LearningQuestionAudience;
use Academy\Domain\Learning\LearningQuestionRepository;
use Academy\Domain\Learning\LearningQuestionResponseRepository;
use Academy\Domain\Security\AuthContext;
use Academy\Infrastructure\Database\TransactionManager;
use DateTimeImmutable;
use DateTimeZone;

final class MarkHelpfulLearningQuestionResponseService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly LearningQuestionRepository $questions,
        private readonly LearningQuestionResponseRepository $responses,
        private readonly AuditService $audit,
        private readonly TransactionManager $transactions,
    ) {
    }

    public function mark(AuthContext $auth, int $questionId, int $responseId): void
    {
        $userId = $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.question.mark_helpful_own');

        $question = $this->questions->findById($questionId);
        if ($question === null) {
            throw new NotFoundException('Question not found.');
        }
        if (!$question->belongsToAsker($userId)) {
            throw new AuthorizationException('Only the asker can mark a helpful response.');
        }
        if ($question->audience !== LearningQuestionAudience::CLASSMATES) {
            throw new DomainRuleException('Helpful marks apply to classmates questions only.');
        }
        if ($question->isClosed()) {
            throw new DomainRuleException('This question is closed.');
        }

        $response = $this->responses->findById($responseId);
        if ($response === null || $response->questionId !== $questionId) {
            throw new NotFoundException('Response not found.');
        }

        if ($question->helpfulResponseId === $responseId) {
            return;
        }
        if ($question->helpfulResponseId !== null) {
            throw new ConflictException('A helpful response is already marked for this question.');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->transactions->run(function () use ($question, $responseId, $userId, $now): void {
            $ok = $this->questions->markHelpfulResponse($question->questionId, $responseId, $now);
            if (!$ok) {
                throw new ConflictException('A helpful response is already marked for this question.');
            }

            $this->audit->record(
                new LearningAuditPayload(
                    action: 'learning.question.marked_helpful',
                    entityType: 'learning_question',
                    entityId: (string) $question->questionId,
                    previous: [
                        'helpful_response_id' => null,
                    ],
                    next: [
                        'question_id' => $question->questionId,
                        'response_id' => $responseId,
                        'helpful_response_id' => $responseId,
                        'user_id' => $userId,
                        'audience' => $question->audience,
                    ],
                ),
                actorType: 'user',
                actorUserId: $userId,
                source: 'learning_qa',
            );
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
