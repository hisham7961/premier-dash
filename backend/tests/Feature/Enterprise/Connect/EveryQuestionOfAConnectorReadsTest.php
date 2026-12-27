<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\ShippedManifests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every connector of the platform, held to reading by its written words and by the judge of its questions. The words are
 * gone through here without `ManifestCheck`, so that a hole in that one does not hide itself.
 */
final class EveryQuestionOfAConnectorReadsTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function connectors(): array
    {
        $all = [];

        foreach (glob(dirname(__DIR__, 4).'/resources/connect/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            in_array($name, ShippedManifests::NO_CONNECTOR, true) || $all[$name] = [$file];
        }

        return $all;
    }

    #[Test]
    #[DataProvider('connectors')]
    public function what_it_says_is_a_get_or_a_post_whose_documentation_says_that_it_reads(string $file): void
    {
        $told = require $file;
        $questions = 0;
        $auth = $told['auth'] ?? [];
        unset($told['auth']);

        self::each($told, static function (array $one, string $at) use (&$questions): void {
            if (! isset($one['path']) || ! is_string($one['path']) || ! str_starts_with($one['path'], '/') && $one['path'] !== '*') {
                return;
            }

            $questions++;
            $method = $one['method'] ?? 'GET';
            self::assertContains($method, ['GET', 'POST'], $at);
            self::assertFalse(array_key_exists('_method', $one['query'] ?? []) || array_key_exists('X-HTTP-Method-Override', $one['headers'] ?? []), $at);

            if ($method === 'POST') {
                self::assertMatchesRegularExpression('~https://\S+~', (string) ($one['reading'] ?? ''), "{$at} is a post, and no page is named that says that it reads.");
                self::assertDoesNotMatchRegularExpression('/\bmutation\b/i', (string) json_encode($one['body'] ?? null), $at);
            }
        });

        self::assertGreaterThan(0, $questions);
        // Where rights are handed out nothing is asked but for a right.
        self::each($auth, static fn (array $one, string $at) => self::assertContains($one['method'] ?? 'POST', ['GET', 'POST'], 'auth '.$at));

        foreach ($told['hosts'] as $host) {
            self::assertDoesNotMatchRegularExpression('~^[\d.]+$|localhost|\.internal$|\.local$|[/@:]~', (string) preg_replace('/\{[a-z_:]+\}/', 'x', (string) $host));
        }
    }

    #[Test]
    #[DataProvider('connectors')]
    public function any_other_deed_at_the_same_address_is_none_of_its_questions(string $file): void
    {
        $manifest = Manifest::of(require $file);
        $settings = array_map(static fn (array $one): string => (string) ($one['example'] ?? $one['one_of'][0] ?? 'x'), $manifest->settings);
        self::assertSame([], ManifestCheck::problems(require $file));

        // The gate asks these hosts and no other: `TheOneWayOutTest`.
        $hosts = array_values($manifest->hostsFor($settings));
        self::assertNotSame([], $hosts);
        self::assertSame([], array_intersect($hosts, ['elsewhere.example', '169.254.169.254', 'localhost', '']));

        foreach ($manifest->asks as $of => $asked) {
            $host = $hosts[0];

            foreach ([
                ['PUT', $host, $asked->path], ['PATCH', $host, $asked->path], ['DELETE', $host, $asked->path], [$asked->method === 'GET' ? 'POST' : 'GET', $host, $asked->path],
                [$asked->method, $host, rtrim($asked->path, '/').'/../refunds'], [$asked->method, $host, $asked->path.'?_method=DELETE'],
            ] as [$method, $where, $path]) {
                self::assertNotNull($asked->whyNot(new Call($of, $method, $where, $path, $asked->query, $asked->body), $settings), "{$of}: {$method} {$where}{$path}");
            }
        }
    }

    /**
     * @param  array<mixed>  $told
     * @param  \Closure(array<mixed>, string): void  $look
     */
    private static function each(array $told, \Closure $look, string $at = ''): void
    {
        $look($told, $at);

        foreach ($told as $key => $one) {
            is_array($one) && self::each($one, $look, ltrim("{$at}.{$key}", '.'));
        }
    }
}
