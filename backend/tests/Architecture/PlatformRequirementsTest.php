<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A PHP extension the application calls, and the manifest that never said so.
 *
 * `composer.json` is the only place a host learns which extensions it needs, and an extension that
 * nothing declares is an extension `composer install` will happily leave out. The application then
 * boots, the whole suite can be made to pass on a build that happens to have it, and the first
 * owner on a build that does not sees a fatal inside the one surface that calls it.
 *
 * That is exactly what happened: `app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php`
 * calls `bccomp`, `bcmul` and `bcdiv` at five lines, `composer.json` named no `ext-` requirement at
 * all, and `.github/workflows/ci.yml` carried a comment asserting the application did not need the
 * extension. `infrastructure/Dockerfile` installs it, so no release was at risk — a developer
 * machine and any host built another way were.
 *
 * So this reads the source rather than the environment. Asserting `function_exists('bccomp')` would
 * only say something about the machine the suite happens to run on, which is the thing that misled
 * everyone; asserting the manifest declares what the source calls says something about every
 * machine.
 */
final class PlatformRequirementsTest extends TestCase
{
    /** The trees that are shipped to a host and therefore constrain it. */
    private const TREES = ['app', 'routes', 'config', 'database'];

    /**
     * Function prefix → the `ext-` requirement that provides it.
     *
     * Deliberately short. It covers the extensions whose functions are callable with no object and
     * no `use`, which are the ones a static read can find and the ones a missing declaration hides
     * most quietly. An extension reached through a class (`Redis`, `ZipArchive`) fails at a
     * resolvable name and is a different kind of mistake.
     *
     * @var array<string, string>
     */
    private const PREFIXES = [
        'bc' => 'ext-bcmath',
        'gmp_' => 'ext-gmp',
        'mb_' => 'ext-mbstring',
        'intl_' => 'ext-intl',
        'iconv' => 'ext-iconv',
        'curl_' => 'ext-curl',
        'openssl_' => 'ext-openssl',
        'sodium_' => 'ext-sodium',
    ];

    /**
     * Functions matching a prefix that are core PHP rather than the extension.
     *
     * `bcompiler_*` does not exist any more, but `mb_` and `intl_` have no core homonyms and the
     * list is here so a future prefix can carry its exceptions rather than being dropped.
     *
     * @var list<string>
     */
    private const NOT_THE_EXTENSION = [
        'bcrypt',       // Laravel's helper, not bcmath
        'bcdiv_safe',   // reserved: a wrapper, should one ever be written
    ];

    #[Test]
    public function every_extension_function_the_application_calls_is_required_by_composer(): void
    {
        $required = $this->enforcedExtensions();
        $unmet = [];

        foreach ($this->sourceFiles() as $file) {
            $source = (string) file_get_contents($file);

            // Function calls only: `bccomp(` and `\bccomp(`, not `$this->bcdiv(` and not a word
            // ending in one of these, which is why the boundary is asserted on the left too.
            preg_match_all('/(?<![\w$>:\\\\])([a-z_][a-z0-9_]*)\s*\(/i', $source, $matches);

            foreach ($matches[1] as $name) {
                $name = strtolower($name);

                if (in_array($name, self::NOT_THE_EXTENSION, true)) {
                    continue;
                }

                foreach (self::PREFIXES as $prefix => $extension) {
                    if (! str_starts_with($name, $prefix) || ! function_exists($name)) {
                        continue;
                    }

                    $reflection = new \ReflectionFunction($name);

                    if ($reflection->getExtensionName() === null) {
                        continue; // A userland function that happens to share the prefix.
                    }

                    if (in_array($extension, $required, true)) {
                        continue;
                    }

                    $unmet[$extension][] = $this->relative($file).' calls '.$name.'()';
                }
            }
        }

        $this->assertSame(
            [],
            $unmet,
            "An extension the application calls directly is required by nothing, so `composer install`\n"
            ."will not refuse a host that lacks it and the call fatals at runtime instead.\n"
            .'Add the `ext-` requirement to composer.json, or stop calling the function: '
            .json_encode($unmet, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * The declaration and the lock file's platform block must agree.
     *
     * `composer install` reads the lock, not the manifest, so a requirement added to `composer.json`
     * without re-locking is a requirement no host is actually held to.
     */
    #[Test]
    public function the_lock_files_platform_block_carries_every_declared_extension(): void
    {
        $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);

        $this->assertIsArray($lock);

        $platform = array_keys($lock['platform'] ?? []);

        foreach ($this->declaredExtensions() as $extension) {
            $this->assertContains(
                $extension,
                $platform,
                $extension.' is required in composer.json but absent from composer.lock\'s platform '
                .'block — run `composer update --lock`, or `composer install` will not enforce it.',
            );
        }
    }

    /**
     * The image that ships this application has to build, and declaring a requirement can stop it.
     *
     * `infrastructure/Dockerfile` has two PHP stages with different jobs and different images. The
     * **vendor** stage runs `composer install` on the `composer:2` image to download and unpack
     * archives; it runs none of the application, so it names each extension it lacks in
     * `--ignore-platform-req`. The **runtime** stage installs the extensions for real and runs
     * `composer dump-autoload`, which re-checks the platform — that step is the enforcement, and an
     * image whose PHP lacked a declared extension fails there rather than shipping.
     *
     * So a requirement added to `composer.json` is a change to this file as well, and the change is
     * in two places: install it in the runtime stage, and tell the vendor stage to ignore it. Miss
     * the second and the image stops building; miss the first and it builds and fatals in
     * production. Neither failure can be seen from the suite, which runs on a machine that has the
     * extension.
     *
     * It happened twice. `ext-bcmath` was declared and the deployment job caught the vendor stage on
     * the first run; `ext-intl` was declared with M1b's versioned legal sources and the job went red
     * and **stayed** red, because the branch it was on was not the default branch the job reports
     * against. This test is the version of that job that runs in a second, on a laptop, before a
     * push.
     *
     * The Dockerfile is read as text rather than built, because this suite cannot build an image.
     * That makes it a check on the instructions and not on the result — the deployment job is still
     * the proof — but the instructions are where both mistakes were.
     */
    #[Test]
    public function the_production_image_installs_and_unpacks_every_declared_extension(): void
    {
        $path = base_path('../infrastructure/Dockerfile');

        $this->assertFileExists($path, 'the production image\'s own definition');

        $dockerfile = (string) file_get_contents($path);
        [$vendorStage, $runtimeStage] = $this->phpStages($dockerfile);

        foreach ($this->declaredExtensions() as $extension) {
            $name = substr($extension, strlen('ext-'));

            $this->assertMatchesRegularExpression(
                '/docker-php-ext-install[^\n]*\b'.preg_quote($name, '/').'\b/',
                $runtimeStage,
                $extension.' is required by composer.json and the runtime stage does not install it. '
                .'The image would build and then fatal in production the first time the extension is '
                .'called.',
            );

            $this->assertStringContainsString(
                '--ignore-platform-req=ext-'.$name,
                $vendorStage,
                $extension.' is required by composer.json and the vendor stage does not ignore it. '
                .'That stage runs `composer install` on the composer:2 image, which does not carry '
                .'it, so the image stops building — `composer install` refuses before it unpacks '
                .'anything.',
            );
        }
    }

    /**
     * The Dockerfile's vendor stage and its runtime stage, as text.
     *
     * Split on the stage headers rather than parsed: the two things being looked for are a
     * `--ignore-platform-req` in one and a `docker-php-ext-install` in the other, and finding
     * either in the wrong stage is exactly the mistake. A file whose stages cannot be found fails
     * here rather than passing vacuously.
     *
     * @return array{0: string, 1: string}
     */
    private function phpStages(string $dockerfile): array
    {
        $vendor = strpos($dockerfile, 'AS vendor');
        $runtime = strpos($dockerfile, 'AS runtime');

        $this->assertIsInt($vendor, 'the Dockerfile has no `AS vendor` stage; this test reads it by name');
        $this->assertIsInt($runtime, 'the Dockerfile has no `AS runtime` stage; this test reads it by name');
        $this->assertGreaterThan($vendor, $runtime, 'the vendor stage should come before the runtime stage');

        // The runtime stage runs to the end of the file: the stages after it build on it and
        // inherit its extensions, so an extension installed anywhere from there on is installed.
        return [
            substr($dockerfile, $vendor, $runtime - $vendor),
            substr($dockerfile, $runtime),
        ];
    }

    /**
     * Every `ext-` this project declares at the root of `composer.json`.
     *
     * @return list<string>
     */
    private function declaredExtensions(): array
    {
        $manifest = json_decode((string) file_get_contents(base_path('composer.json')), true);

        $this->assertIsArray($manifest);

        return $this->extensionsIn($manifest['require'] ?? []);
    }

    /**
     * Every `ext-` that `composer install` will actually hold a host to: this project's own
     * requirements plus those of every locked dependency.
     *
     * The transitive half matters and is not a loophole. `ext-mbstring`, `ext-iconv`,
     * `ext-openssl` and `ext-zip` are each required by a package in the lock, so a host without
     * one of them fails at install time exactly as if this project had named it — which is the
     * property being asserted. `ext-bcmath` was required by nothing, because `brick/math` uses the
     * extension when present and falls back to pure PHP when it is absent, which is why it was the
     * one that got through.
     *
     * @return list<string>
     */
    private function enforcedExtensions(): array
    {
        $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);

        $this->assertIsArray($lock);

        $extensions = $this->declaredExtensions();

        foreach ([...($lock['packages'] ?? []), ...($lock['packages-dev'] ?? [])] as $package) {
            $extensions = [...$extensions, ...$this->extensionsIn($package['require'] ?? [])];
        }

        return array_values(array_unique($extensions));
    }

    /**
     * @param  array<string, mixed>  $require
     * @return list<string>
     */
    private function extensionsIn(array $require): array
    {
        return array_values(array_filter(
            array_keys($require),
            static fn (string $name): bool => str_starts_with($name, 'ext-'),
        ));
    }

    /** @return list<string> */
    private function sourceFiles(): array
    {
        $files = [];

        foreach (self::TREES as $tree) {
            $directory = base_path($tree);

            if (! is_dir($directory)) {
                continue;
            }

            /** @var iterable<\SplFileInfo> $iterator */
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        return str_replace(base_path().'/', '', $path);
    }
}
