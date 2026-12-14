<?php

declare(strict_types=1);

namespace Academy\Tests\Http;

use Academy\Tests\Support\ApplicationFactory;
use Academy\Tests\Support\DatabaseTestCase;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;

final class UnauthenticatedAdminNavigationHttpTest extends TestCase
{
    protected function setUp(): void
    {
        if (!DatabaseTestCase::available()) {
            self::markTestSkipped('MySQL is not available.');
        }
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';
        DatabaseTestCase::migrate();
    }

    public function testBrowserGetToAdminCoursesRedirectsToLoginInsteadOfJson(): void
    {
        $response = ApplicationFactory::handle(
            (new ServerRequest([], [], 'http://localhost/admin/courses', 'GET'))
                ->withHeader('Accept', 'text/html,application/xhtml+xml'),
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login?return_to=%2Fadmin%2Fcourses', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('UNAUTHENTICATED', (string) $response->getBody());
    }

    public function testJsonClientsStillReceiveUnauthenticatedPayload(): void
    {
        $response = ApplicationFactory::handle(
            (new ServerRequest([], [], 'http://localhost/admin/courses', 'GET'))
                ->withHeader('Accept', 'application/json'),
        );

        self::assertSame(401, $response->getStatusCode());
        $payload = json_decode((string) $response->getBody(), true);
        self::assertIsArray($payload);
        self::assertSame('UNAUTHENTICATED', $payload['error']['code'] ?? null);
    }

    public function testDeepCataloguePathMapsReturnToCourseAdminHome(): void
    {
        $response = ApplicationFactory::handle(
            (new ServerRequest([], [], 'http://localhost/admin/courses/12/versions/34/catalogue', 'GET'))
                ->withHeader('Accept', 'text/html'),
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login?return_to=%2Fadmin%2Fcourses', $response->getHeaderLine('Location'));
    }
}
