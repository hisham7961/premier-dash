<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The rules ARCHITECTURE.md states, enforced rather than described.
 *
 * A layering rule that lives only in a document is a rule until the first hurry. These three
 * are the ones that keep the parts of this application from growing into each other: the
 * business layer must not know Odoo exists, the HTTP layer must never call Odoo itself, and
 * only the Odoo layer speaks to the Odoo host.
 *
 * A fourth rule lived here — money must never pass through a float — and has moved to
 * `FinancialEngineTest`, which enforces it over all five layers that compute money rather
 * than the two this file happened to name. One rule, one place.
 *
 * Deliberately a plain static scan over the source, with no architecture-testing package:
 * one more dependency to keep a three-rule check honest is not a trade worth making.
 */
final class LayeringTest extends TestCase
{
    private const ROOT = __DIR__.'/../../app';

    /**
     * Rule 1: the business, access and settings layers must not reference Odoo or Sync.
     *
     * They describe what the company is, not where the figures came from. A model that
     * imports the sync engine makes the mirror impossible to replace and the tests
     * impossible to write without one.
     */
    #[Test]
    #[DataProvider('innerLayers')]
    public function an_inner_layer_does_not_reach_outward(string $directory): void
    {
        $offenders = [];

        foreach (self::sourcesIn($directory) as $path => $source) {
            foreach (self::importsOf($source) as $import) {
                if (str_starts_with($import, 'App\\Domain\\Odoo\\') || str_starts_with($import, 'App\\Domain\\Sync\\')) {
                    $offenders[] = self::relative($path).' imports '.$import;
                }
            }
        }

        self::assertSame([], $offenders, 'the business layer must not know how the mirror is filled');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function innerLayers(): array
    {
        return [
            'Business' => ['Domain/Business'],
            'Access' => ['Domain/Access'],
            // `Settings` was here and is not a directory. `sourcesIn()` returns early for a path
            // that is not a directory, so the case ran as `assertSame([], [])` and reported a
            // pass over a layer that does not exist — a green data set asserting nothing, next to
            // three that assert something. `ModuleBoundaryTest` now checks that every module a
            // boundary map names is on disk, which is the general form of what went wrong here.
            'Models' => ['Models'],
        ];
    }

    /**
     * Rule 2: only the Odoo layer opens a connection to the Odoo host.
     *
     * Every call to Odoo goes through the client that holds the method allowlist, the
     * circuit breaker, the host guard and the credential. A request made anywhere else has
     * none of them. The push transports also reach the network — to Google and Apple, with
     * their own credentials — so the rule is about the destination, not about HTTP.
     *
     * Two idioms open a request and the detector has to know both. `Http::post(...)` is the
     * facade, and an injected `Illuminate\Http\Client\Factory` is the other — which is the one
     * `OdooClient` itself uses, so a rule that knew only the facade would have skipped the very
     * class it is written about, had the `Domain/Odoo/` exemption not got there first. A new
     * client built anywhere else with the injected factory would have been invisible to this
     * test while its docblock claimed otherwise, which is the gap this closes.
     */
    #[Test]
    public function only_the_odoo_layer_makes_an_outbound_odoo_request(): void
    {
        $offenders = [];

        foreach (self::sourcesIn('') as $path => $source) {
            $relative = self::relative($path);

            if (str_starts_with($relative, 'Domain/Odoo/')) {
                continue;
            }

            // Naming the factory is not using it: the service provider resolves one to hand to
            // `ProviderFactory` and sends nothing itself, which is what a composition root is for.
            // So the second idiom needs both halves — the type in the file and a send verb called
            // on something in it.
            $code = self::withoutComments($source);

            $injectedFactory = preg_match('/Http\\\\Client\\\\(Factory|PendingRequest)\b/', $code) === 1
                && preg_match('/->(post|get|patch|put|delete|send)\(/', $code) === 1;

            $makesRequest = preg_match('/Http::(withHeaders|withToken|withOptions|post|get|send|acceptJson|baseUrl|timeout)\b/', $code) === 1
                || $injectedFactory;

            if (! $makesRequest) {
                continue;
            }

            // A request is only this rule's business if it could be going to Odoo: the base
            // URL, the connection record or the JSON-2 path.
            $looksLikeOdoo = preg_match('/base_url|json\/2\/|OdooConnection|X-Odoo-Database/i', $source) === 1;

            if ($looksLikeOdoo) {
                $offenders[] = $relative;
            }
        }

        self::assertSame([], $offenders, 'a request to Odoo belongs to the Odoo client, which is the only place the credential is');
    }

    /**
     * Rule 3: controllers read the mirror, never Odoo.
     *
     * A screen that calls Odoo while somebody is waiting for it inherits Odoo's latency and
     * Odoo's outages, and sidesteps the company scope that the mirror's models carry.
     * Administration of the *connection itself* is the exception, and is named here.
     */
    #[Test]
    public function the_http_layer_does_not_call_odoo_directly(): void
    {
        $allowed = [
            'Http/Controllers/Api/V1/Admin/OdooConnectionController.php',
            'Http/Controllers/Api/V1/Admin/OdooPrivateDestinationController.php',
            'Http/Controllers/Api/V1/Admin/SyncController.php',
            'Http/Middleware/OdooRequestGuard.php',
        ];

        $offenders = [];

        foreach (self::sourcesIn('Http') as $path => $source) {
            $relative = self::relative($path);

            if (in_array($relative, $allowed, true)) {
                continue;
            }

            foreach (self::importsOf($source) as $import) {
                if (str_starts_with($import, 'App\\Domain\\Odoo\\')) {
                    $offenders[] = $relative.' imports '.$import;
                }
            }
        }

        self::assertSame([], $offenders, 'a screen reads the mirror; only the mirror reads Odoo');
    }

    /**
     * @return iterable<string, string>
     */
    private static function sourcesIn(string $directory): iterable
    {
        $base = rtrim(self::ROOT.'/'.$directory, '/');

        if (! is_dir($base)) {
            return;
        }

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file->getPathname() => (string) file_get_contents($file->getPathname());
            }
        }
    }

    /**
     * The file with its comments taken out.
     *
     * A rule that greps source greps the prose as well, and this project's prose is long and
     * quotes code constantly — `OdooServiceProvider`'s docblock explains why it does *not* call
     * `$connection->delete()`, which a naive search for a send verb reads as a call. Stripping
     * comments with the tokeniser rather than a regex is the only way to be exact about it, and
     * it costs one pass over a few hundred small files.
     */
    private static function withoutComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                $out .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1];

                continue;
            }

            $out .= $token;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private static function importsOf(string $source): array
    {
        preg_match_all('/^use\s+([^\s;(]+)/m', $source, $matches);

        return $matches[1];
    }

    private static function relative(string $path): string
    {
        return ltrim(str_replace(realpath(self::ROOT) ?: self::ROOT, '', realpath($path) ?: $path), '/');
    }
}
