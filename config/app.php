<?php

declare(strict_types=1);

use Academy\Application\Ops\EnvironmentCapability;
use Dotenv\Dotenv;

/**
 * Composition-root bootstrap. Loads dotenv for local/testing/ci/uat only.
 *
 * @return array{
 *   app: array{name: string, env: string, debug: bool, url: string},
 *   branding: array{
 *     name: string,
 *     logo_url: string,
 *     primary_color: string,
 *     support_email: string,
 *     certificate_issuer_name: string
 *   },
 *   database: array{
 *     host: string,
 *     port: int,
 *     name: string,
 *     user: string,
 *     password: string,
 *     charset: string,
 *     options: array<int, mixed>
 *   },
 *   logging: array{name: string, level: string, path: string, json: bool},
 *   security: array{
 *     trusted_proxies: list<string>,
 *     force_https: bool,
 *     rate_limit_pepper: string,
 *     session: array{
 *       cookie_secure: bool,
 *       cookies: array{session_name: string, csrf_name: string},
 *       activity_write_throttle_seconds: int,
 *       required_path_prefixes: list<string>,
 *       timeouts: array{
 *         default: array{idle_seconds: int, absolute_seconds: int},
 *         privileged: array{idle_seconds: int, absolute_seconds: int}
 *       }
 *     },
 *     rate_limit: array{
 *       policies: array<string, array{limit: int, window_seconds: int, failure: string}>,
 *       path_policies: array<string, string>
 *     },
 *     outbox: array{
 *       lease_seconds: int,
 *       max_attempts: int,
 *       backoff_base_seconds: int,
 *       backoff_cap_seconds: int,
 *       transport: string
 *     }
 *   },
 *   paths: array{root: string, templates: string, storage: string, public: string}
 * }
 */
$root = dirname(__DIR__);

$envName = $_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? getenv('APP_ENV') ?: 'local';
$envName = is_string($envName) ? strtolower($envName) : 'local';
$capabilityEarly = EnvironmentCapability::fromEnvName($envName);

if ($capabilityEarly->allowsDotenvFile() && is_readable($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$bool = static function (string $key, bool $default): bool {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? false;
    if ($value === false) {
        $value = getenv($key);
    }
    if ($value === false || $value === '') {
        return $default;
    }

    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
};

$string = static function (string $key, string $default = ''): string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? false;
    if ($value === false) {
        $value = getenv($key);
    }
    if ($value === false || $value === '') {
        return $default;
    }

    return (string) $value;
};

$int = static function (string $key, int $default): int {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? false;
    if ($value === false) {
        $value = getenv($key);
    }
    if ($value === false || $value === '') {
        return $default;
    }

    return (int) $value;
};

$env = strtolower($string('APP_ENV', 'local'));
$capability = EnvironmentCapability::fromEnvName($env);
$debug = $bool('APP_DEBUG', $capability->allowsDebugDetails());
$timezone = $string('APP_TIMEZONE', 'UTC');
if (function_exists('date_default_timezone_set')) {
    date_default_timezone_set($timezone !== '' ? $timezone : 'UTC');
}

$trustedProxiesRaw = $string('TRUSTED_PROXIES', '');
$trustedProxies = $trustedProxiesRaw === ''
    ? []
    : array_values(array_filter(array_map('trim', explode(',', $trustedProxiesRaw)), static fn (string $ip): bool => $ip !== ''));

$logPath = $string('LOG_PATH', 'storage/logs/app.log');
if (!str_starts_with($logPath, '/')) {
    $logPath = $root . '/' . $logPath;
}

$securityBuilder = require __DIR__ . '/security.php';
$security = $securityBuilder($env, $bool, $string, $int, $capability);
$security['trusted_proxies'] = $trustedProxies;

$appName = $string('APP_NAME', 'Academy LMS');
$academyName = $string('ACADEMY_NAME', $appName);
$certificateIssuer = $string('ACADEMY_CERTIFICATE_ISSUER_NAME', $academyName);

return [
    'app' => [
        'name' => $appName,
        'env' => $env,
        'debug' => $debug,
        'url' => $string('APP_URL', 'http://localhost:8080'),
        'timezone' => $timezone !== '' ? $timezone : 'UTC',
        // Calendar used to count "course day N" for time-released chapters (day 1 starts at local midnight).
        'course_day_timezone' => $string('COURSE_DAY_TIMEZONE', 'Asia/Kolkata'),
    ],
    // Single-deployment branding (env-only; PX-BRAND-1). Not multi-tenant.
    // Operators set ACADEMY_* on deploy. MAIL_FROM_NAME should usually match ACADEMY_NAME.
    'branding' => [
        'name' => $academyName,
        'logo_url' => $string('ACADEMY_LOGO_URL', '/assets/brand/logo.svg'),
        'primary_color' => $string('ACADEMY_PRIMARY_COLOR', '#0F6E62'),
        'support_email' => $string('ACADEMY_SUPPORT_EMAIL', ''),
        'certificate_issuer_name' => $certificateIssuer !== '' ? $certificateIssuer : $academyName,
    ],
    'database' => [
        'host' => $string('DB_HOST', '127.0.0.1'),
        'port' => (int) $string('DB_PORT', '3306'),
        'name' => $string('DB_NAME', 'academy_lms'),
        'user' => $string('DB_USER', 'academy'),
        'password' => $string('DB_PASSWORD', ''),
        'charset' => $string('DB_CHARSET', 'utf8mb4'),
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_TIMEOUT => 5,
        ],
    ],
    'logging' => [
        'name' => 'academy',
        'level' => $string('LOG_LEVEL', $debug ? 'debug' : 'info'),
        'path' => $logPath,
        'json' => !in_array($env, ['local', 'testing'], true),
    ],
    'security' => $security,
    'paths' => [
        'root' => $root,
        'templates' => $root . '/templates',
        'storage' => $root . '/storage',
        'public' => $root . '/public',
    ],
];
