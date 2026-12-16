<?php

declare(strict_types=1);

namespace Academy\Http\Middleware;

use Academy\Domain\Exception\AuthenticationException;
use Academy\Domain\Exception\AuthorizationException;
use Academy\Domain\Exception\AuthVersionCeilingException;
use Academy\Domain\Exception\ConflictException;
use Academy\Domain\Exception\CsrfException;
use Academy\Domain\Exception\DomainRuleException;
use Academy\Domain\Exception\ExternalServiceException;
use Academy\Domain\Exception\NotFoundException;
use Academy\Domain\Exception\RateLimitExceededException;
use Academy\Domain\Exception\ServiceUnavailableException;
use Academy\Domain\Exception\ValidationException;
use Academy\Domain\Security\AuthContext;
use Academy\Http\Security\SecurityHeaderPolicy;
use Academy\Http\Security\SessionCookieClearance;
use Academy\Http\Security\SessionCookieSettings;
use Academy\Infrastructure\View\PhpRenderer;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

final class ExceptionHandlerMiddleware implements MiddlewareInterface
{
    use RecordsMiddlewareOrder;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly PhpRenderer $renderer,
        private readonly SecurityHeaderPolicy $securityHeaders,
        private readonly SessionCookieSettings $sessionCookies,
        private readonly bool $debug,
        private readonly string $environment,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $request = $this->trace($request, 'ExceptionHandler');

        $clearance = new SessionCookieClearance();
        $request = $request->withAttribute(SessionCookieClearance::ATTR, $clearance);

        try {
            return $handler->handle($request);
        } catch (Throwable $exception) {
            $response = $this->toResponse($request, $exception);
            if ($clearance->shouldClear()) {
                $response = $this->withClearedSessionCookies($response);
            }

            return $this->securityHeaders->apply($request, $response);
        }
    }

    private function withClearedSessionCookies(ResponseInterface $response): ResponseInterface
    {
        $kept = [];
        foreach ($response->getHeader('Set-Cookie') as $header) {
            $name = strtolower(strtok($header, '=') ?: '');
            if ($name !== strtolower($this->sessionCookies->sessionCookieName)
                && $name !== strtolower($this->sessionCookies->csrfCookieName)) {
                $kept[] = $header;
            }
        }

        $response = $response->withoutHeader('Set-Cookie');
        foreach ($kept as $header) {
            $response = $response->withAddedHeader('Set-Cookie', $header);
        }
        foreach ($this->sessionCookies->clearCookieHeaders() as $header) {
            $response = $response->withAddedHeader('Set-Cookie', $header);
        }

        return $response;
    }

    private function toResponse(ServerRequestInterface $request, Throwable $exception): ResponseInterface
    {
        $requestId = (string) $request->getAttribute(RequestIdMiddleware::ATTRIBUTE, '');
        [$status, $code, $message, $fields, $headers] = $this->mapException($exception);

        $context = [
            'request_id' => $requestId,
            'exception' => $exception::class,
            'status' => $status,
            'path' => $request->getUri()->getPath(),
            'environment' => $this->environment,
        ];

        if ($status >= 500) {
            $this->logger->error($exception->getMessage(), $context + ['trace' => $exception->getTraceAsString()]);
        } else {
            $this->logger->warning($exception->getMessage(), $context);
        }

        $wantsJson = $this->wantsJson($request);
        $isGet = strtoupper($request->getMethod()) === 'GET';
        $path = $request->getUri()->getPath();

        // Browser HTML navigations: send guests to a calm login screen, not JSON/tech errors.
        if (!$wantsJson && $isGet && $this->shouldSendBrowserToLogin($request, $exception)) {
            return new RedirectResponse($this->loginRedirectUrl($path), 303);
        }

        if ($wantsJson) {
            $payload = [
                'error' => [
                    'code' => $code,
                    'message' => $message,
                ],
                'request_id' => $requestId,
            ];
            if ($fields !== []) {
                $payload['error']['fields'] = $fields;
            }

            $response = new JsonResponse($payload, $status);
            foreach ($headers as $name => $value) {
                $response = $response->withHeader($name, $value);
            }

            return $response;
        }

        [$title, $friendlyMessage, $showLogin, $homeHref] = $this->browserErrorCopy($status, $message);

        $html = $this->renderer->render('pages/error', [
            'title' => $title,
            'message' => $friendlyMessage,
            'requestId' => $requestId,
            'status' => $status,
            'showLogin' => $showLogin,
            'homeHref' => $homeHref,
            'debugDetail' => $this->debug ? $exception->getMessage() : null,
        ]);

        $response = new HtmlResponse($html, $status);
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    /**
     * @return array{0: int, 1: string, 2: string, 3: array<string, list<string>>, 4: array<string, string>}
     */
    private function mapException(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof ValidationException => [422, 'VALIDATION_FAILED', $exception->getMessage(), $exception->fields(), []],
            $exception instanceof CsrfException => [403, 'CSRF_FAILED', $exception->getMessage(), [], []],
            $exception instanceof AuthenticationException => [401, 'UNAUTHENTICATED', $exception->getMessage(), [], []],
            $exception instanceof AuthorizationException => [403, 'FORBIDDEN', $exception->getMessage(), [], []],
            $exception instanceof NotFoundException => [404, 'NOT_FOUND', $exception->getMessage(), [], []],
            $exception instanceof ConflictException => [409, 'CONFLICT', $exception->getMessage(), [], []],
            $exception instanceof AuthVersionCeilingException => [409, 'CONFLICT', $exception->getMessage(), [], []],
            $exception instanceof RateLimitExceededException => [
                429,
                'RATE_LIMIT_EXCEEDED',
                $exception->getMessage(),
                [],
                ['Retry-After' => (string) $exception->retryAfterSeconds()],
            ],
            $exception instanceof ServiceUnavailableException => [503, 'SERVICE_UNAVAILABLE', $exception->getMessage(), [], []],
            $exception instanceof DomainRuleException => [422, 'DOMAIN_RULE_VIOLATION', $exception->getMessage(), [], []],
            $exception instanceof ExternalServiceException => [502, 'EXTERNAL_SERVICE_ERROR', 'An upstream service failed.', [], []],
            $exception instanceof \League\Route\Http\Exception\NotFoundException => [404, 'NOT_FOUND', 'We could not find that page.', [], []],
            $exception instanceof \League\Route\Http\Exception\MethodNotAllowedException => [405, 'METHOD_NOT_ALLOWED', 'That action is not available here.', [], []],
            default => [
                500,
                'INTERNAL_ERROR',
                'Something went wrong. Please try again in a moment.',
                [],
                [],
            ],
        };
    }

    private function wantsJson(ServerRequestInterface $request): bool
    {
        $accept = $request->getHeaderLine('Accept');
        $path = $request->getUri()->getPath();

        // Do not treat HTML Course Admin screens as JSON APIs. /admin/* pages are
        // browser UI; JSON is only for explicit Accept, /api/, or /health.
        return str_contains($accept, 'application/json')
            || str_starts_with($path, '/health')
            || str_starts_with($path, '/api/');
    }

    private function shouldSendBrowserToLogin(ServerRequestInterface $request, Throwable $exception): bool
    {
        if ($exception instanceof AuthenticationException) {
            return true;
        }

        // Unmatched protected URLs must not dump a technical 404 on guests.
        if (
            !($exception instanceof \League\Route\Http\Exception\NotFoundException)
            || !$this->isProtectedBrowserPath($request->getUri()->getPath())
        ) {
            return false;
        }

        $auth = $request->getAttribute(AuthenticationMiddleware::ATTR_AUTH);

        return !$auth instanceof AuthContext || !$auth->authenticated;
    }

    private function isProtectedBrowserPath(string $path): bool
    {
        foreach (['/admin/', '/faculty', '/reviewer/', '/finance/', '/dashboard', '/profile', '/learning/'] as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function loginRedirectUrl(string $path): string
    {
        $query = ['notice' => 'signin_required'];
        $returnTo = $this->browserReturnTo($path);
        if ($returnTo !== null) {
            $query['return_to'] = $returnTo;
        }

        return '/login?' . http_build_query($query);
    }

    /**
     * @return array{0: string, 1: string, 2: bool, 3: string|null}
     */
    private function browserErrorCopy(int $status, string $fallbackMessage): array
    {
        return match ($status) {
            401 => [
                'Sign in required',
                'Please sign in to view that page.',
                true,
                null,
            ],
            403 => [
                'Access unavailable',
                'You do not have access to that page with this account.',
                false,
                '/',
            ],
            404 => [
                'Page not found',
                'We could not find that page. It may have moved, or the link may be out of date.',
                false,
                '/',
            ],
            405 => [
                'Action not available',
                'That action is not available here.',
                false,
                '/',
            ],
            429 => [
                'Please wait',
                'Too many attempts. Please wait a moment and try again.',
                false,
                null,
            ],
            503 => [
                'Temporarily unavailable',
                'The service is temporarily unavailable. Please try again shortly.',
                false,
                null,
            ],
            default => [
                $status >= 500 ? 'Something went wrong' : 'Unable to continue',
                $fallbackMessage !== '' ? $fallbackMessage : 'Something went wrong. Please try again.',
                false,
                '/',
            ],
        };
    }

    /**
     * Map deep paths onto the post-login return_to allow-list (exact paths only).
     */
    private function browserReturnTo(string $path): ?string
    {
        if ($path === '/admin/courses' || str_starts_with($path, '/admin/courses/')) {
            return '/admin/courses';
        }
        if ($path === '/admin/notifications' || str_starts_with($path, '/admin/notifications/')) {
            return '/admin/notifications';
        }
        if ($path === '/admin/messages' || str_starts_with($path, '/admin/messages/')) {
            return '/admin/messages';
        }
        if ($path === '/faculty' || str_starts_with($path, '/faculty/')) {
            return '/faculty';
        }
        if ($path === '/reviewer/applications' || str_starts_with($path, '/reviewer/')) {
            return '/reviewer/applications';
        }
        if ($path === '/finance/reconciliation' || str_starts_with($path, '/finance/reconciliation')) {
            return '/finance/reconciliation';
        }
        if ($path === '/finance/payments' || str_starts_with($path, '/finance/payments')) {
            return '/finance/payments';
        }
        if ($path === '/dashboard' || str_starts_with($path, '/dashboard/')) {
            return '/dashboard';
        }
        if ($path === '/profile' || str_starts_with($path, '/profile/')) {
            return '/profile';
        }

        return null;
    }
}
