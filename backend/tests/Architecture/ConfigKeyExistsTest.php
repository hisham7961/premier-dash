<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A setting the owner changes, and the code that never reads it.
 *
 * `config('premier.foo', 'KWD')` with no `premier.foo` defined does not fail. It returns `'KWD'`
 * forever, and if `'KWD'` is also what the real key resolves to today, nothing looks wrong: the
 * figures are right, the tests pass, the screen renders. The defect only appears the day the owner
 * sets the environment variable and watches three screens ignore it.
 *
 * Four references were in exactly that state when this test was written — `premier.base_currency`,
 * `premier.reporting_currency`, `premier.locales` and `premier.timezone`, none of which exist. The
 * real keys are `default_reporting_currency`, `supported_locales` and `business_timezone`, and all
 * four fallbacks happened to equal the configured defaults, which is why no test and no screen had
 * ever disagreed.
 *
 * So this reads the source rather than the behaviour. It collects every `config('premier.…')` the
 * application makes and asserts the key is defined, which is the one thing a fallback can hide.
 */
final class ConfigKeyExistsTest extends TestCase
{
    /**
     * The trees this guard reads.
     *
     * `app/` alone was not enough: twelve `config('premier.…')` calls live in `routes/` and
     * `resources/views/`, and an undefined key there fails exactly as silently — `config()`
     * answers null and the caller carries on with a default nobody chose. A route file is
     * application code that happens not to be under `app/`.
     */
    private const TREES = ['app', 'routes', 'resources/views', 'config', 'database'];

    /**
     * Every `config('premier.…')` reference the application makes, as key => the files asking.
     *
     * @return array<string, list<string>>
     */
    private function referencedKeys(): array
    {
        $base = dirname(__DIR__, 2);

        $files = new \AppendIterator;
        foreach (self::TREES as $tree) {
            if (! is_dir($base.'/'.$tree)) {
                continue;
            }

            $files->append(new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base.'/'.$tree, \FilesystemIterator::SKIP_DOTS)
            ));
        }

        $keys = [];

        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            // `config/premier.php` declares the keys; it does not ask for them. Reading it
            // would turn every default into a reference to itself.
            if (str_starts_with(str_replace($base.'/', '', $file->getPathname()), 'config/')) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (preg_match_all("/config\(\s*'(premier\.[a-zA-Z0-9_.]+)'/", $source, $matches) === 0) {
                continue;
            }

            $relative = str_replace($base.'/', '', $file->getPathname());

            foreach ($matches[1] as $key) {
                $keys[$key][] = $relative;
            }
        }

        foreach ($keys as $key => $files) {
            $keys[$key] = array_values(array_unique($files));
        }

        ksort($keys);

        return $keys;
    }

    #[Test]
    public function every_premier_setting_the_application_reads_is_one_the_configuration_defines(): void
    {
        $referenced = $this->referencedKeys();

        $this->assertNotEmpty(
            $referenced,
            'No `config(\'premier.…\')` call was found in '.implode(', ', self::TREES)
                .', which means this guard is reading the wrong tree.'
        );

        $missing = [];

        foreach ($referenced as $key => $files) {
            if (! config()->has($key)) {
                $missing[$key] = $files;
            }
        }

        $this->assertSame([], $missing, $this->explain($missing));
    }

    #[Test]
    public function the_guard_can_tell_a_defined_key_from_an_undefined_one(): void
    {
        // Without this the test above would pass just as well against a `has()` that always
        // returned true, which is the failure mode of every test that only ever sees green.
        $this->assertTrue(config()->has('premier.default_reporting_currency'));
        $this->assertFalse(config()->has('premier.a_key_no_one_has_ever_defined'));
    }

    #[Test]
    public function the_three_settings_that_were_being_read_under_the_wrong_name_resolve(): void
    {
        // The four broken references named these three keys. Each fallback equalled the configured
        // default at the time, so only the name was wrong — and only a name check could see it.
        $this->assertNotNull(config('premier.default_reporting_currency'));
        $this->assertNotNull(config('premier.business_timezone'));
        $this->assertNotEmpty(config('premier.supported_locales'));
    }

    /** @param array<string, list<string>> $missing */
    private function explain(array $missing): string
    {
        if ($missing === []) {
            return '';
        }

        $lines = [
            'These settings are read by the application but defined nowhere in config/premier.php.',
            'A `config()` fallback hides this: the call returns the fallback forever and the owner\'s',
            'configuration is silently ignored. Either define the key or correct the name.',
            '',
        ];

        foreach ($missing as $key => $files) {
            $lines[] = sprintf('  %s — read by %s', $key, implode(', ', $files));
        }

        return implode("\n", $lines);
    }
}
