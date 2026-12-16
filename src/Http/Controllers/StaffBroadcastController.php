<?php

declare(strict_types=1);

namespace Academy\Http\Controllers;

use Academy\Application\Notifications\StaffBroadcastFormService;
use Academy\Application\Notifications\StaffBroadcastSendService;
use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Notifications\StaffBroadcastAudienceType;
use Academy\Domain\Security\AuthContext;
use Academy\Http\Middleware\AuthenticationMiddleware;
use Academy\Http\Middleware\SessionMiddleware;
use Academy\Infrastructure\View\PhpRenderer;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class StaffBroadcastController
{
    public function __construct(
        private readonly StaffBroadcastFormService $form,
        private readonly StaffBroadcastSendService $send,
        private readonly PhpRenderer $renderer,
    ) {
    }

    public function compose(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth($request);
        $context = $this->form->composeContext($auth);

        return $this->renderCompose($request, $context);
    }

    public function send(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth($request);
        $body = (array) $request->getParsedBody();
        $audienceType = isset($body['audience_type']) && is_string($body['audience_type'])
            ? $body['audience_type']
            : '';
        $courseIdRaw = isset($body['course_id']) && is_string($body['course_id']) ? trim($body['course_id']) : '';
        $courseId = $courseIdRaw !== '' && ctype_digit($courseIdRaw) ? (int) $courseIdRaw : null;
        $subject = isset($body['subject']) && is_string($body['subject']) ? $body['subject'] : '';
        $message = isset($body['body']) && is_string($body['body']) ? $body['body'] : '';

        try {
            $broadcast = $this->send->send(
                $auth,
                $audienceType,
                $courseId,
                $subject,
                $message,
                $this->clientIp($request),
            );
        } catch (ValidationException $exception) {
            $context = $this->form->composeContext($auth);

            return $this->renderCompose(
                $request,
                $context,
                [
                    'audience_type' => $audienceType,
                    'course_id' => $courseIdRaw,
                    'subject' => trim($subject),
                    'body' => $message,
                ],
                $exception->fields(),
                422,
            );
        }

        return new RedirectResponse(
            '/admin/messages?sent=1&recipients=' . $broadcast->recipientCount,
            303,
        );
    }

    /**
     * @param array{
     *   can_send_all: bool,
     *   courses: list<\Academy\Domain\Courses\Course>,
     *   recent: list<\Academy\Domain\Notifications\StaffBroadcast>
     * } $context
     * @param array<string, string> $values
     * @param array<string, list<string>> $errors
     */
    private function renderCompose(
        ServerRequestInterface $request,
        array $context,
        array $values = [
            'audience_type' => StaffBroadcastAudienceType::COURSE,
            'course_id' => '',
            'subject' => '',
            'body' => '',
        ],
        array $errors = [],
        int $status = 200,
    ): ResponseInterface {
        $params = $request->getQueryParams();
        $sent = isset($params['sent']) && (string) $params['sent'] === '1';
        $recipientCount = isset($params['recipients']) && is_string($params['recipients']) && ctype_digit($params['recipients'])
            ? (int) $params['recipients']
            : null;

        $html = $this->renderer->render('pages/admin/messages/compose', [
            'title' => 'Message learners',
            'csrf' => (string) $request->getAttribute(SessionMiddleware::ATTR_RAW_CSRF, ''),
            'canSendAll' => $context['can_send_all'],
            'courses' => $context['courses'],
            'recent' => $context['recent'],
            'values' => $values,
            'errors' => $errors,
            'sent' => $sent,
            'sentRecipientCount' => $recipientCount,
        ]);

        return new HtmlResponse($html, $status);
    }

    private function auth(ServerRequestInterface $request): AuthContext
    {
        $auth = $request->getAttribute(AuthenticationMiddleware::ATTR_AUTH);
        if (!$auth instanceof AuthContext || !$auth->authenticated) {
            throw new AuthenticationException('Authentication required.');
        }

        return $auth;
    }

    private function clientIp(ServerRequestInterface $request): string
    {
        $clientIp = $request->getServerParams()['REMOTE_ADDR'] ?? '0.0.0.0';
        if (!is_string($clientIp) || $clientIp === '') {
            return '0.0.0.0';
        }

        return $clientIp;
    }
}
