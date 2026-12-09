<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Testing;

use Illuminate\Support\Env;
use PHPUnit\Framework\Assert;

/**
 * Checks a package's config file shapes its shared sections the way every
 * package of the suite does, so the same keys mean the same thing everywhere:
 *
 *     routes{enabled,prefix,middleware}
 *     mcp{web{enabled,route,middleware},local{enabled,handle}}
 *     authorization{enabled}
 *     abilities   (only when the package names abilities in config)
 *     policies
 *     audit{enabled}               (when the package has one)
 *     cortex{enabled,server,tools} (when the package has one)
 *
 * The sections present appear in that order. By default routes, web MCP,
 * authorization, audit and Cortex are on, local MCP is on only while
 * `APP_ENV` is `local`, web MCP is served at `mcp/{key}` and locally as
 * `{key}`, and both routes and web MCP run behind `auth:api`.
 *
 * Pass the config file's path to check the local MCP default under both a
 * local and a non-local `APP_ENV`; pass an array to check it against the
 * current one. Either way, run it with none of the package's own env
 * variables set, so the file's defaults are what is checked.
 *
 *     ConfigShape::assertFollowsSuitePattern('showroom', __DIR__.'/../config/showroom.php');
 */
final class ConfigShape
{
    /**
     * The shared sections, in the order a config file lists them.
     *
     * @var list<string>
     */
    public const array SECTIONS = ['routes', 'mcp', 'authorization', 'abilities', 'policies', 'audit', 'cortex'];

    /**
     * The shared sections every package has.
     *
     * @var list<string>
     */
    public const array REQUIRED = ['routes', 'mcp', 'authorization', 'policies'];

    /**
     * Fail the test, naming every departure, unless the config follows the
     * suite's pattern.
     *
     * @param  array<array-key, mixed>|string  $config  the config, or the path to the config file
     */
    public static function assertFollowsSuitePattern(string $configKey, array|string $config): void
    {
        $violations = self::violations($configKey, $config);

        Assert::assertSame(
            [],
            $violations,
            sprintf("The [%s] config does not follow the suite pattern:\n- %s", $configKey, implode("\n- ", $violations)),
        );
    }

    /**
     * Every way the config departs from the suite's pattern, or none.
     *
     * @param  array<array-key, mixed>|string  $config  the config, or the path to the config file
     * @return list<string>
     */
    public static function violations(string $configKey, array|string $config): array
    {
        if (is_string($config)) {
            $local = self::load($config, 'local');
            $other = self::load($config, 'production');

            return array_values(array_unique([
                ...self::check($configKey, $local, true),
                ...self::check($configKey, $other, false),
            ]));
        }

        return self::check($configKey, $config, Env::get('APP_ENV') === 'local');
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<string>
     */
    private static function check(string $key, array $config, bool $local): array
    {
        $violations = [];

        foreach (self::REQUIRED as $section) {
            if (! array_key_exists($section, $config)) {
                $violations[] = "[{$key}.{$section}] is missing.";
            }
        }

        $present = array_values(array_intersect(array_map(strval(...), array_keys($config)), self::SECTIONS));
        $expected = array_values(array_intersect(self::SECTIONS, $present));

        if ($present !== $expected) {
            $violations[] = sprintf('The shared sections are listed as [%s]; list them as [%s].', implode(', ', $present), implode(', ', $expected));
        }

        $routes = self::section($config, 'routes', $key, $violations);

        if ($routes !== null) {
            self::expectSwitch($routes, 'enabled', true, "{$key}.routes.enabled", $violations);
            self::expectString($routes, 'prefix', null, "{$key}.routes.prefix", $violations);
            self::expectAuthenticated($routes, "{$key}.routes.middleware", $violations);
        }

        $mcp = self::section($config, 'mcp', $key, $violations);

        if ($mcp !== null) {
            $web = self::section($mcp, 'web', "{$key}.mcp", $violations);

            if ($web !== null) {
                self::expectSwitch($web, 'enabled', true, "{$key}.mcp.web.enabled", $violations);
                self::expectString($web, 'route', 'mcp/'.$key, "{$key}.mcp.web.route", $violations);
                self::expectAuthenticated($web, "{$key}.mcp.web.middleware", $violations);
            }

            $localMcp = self::section($mcp, 'local', "{$key}.mcp", $violations);

            if ($localMcp !== null) {
                self::expectSwitch($localMcp, 'enabled', $local, "{$key}.mcp.local.enabled", $violations, $local ? 'while APP_ENV is local' : 'while APP_ENV is not local');
                self::expectString($localMcp, 'handle', $key, "{$key}.mcp.local.handle", $violations);
            }
        }

        $authorization = self::section($config, 'authorization', $key, $violations);

        if ($authorization !== null) {
            self::expectSwitch($authorization, 'enabled', true, "{$key}.authorization.enabled", $violations);
        }

        if (array_key_exists('policies', $config) && ! is_array($config['policies'])) {
            $violations[] = "[{$key}.policies] must be an array of model => policy classes.";
        }

        foreach (['audit', 'cortex'] as $optional) {
            if (! array_key_exists($optional, $config)) {
                continue;
            }

            $section = self::section($config, $optional, $key, $violations);

            if ($section !== null) {
                self::expectSwitch($section, 'enabled', true, "{$key}.{$optional}.enabled", $violations);
            }
        }

        return $violations;
    }

    /**
     * @param  array<array-key, mixed>  $parent
     * @param  list<string>  $violations
     * @return array<array-key, mixed>|null
     */
    private static function section(array $parent, string $name, string $path, array &$violations): ?array
    {
        if (! array_key_exists($name, $parent)) {
            if ($name === 'web' || $name === 'local') {
                $violations[] = "[{$path}.{$name}] is missing.";
            }

            return null;
        }

        if (! is_array($parent[$name])) {
            $violations[] = "[{$path}.{$name}] must be an array, not ".get_debug_type($parent[$name]).'.';

            return null;
        }

        return $parent[$name];
    }

    /**
     * @param  array<array-key, mixed>  $section
     * @param  list<string>  $violations
     */
    private static function expectSwitch(array $section, string $name, bool $expected, string $path, array &$violations, string $when = 'by default'): void
    {
        $value = $section[$name] ?? null;

        if ($value !== $expected) {
            $violations[] = sprintf('[%s] must be %s %s, a boolean; it is %s.', $path, $expected ? 'true' : 'false', $when, self::describe($value));
        }
    }

    private static function describe(mixed $value): string
    {
        return is_scalar($value) || $value === null ? (string) json_encode($value) : get_debug_type($value);
    }

    /**
     * @param  array<array-key, mixed>  $section
     * @param  list<string>  $violations
     */
    private static function expectString(array $section, string $name, ?string $expected, string $path, array &$violations): void
    {
        $value = $section[$name] ?? null;

        if (! is_string($value) || $value === '') {
            $violations[] = "[{$path}] must be a non-empty string.";
        } elseif ($expected !== null && $value !== $expected) {
            $violations[] = "[{$path}] must be '{$expected}'; it is '{$value}'.";
        }
    }

    /**
     * @param  array<array-key, mixed>  $section
     * @param  list<string>  $violations
     */
    private static function expectAuthenticated(array $section, string $path, array &$violations): void
    {
        $middleware = $section['middleware'] ?? null;

        if (! is_array($middleware) || ! in_array('auth:api', $middleware, true)) {
            $violations[] = "[{$path}] must include 'auth:api'.";
        }
    }

    /**
     * Evaluate the config file as it reads under the given `APP_ENV`.
     *
     * @return array<array-key, mixed>
     */
    private static function load(string $path, string $environment): array
    {
        Assert::assertFileExists($path);

        $server = $_SERVER['APP_ENV'] ?? null;
        $env = $_ENV['APP_ENV'] ?? null;
        $putenv = getenv('APP_ENV');

        $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $environment;
        putenv('APP_ENV='.$environment);

        try {
            $config = require $path;
        } finally {
            self::restore($server, $env, $putenv);
        }

        Assert::assertIsArray($config, "[{$path}] must return an array.");

        return $config;
    }

    private static function restore(mixed $server, mixed $env, string|false $putenv): void
    {
        if ($server === null) {
            unset($_SERVER['APP_ENV']);
        } else {
            $_SERVER['APP_ENV'] = $server;
        }

        if ($env === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $env;
        }

        putenv($putenv === false ? 'APP_ENV' : 'APP_ENV='.$putenv);
    }
}
