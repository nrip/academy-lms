<?php

declare(strict_types=1);

namespace Academy\Application\Admissions;

/**
 * Maps ApplicationSubmissionPreconditions blocker codes to learner-facing copy and CTAs.
 */
final class ApplicationSubmissionBlockerPresenter
{
    /**
     * @return array{code: string, label: string, detail: string, href: string|null, action: string|null}
     */
    public static function present(string $blocker, int $applicationId): array
    {
        $base = '/applications/' . $applicationId;

        if (str_starts_with($blocker, 'document_missing:')) {
            $requirementId = self::suffixId($blocker);

            return [
                'code' => $blocker,
                'label' => 'Upload a required document',
                'detail' => 'A mandatory document has not been uploaded yet.',
                'href' => $requirementId !== null
                    ? $base . '/documents#requirement-' . $requirementId
                    : $base . '/documents',
                'action' => 'Upload document',
            ];
        }

        if (str_starts_with($blocker, 'document_scan_pending:')) {
            $requirementId = self::suffixId($blocker);

            return [
                'code' => $blocker,
                'label' => 'Document security scan in progress',
                'detail' => 'Wait for the scan to finish before submitting. This usually takes a short time.',
                'href' => $requirementId !== null
                    ? $base . '/documents#requirement-' . $requirementId
                    : $base . '/documents',
                'action' => 'View documents',
            ];
        }

        if (str_starts_with($blocker, 'document_scan_failed:')
            || str_starts_with($blocker, 'document_scan_not_clean:')
        ) {
            $requirementId = self::suffixId($blocker);

            return [
                'code' => $blocker,
                'label' => 'Replace a document that failed security scan',
                'detail' => 'Upload a clear PDF or image of the same document type.',
                'href' => $requirementId !== null
                    ? $base . '/documents#requirement-' . $requirementId
                    : $base . '/documents',
                'action' => 'Replace document',
            ];
        }

        if (str_starts_with($blocker, 'document_not_acceptable:')) {
            $requirementId = self::suffixId($blocker);

            return [
                'code' => $blocker,
                'label' => 'Update a document that cannot be submitted',
                'detail' => 'Replace the document so it meets the course requirements.',
                'href' => $requirementId !== null
                    ? $base . '/documents#requirement-' . $requirementId
                    : $base . '/documents',
                'action' => 'Fix document',
            ];
        }

        return match ($blocker) {
            'mobile_unverified' => [
                'code' => $blocker,
                'label' => 'Verify your mobile number',
                'detail' => 'We need a verified mobile number before you can submit this application.',
                'href' => '/verify-mobile',
                'action' => 'Verify mobile',
            ],
            'email_unverified' => [
                'code' => $blocker,
                'label' => 'Verify your email address',
                'detail' => 'Confirm the email on your account before submitting.',
                'href' => '/verify-email/resend',
                'action' => 'Resend verification',
            ],
            'declaration_required' => [
                'code' => $blocker,
                'label' => 'Accept the application declaration',
                'detail' => 'Confirm that the information you provided is accurate.',
                'href' => $base . '/edit',
                'action' => 'Accept declaration',
            ],
            'profile_incomplete' => [
                'code' => $blocker,
                'label' => 'Complete your learner profile',
                'detail' => 'Fill in the required personal, professional and registration details.',
                'href' => '/profile',
                'action' => 'Complete profile',
            ],
            'account_not_active' => [
                'code' => $blocker,
                'label' => 'Your account is not active',
                'detail' => 'Contact support if you need help reactivating your account.',
                'href' => null,
                'action' => null,
            ],
            'application_not_draft' => [
                'code' => $blocker,
                'label' => 'This application is no longer a draft',
                'detail' => 'Return to the application overview for the current next step.',
                'href' => $base,
                'action' => 'View application',
            ],
            default => [
                'code' => $blocker,
                'label' => 'Resolve a submission requirement',
                'detail' => 'Something still needs attention before you can submit.',
                'href' => $base,
                'action' => 'View application',
            ],
        };
    }

    /**
     * @param list<string> $blockers
     * @return list<array{code: string, label: string, detail: string, href: string|null, action: string|null}>
     */
    public static function presentMany(array $blockers, int $applicationId): array
    {
        $items = [];
        foreach ($blockers as $blocker) {
            $items[] = self::present($blocker, $applicationId);
        }

        return $items;
    }

    private static function suffixId(string $blocker): ?int
    {
        $parts = explode(':', $blocker, 2);
        if (!isset($parts[1]) || !ctype_digit($parts[1])) {
            return null;
        }

        return (int) $parts[1];
    }
}
