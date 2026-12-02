<?php

declare(strict_types=1);

namespace Academy\Application\Learning;

use Academy\Application\RBAC\AuthorizationService;
use Academy\Domain\Assessments\AssessmentAttemptRepository;
use Academy\Domain\Assessments\AssessmentRepository;
use Academy\Domain\Courses\ContentItemRepository;
use Academy\Domain\Courses\ContentItemType;
use Academy\Domain\Courses\CourseRepository;
use Academy\Domain\Courses\CourseVersionRepository;
use Academy\Domain\Courses\LiveSessionProvider;
use Academy\Domain\Courses\ModuleRepository;
use Academy\Domain\Courses\PodcastUrlPolicy;
use Academy\Domain\Courses\RestrictedHtmlSanitiser;
use Academy\Domain\Courses\SafeVideoEmbedBuilder;
use Academy\Domain\Courses\VideoDeliveryMode;
use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Learning\ContentProgress;
use Academy\Domain\Learning\ContentProgressCompletionStatus;
use Academy\Domain\Learning\ContentProgressRepository;
use Academy\Domain\Learning\EnrolmentLifecycleStatus;
use Academy\Domain\Learning\EnrolmentRepository;
use Academy\Domain\Learning\ModuleReleasePolicy;
use Academy\Domain\Learning\PlayerAccessPolicy;
use Academy\Domain\Security\AuthContext;
use DateTimeImmutable;
use DateTimeZone;

final class LearnerPlayerQueryService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly EnrolmentRepository $enrolments,
        private readonly CourseRepository $courses,
        private readonly CourseVersionRepository $courseVersions,
        private readonly ModuleRepository $modules,
        private readonly ContentItemRepository $contentItems,
        private readonly ContentProgressRepository $progress,
        private readonly PlayerAccessPolicy $accessPolicy,
        private readonly ModuleReleasePolicy $releasePolicy,
        private readonly AssessmentRepository $assessments,
        private readonly AssessmentAttemptRepository $assessmentAttempts,
        private readonly SafeVideoEmbedBuilder $videoEmbeds = new SafeVideoEmbedBuilder(),
        private readonly RestrictedHtmlSanitiser $html = new RestrictedHtmlSanitiser(),
    ) {
    }

    public function outline(AuthContext $auth, int $enrolmentId): LearnerPlayerOutlineView
    {
        $userId = $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.content.access');

        $enrolment = $this->enrolments->findById($enrolmentId);
        if ($enrolment === null) {
            throw new NotFoundException('Enrolment not found.');
        }
        $this->accessPolicy->assertCanViewOutline($enrolment, $userId);

        $course = $this->courses->findById($enrolment->courseId);
        $version = $this->courseVersions->findById($enrolment->courseVersionId);
        if ($course === null || $version === null) {
            throw new NotFoundException('Course version not found for enrolment.');
        }

        $modules = $this->modules->listByCourseVersionId($enrolment->courseVersionId);
        $items = $this->contentItems->listByCourseVersionId($enrolment->courseVersionId);
        $progressByContentId = $this->progressMap($enrolmentId);

        $contentAccessible = $enrolment->lifecycleStatus === EnrolmentLifecycleStatus::ACTIVE;
        $accessMessage = null;
        if ($enrolment->lifecycleStatus === EnrolmentLifecycleStatus::SCHEDULED) {
            $accessMessage = 'Your enrolment is scheduled. Content unlocks when the batch starts and the enrolment becomes Active.';
        }

        $moduleViews = [];
        $completedCount = 0;
        $totalCount = count($items);

        foreach ($modules as $module) {
            $unlocked = $contentAccessible
                && $this->releasePolicy->isModuleUnlocked(
                    $module,
                    $modules,
                    $items,
                    $progressByContentId,
                    $enrolment->activatedAt,
                );
            $unlocksAt = $this->releasePolicy->unlockAt($module, $enrolment->activatedAt);
            $itemViews = [];
            foreach ($items as $item) {
                if ($item->moduleId !== $module->moduleId) {
                    continue;
                }
                $progress = $progressByContentId[$item->contentId] ?? null;
                $completed = $progress !== null && $progress->isCompleted();
                if ($completed) {
                    ++$completedCount;
                }
                $accessible = $contentAccessible
                    && $this->releasePolicy->isContentAccessible(
                        $item,
                        $modules,
                        $items,
                        $progressByContentId,
                        $enrolment->activatedAt,
                    );
                $itemViews[] = new LearnerPlayerItemView(
                    item: $item,
                    accessible: $accessible,
                    completionStatus: $progress === null
                        ? ContentProgressCompletionStatus::NOT_STARTED
                        : $progress->completionStatus,
                    completed: $completed,
                );
            }
            $moduleViews[] = new LearnerPlayerModuleView($module, $unlocked, $itemViews, $unlocksAt);
        }

        return new LearnerPlayerOutlineView(
            enrolment: $enrolment,
            courseTitle: $course->masterTitle,
            versionTitle: $version->title,
            courseSlug: $course->slug,
            hasCover: $course->hasCover(),
            contentAccessible: $contentAccessible,
            accessMessage: $accessMessage,
            completedCount: $completedCount,
            totalCount: $totalCount,
            modules: $moduleViews,
        );
    }

    public function item(AuthContext $auth, int $enrolmentId, int $contentId): LearnerPlayerItemDetailView
    {
        $userId = $this->requireUser($auth);
        $this->authorization->require($auth, 'learning.content.access');

        $enrolment = $this->enrolments->findById($enrolmentId);
        if ($enrolment === null) {
            throw new NotFoundException('Enrolment not found.');
        }
        $this->accessPolicy->assertCanAccessContent($enrolment, $userId);

        $course = $this->courses->findById($enrolment->courseId);
        $version = $this->courseVersions->findById($enrolment->courseVersionId);
        if ($course === null || $version === null) {
            throw new NotFoundException('Course version not found for enrolment.');
        }

        $modules = $this->modules->listByCourseVersionId($enrolment->courseVersionId);
        $items = $this->contentItems->listByCourseVersionId($enrolment->courseVersionId);
        $target = null;
        foreach ($items as $item) {
            if ($item->contentId === $contentId) {
                $target = $item;
                break;
            }
        }
        if ($target === null) {
            throw new NotFoundException('Content item not found on this CourseVersion.');
        }

        $progressByContentId = $this->progressMap($enrolmentId);
        if (!$this->releasePolicy->isContentAccessible(
            $target,
            $modules,
            $items,
            $progressByContentId,
            $enrolment->activatedAt,
        )) {
            throw new \Academy\Domain\Exception\ConflictException(
                'This content is locked until prior mandatory items are completed or its release date arrives.',
            );
        }

        $module = null;
        foreach ($modules as $candidate) {
            if ($candidate->moduleId === $target->moduleId) {
                $module = $candidate;
                break;
            }
        }
        if ($module === null) {
            throw new NotFoundException('Module not found for content item.');
        }

        $at = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $progress = $this->progress->recordAccess($enrolmentId, $contentId, $at);

        $canMarkComplete = in_array($target->contentType, ContentItemType::learnerMarkCompleteTypes(), true)
            && !$progress->isCompleted();
        $blockedReason = null;
        $assessment = null;
        $inProgressAttempt = null;
        $attemptsUsed = 0;
        if ($target->contentType === ContentItemType::MCQ_ASSESSMENT) {
            $canMarkComplete = false;
            $assessment = $this->assessments->findByContentId($target->contentId);
            if ($assessment !== null) {
                $inProgressAttempt = $this->assessmentAttempts->findInProgress(
                    $assessment->assessmentId,
                    $enrolmentId,
                );
                $attemptsUsed = $this->assessmentAttempts->countSubmittedOrTimedOut(
                    $assessment->assessmentId,
                    $enrolmentId,
                );
            } else {
                $blockedReason = 'Assessment configuration is not available for this item.';
            }
        } elseif ($progress->isCompleted()) {
            $blockedReason = 'Already marked complete.';
            $canMarkComplete = false;
        }

        $previousContentId = null;
        $nextContentId = null;
        $found = false;
        foreach ($items as $item) {
            if ($item->contentId === $contentId) {
                $found = true;
                continue;
            }
            if (!$found) {
                $previousContentId = $item->contentId;
            } elseif ($nextContentId === null) {
                $nextContentId = $item->contentId;
            }
        }

        $videoEmbedUrl = null;
        $videoWatchUrl = null;
        if ($target->contentType === ContentItemType::VIDEO
            && $target->videoUrl !== null
            && $target->videoDeliveryMode !== null
        ) {
            try {
                $source = $this->videoEmbeds->build($target->videoUrl, $target->videoDeliveryMode);
                $videoWatchUrl = $source->sourceUrl;
                $videoEmbedUrl = $source->embedUrl;
            } catch (\Throwable) {
                // Stored rows should already be valid; fall back to raw HTTPS watch URL when re-parse fails.
                if (str_starts_with($target->videoUrl, 'https://')) {
                    $videoWatchUrl = $target->videoUrl;
                }
            }
            if ($target->videoDeliveryMode === VideoDeliveryMode::EXTERNAL_LINK) {
                $videoEmbedUrl = null;
            }
        }

        $richTextHtml = null;
        if ($target->contentType === ContentItemType::RICH_TEXT && $target->bodyText !== null) {
            try {
                $richTextHtml = $this->html->sanitise($target->bodyText);
            } catch (\Throwable) {
                $richTextHtml = null;
            }
        }

        $podcastDirect = $target->contentType === ContentItemType::PODCAST
            && $target->delivery->podcastUrl !== null
            && PodcastUrlPolicy::isDirectAudioFile($target->delivery->podcastUrl);

        $mediaPath = null;
        if (in_array($target->contentType, [ContentItemType::PDF, ContentItemType::AUDIO], true)
            || ($target->contentType === ContentItemType::VIDEO && $target->videoDeliveryMode === VideoDeliveryMode::UPLOAD)
        ) {
            if ($target->objectKey !== null && str_starts_with($target->objectKey, 'learning/media/')) {
                $mediaPath = '/learning/enrolments/' . $enrolmentId . '/items/' . $contentId . '/media';
            }
        }

        $liveProviderLabel = null;
        if ($target->contentType === ContentItemType::LIVE_SESSION && $target->delivery->liveProvider !== null) {
            $liveProviderLabel = LiveSessionProvider::label($target->delivery->liveProvider);
        }

        return new LearnerPlayerItemDetailView(
            enrolment: $enrolment,
            courseTitle: $course->masterTitle,
            versionTitle: $version->title,
            module: $module,
            item: $target,
            progress: $progress,
            canMarkComplete: $canMarkComplete,
            markCompleteBlockedReason: $blockedReason,
            previousContentId: $previousContentId,
            nextContentId: $nextContentId,
            assessment: $assessment,
            inProgressAttempt: $inProgressAttempt,
            assessmentAttemptsUsed: $attemptsUsed,
            videoEmbedUrl: $videoEmbedUrl,
            videoWatchUrl: $videoWatchUrl,
            richTextHtml: $richTextHtml,
            podcastDirect: $podcastDirect,
            mediaPath: $mediaPath,
            liveProviderLabel: $liveProviderLabel,
        );
    }

    /**
     * @return array<int, ContentProgress|null>
     */
    private function progressMap(int $enrolmentId): array
    {
        $map = [];
        foreach ($this->progress->listByEnrolmentId($enrolmentId) as $row) {
            $map[$row->contentId] = $row;
        }

        return $map;
    }

    private function requireUser(AuthContext $auth): int
    {
        if ($auth->userId === null) {
            throw new AuthenticationException('Authentication required.');
        }

        return $auth->userId;
    }
}
