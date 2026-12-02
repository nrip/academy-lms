<?php

declare(strict_types=1);

namespace Academy\Tests\Support;

use Academy\Http\Kernel;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ApplicationFactory
{
    private const DEV_ONLY_ENV = [
        'NOTIFICATION_EMAIL_ADAPTER',
        'NOTIFICATION_SMS_ADAPTER',
        'NOTIFICATION_WHATSAPP_ADAPTER',
        'MAIL_DRIVER',
        'PAYMENTS_FAKE_GATEWAY',
        'DOCUMENTS_FAKE_SCANNER',
        'DOCUMENTS_STORAGE_DRIVER',
        'FORCE_HTTPS',
        'SESSION_COOKIE_SECURE',
    ];

    /** @var array<string, string|null> */
    private static array $scrubbed = [];

    public static function container(?string $env = null): ContainerInterface
    {
        if ($env !== null) {
            self::setEnv('APP_ENV', $env);
        }

        /** @var ContainerInterface $container */
        $container = require dirname(__DIR__, 2) . '/config/bootstrap.php';

        return $container;
    }

    public static function handle(ServerRequestInterface $request, ?string $env = null): ResponseInterface
    {
        $container = self::container($env);

        return $container->get(Kernel::class)->handle($request);
    }

    /**
     * @return array{
     *   session: array{
     *     cookies: array{session_name: string, csrf_name: string}
     *   }
     * }
     */
    public static function securityConfig(?string $env = null): array
    {
        if ($env !== null) {
            self::setEnv('APP_ENV', $env);
        }

        /** @var array{security: array{session: array{cookies: array{session_name: string, csrf_name: string}}}} $config */
        $config = require dirname(__DIR__, 2) . '/config/app.php';

        return $config['security'];
    }

    /**
     * Restore variables removed by {@see self::scrubDevOnlyEnv()} so later tests see the original process env.
     */
    public static function restoreEnv(): void
    {
        foreach (self::$scrubbed as $key => $value) {
            if ($value === null) {
                continue;
            }
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
        self::$scrubbed = [];
        self::setEnv('APP_ENV', 'testing');
    }

    private static function setEnv(string $key, string $value): void
    {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;

        if ($key === 'APP_ENV' && in_array($value, ['production', 'staging'], true)) {
            self::scrubDevOnlyEnv();
        }
    }

    /**
     * A developer .env (loaded by an earlier local/testing boot in the same process) must not leak fake
     * adapters or insecure cookie flags into production-like boots; those boots never read .env in reality.
     */
    private static function scrubDevOnlyEnv(): void
    {
        foreach (self::DEV_ONLY_ENV as $key) {
            if (!array_key_exists($key, self::$scrubbed)) {
                $current = getenv($key);
                self::$scrubbed[$key] = $current === false ? null : $current;
            }
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }
    }
}
