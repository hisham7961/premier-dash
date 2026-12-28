<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The commands the operating documents tell an operator to type.
 *
 * A runbook is read once, under pressure, by someone who is not going to check whether the flag
 * still means what it meant when the section was written. Three of its commands had drifted:
 *
 *  - `DEPLOYMENT.md` §2 generated the application key by running `artisan` inside a clone three
 *    commands old, before anything had installed `vendor/autoload.php`.
 *  - `DEPLOYMENT.md` §5 rolled a release back with `migrate:rollback --step=1`, which reverts one
 *    migration rather than the release's batch.
 *  - `docs/v3/MIGRATION_AND_ROLLBACK.md` §5 named `--step=2` for two migrations that are now 42nd
 *    and 43rd of 70, so the count reached two unrelated migrations instead.
 *
 * All three are the same mistake: a command written against the tree as it stood. So the
 * assertions here are about forms that cannot drift rather than about the specific commands —
 * a named path, a batch read on the day, a command the application actually registers.
 */
final class RunbookCommandTest extends TestCase
{
    /** The documents an operator is told to follow. */
    private const RUNBOOKS = [
        'docs/UPGRADE.md',
        'DEPLOYMENT.md',
        'docs/RUNBOOK.md',
        'docs/RELEASE.md',
        'docs/v3/MIGRATION_AND_ROLLBACK.md',
        'docs/v4/DEPLOYMENT_AND_ROLLBACK.md',
        'docs/v7/RUNBOOKS.md',
    ];

    /**
     * Commands named in a runbook that this application does not define.
     *
     * `artisan` answers "command not defined" and the operator is left mid-procedure. The one
     * exception is a command documented as belonging to something else, and there are none.
     */
    #[Test]
    public function every_artisan_command_a_runbook_names_is_one_the_application_registers(): void
    {
        $registered = array_keys(Artisan::all());
        $unknown = [];

        foreach ($this->runbooks() as $path => $text) {
            preg_match_all('/php artisan ([a-z][a-z0-9:_-]*)/', $text, $matches);

            foreach (array_unique($matches[1]) as $command) {
                if (! in_array($command, $registered, true)) {
                    $unknown[] = $path.' names `php artisan '.$command.'`';
                }
            }
        }

        $this->assertSame([], $unknown, implode("\n", $unknown));
    }

    /**
     * A release rollback is a batch, not a count.
     *
     * `--step=N` is *"the number of migrations to be reverted"* and is counted backwards from the
     * head of the `migrations` table; `--batch=n` is *"the batch of migrations (identified by
     * their batch number) to be reverted"*, and a deployment is a batch. A step count is correct
     * only on the day it is written, which is why no runbook may carry one.
     */
    #[Test]
    public function no_runbook_rolls_a_migration_back_by_a_step_count(): void
    {
        $offenders = [];

        foreach ($this->runbooks() as $path => $text) {
            foreach ($this->commands($text, 'migrate:rollback') as $line => $command) {
                if (preg_match('/--step[= ]/', $command) === 1) {
                    $offenders[] = $path.':'.$line.' — '.trim($command);
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "A runbook rolls migrations back by a step count, which is relative to the head of the\n"
            ."migration table and is wrong by the next release. Use --batch=<n>, read from\n"
            .'`migrate:status` on the day, and --path= to name the file: '."\n".implode("\n", $offenders),
        );
    }

    /**
     * A `--path=` in a runbook must name a migration that is actually there.
     *
     * The form that cannot drift is only an improvement while the file it names exists; a renamed
     * migration turns it into a command that silently reverts nothing.
     */
    #[Test]
    public function every_migration_path_a_runbook_names_exists(): void
    {
        $missing = [];

        foreach ($this->runbooks() as $path => $text) {
            preg_match_all('#--path=(database/migrations/\S+?\.php)#', $text, $matches);

            foreach (array_unique($matches[1]) as $migration) {
                if (! File::exists(base_path($migration))) {
                    $missing[] = $path.' names --path='.$migration.', which is not in the tree';
                }
            }
        }

        $this->assertSame([], $missing, implode("\n", $missing));
    }

    /**
     * A `--path=` rollback needs `--batch` or `--step` beside it.
     *
     * Without one, `Migrator::getMigrationsForRollback()` returns the **last batch** and `--path`
     * only filters that batch's files. For a migration that went out in an earlier release the
     * command prints `Migration not found` for every file it did consider and reverts nothing —
     * exit status 0, operator none the wiser. Measured against a migrated database with
     * `--pretend`: `--path` alone reaches the migration only while it is still in the last batch.
     */
    #[Test]
    public function a_path_scoped_rollback_also_names_the_batch_it_is_in(): void
    {
        $unscoped = [];

        foreach ($this->runbooks() as $path => $text) {
            foreach ($this->commands($text, 'migrate:rollback') as $line => $command) {
                if (! str_contains($command, '--path=')) {
                    continue;
                }

                if (preg_match('/--(batch|step)[= ]/', $command) === 0) {
                    $unscoped[] = $path.':'.$line.' — '.trim($command);
                }
            }
        }

        $this->assertSame([], $unscoped, implode("\n", $unscoped));
    }

    /**
     * The key-generation command must not need the application it is generating a key for.
     *
     * §2 clones, copies the environment template and then generates a key. Anything invoking
     * `artisan` at that point in the procedure fails: no `composer install` has run and no image
     * has been built, so there is no autoloader. This asserts the ordering rather than the
     * specific command, so a future rewrite of §2 is held to the same thing.
     */
    #[Test]
    public function the_compose_procedure_does_not_run_artisan_before_anything_installs_it(): void
    {
        $commands = $this->fencedCommands($this->section($this->runbooks()['DEPLOYMENT.md'], '## 2. Docker Compose'));

        $this->assertNotEmpty($commands, 'DEPLOYMENT.md §2 has no commands in it');

        $premature = [];

        foreach ($commands as $command) {
            if (str_contains($command, 'up -d --build')) {
                break; // From here the images exist and artisan has an autoloader.
            }

            if (str_contains($command, 'artisan')) {
                $premature[] = trim($command);
            }
        }

        $this->assertSame(
            [],
            $premature,
            "DEPLOYMENT.md §2 invokes artisan before `up -d --build`. At that point the clone has\n"
            ."no vendor/ and no image has been built, so the command exits with\n"
            .'`Failed to open stream: backend/vendor/autoload.php`: '."\n".implode("\n", $premature),
        );
    }

    /**
     * The key one-liner §2 does use produces exactly what `key:generate --show` would.
     *
     * Not a tautology: `Encrypter::generateKey()` takes its length from `app.cipher`, so an
     * installation that moved to a 128-bit cipher would need 16 bytes and this document would be
     * handing out a key of the wrong length. The assertion ties the document to the configuration.
     */
    #[Test]
    public function the_documented_key_one_liner_produces_a_key_of_the_configured_length(): void
    {
        $text = $this->runbooks()['DEPLOYMENT.md'];

        $this->assertMatchesRegularExpression(
            '/base64_encode\(random_bytes\((\d+)\)\)/',
            $text,
            'DEPLOYMENT.md no longer documents a self-contained key one-liner',
        );

        preg_match('/base64_encode\(random_bytes\((\d+)\)\)/', $text, $matches);

        $this->assertSame(
            strlen(Encrypter::generateKey((string) config('app.cipher'))),
            (int) $matches[1],
            'DEPLOYMENT.md generates a key of the wrong length for the configured '
            .config('app.cipher').' cipher.',
        );
    }

    /**
     * The maintenance-mode command in §5 works, and this pins the reason it works.
     *
     * `errors::503` is not a view this application ships, and `view()->exists('errors::503')` is
     * false — which is what made it look broken during the review. It resolves all the same,
     * because `DownCommand::prerenderView()` runs `RegisterErrorViewPaths` first and that pushes
     * the framework's own `Exceptions/views` directory onto the `errors` namespace. So the
     * document is right and the reason is in a vendor directory, which is exactly the kind of
     * thing that stops being true during an upgrade without anybody noticing.
     */
    #[Test]
    public function the_documented_maintenance_mode_view_resolves(): void
    {
        $text = $this->runbooks()['DEPLOYMENT.md'];

        preg_match_all('/php artisan down[^\n`]*/', $text, $matches);
        $this->assertNotEmpty($matches[0], 'DEPLOYMENT.md no longer documents `artisan down`');

        foreach ($matches[0] as $command) {
            if (preg_match('/--render=["\']?([^"\'\s]+)/', $command, $render) === 0) {
                continue;
            }

            (new RegisterErrorViewPaths)();

            $this->assertTrue(
                view()->exists($render[1]),
                'DEPLOYMENT.md tells the operator to prerender `'.$render[1].'`, which does not '
                .'resolve even with the framework\'s own error view paths registered. '
                .'`artisan down` would abort and leave the site up.',
            );
        }
    }

    /**
     * A procedure that copies the development template must say what to change in it, there.
     *
     * `backend/.env.example` ships `APP_ENV=local`, `APP_DEBUG=true`, `SESSION_SECURE_COOKIE=false`
     * and `LOG_LEVEL=debug`. An operator following §3 who skips `$EDITOR .env` gets debug pages on
     * a financial dashboard. The values were each named *somewhere* — three of them in SECURITY.md
     * §11 and in §8 — but not at the step that copies the file, and DEPLOYMENT.md referenced
     * SECURITY.md once, for the Odoo key, never for the hardening checklist.
     *
     * The assertion is on the section rather than on a line number, so moving the step does not
     * silently drop the warning with it.
     */
    #[Test]
    public function every_section_that_copies_the_development_template_names_what_must_change(): void
    {
        $text = $this->runbooks()['DEPLOYMENT.md'];
        $template = base_path('.env.example');

        $this->assertFileExists($template);

        $mustChange = [];

        foreach (['APP_ENV', 'APP_DEBUG', 'SESSION_SECURE_COOKIE', 'LOG_LEVEL'] as $setting) {
            if (preg_match('/^'.$setting.'=(.*)$/m', (string) file_get_contents($template), $match) === 1) {
                $value = trim(explode('#', $match[1])[0]);

                if (in_array($value, ['local', 'true', 'false', 'debug'], true)) {
                    $mustChange[] = $setting;
                }
            }
        }

        $this->assertNotEmpty($mustChange, 'the template no longer ships development values');

        foreach ($this->sectionsContaining($text, 'cp .env.example .env') as $heading => $section) {
            foreach ($mustChange as $setting) {
                $this->assertStringContainsString(
                    $setting,
                    $section,
                    'DEPLOYMENT.md "'.$heading.'" copies the development template without naming '
                    .$setting.', which the template ships at a value that is wrong for a server.',
                );
            }

            $this->assertStringContainsString(
                'SECURITY.md §11',
                $section,
                'DEPLOYMENT.md "'.$heading.'" copies the development template without pointing at '
                .'the hardening checklist.',
            );
        }
    }

    /**
     * Whatever the hardening checklist is for, it must cover every value the template gets wrong.
     *
     * Two lists of the same thing drift, and this one had: §11 named `APP_DEBUG` and `APP_ENV` and
     * not `SESSION_SECURE_COOKIE` or `LOG_LEVEL`, so an operator working through the checklist end
     * to end still shipped a cookie over plain HTTP.
     */
    #[Test]
    public function the_hardening_checklist_covers_every_development_value_in_the_template(): void
    {
        $security = (string) File::get(base_path('../SECURITY.md'));
        $checklist = $this->section($security, '## 11. Hardening checklist for the server');

        foreach (['APP_ENV', 'APP_DEBUG', 'SESSION_SECURE_COOKIE', 'LOG_LEVEL', 'PREMIER_DEMO_MODE'] as $setting) {
            $this->assertStringContainsString(
                $setting,
                $checklist,
                'SECURITY.md §11 does not name '.$setting.', which backend/.env.example ships at a '
                .'development value.',
            );
        }
    }

    /**
     * Every exit code `restore.sh` can return is in the table that tells an operator what to
     * alert on, and nothing is in that table that the script cannot return.
     *
     * The drift this catches was one-directional and silent: the script exited 0 for "restored
     * and nothing was compared" while the table defined 0 as "restored and verified against the
     * manifest", so a drill that proved nothing was indistinguishable from one that proved
     * everything. Both directions are asserted, because a code documented and never returned
     * sends an operator looking for a condition that cannot happen.
     */
    #[Test]
    public function the_documented_exit_codes_are_the_ones_restore_sh_returns(): void
    {
        $script = (string) File::get(base_path('../scripts/restore.sh'));
        $table = $this->section($this->runbooks()['DEPLOYMENT.md'], '## 6.');

        preg_match_all('/^\s*(?:exit|\}\s*&&\s*exit)\s+(\d+)/m', $script, $matches);
        $returned = array_values(array_unique(array_map(intval(...), $matches[1])));
        sort($returned);

        // 0 is the fall-through off the end of the script and never written as an `exit`, so it
        // is taken as always returned. Everything else has to be written down somewhere.
        $returned = array_values(array_unique([0, ...$returned]));
        sort($returned);

        $this->assertGreaterThan(1, count($returned), 'restore.sh has no failure exits — this guard is vacuous');

        preg_match_all('/^\| (\d+) \|/m', $table, $rows);
        $documented = array_values(array_unique(array_map(intval(...), $rows[1])));
        sort($documented);

        $this->assertSame(
            $returned,
            $documented,
            "DEPLOYMENT.md §6's exit-code table and scripts/restore.sh disagree.\n"
            .'The script returns '.implode(', ', $returned).'; the table lists '
            .implode(', ', $documented).". The table is what an operator alerts on, so a code the\n"
            .'script returns and the table omits is an outcome nobody has been told how to read.',
        );
    }

    /**
     * Every `##` section of a document whose body contains a string.
     *
     * @return array<string, string> heading => section
     */
    private function sectionsContaining(string $text, string $needle): array
    {
        preg_match_all('/^## .*$/m', $text, $headings, PREG_OFFSET_CAPTURE);

        $found = [];

        foreach ($headings[0] as $index => [$heading, $offset]) {
            $next = $headings[0][$index + 1][1] ?? strlen($text);
            $body = substr($text, $offset, $next - $offset);

            if (str_contains($body, $needle)) {
                $found[trim($heading, "# \n")] = $body;
            }
        }

        $this->assertNotEmpty($found, 'no section contains "'.$needle.'" — this guard is vacuous');

        return $found;
    }

    /** @return array<string, string> path => contents */
    private function runbooks(): array
    {
        $texts = [];

        foreach (self::RUNBOOKS as $path) {
            $full = base_path('../'.$path);

            if (File::exists($full)) {
                $texts[$path] = (string) File::get($full);
            }
        }

        $this->assertNotEmpty($texts, 'no runbook was found — this guard would pass vacuously');
        $this->assertCount(
            count(self::RUNBOOKS),
            $texts,
            'a runbook named by this guard is no longer in the tree: '
            .implode(', ', array_diff(self::RUNBOOKS, array_keys($texts))),
        );

        return $texts;
    }

    /**
     * Every invocation of one artisan command in a document, as line number => the whole command,
     * following a trailing `\` onto the next line the way a shell does.
     *
     * @return array<int, string>
     */
    private function commands(string $text, string $command): array
    {
        $lines = explode("\n", $text);
        $found = [];

        foreach ($lines as $index => $line) {
            if (! str_contains($line, 'php artisan '.$command)) {
                continue;
            }

            $whole = $line;
            $next = $index;

            while (str_ends_with(rtrim($whole), '\\') && isset($lines[$next + 1])) {
                $next++;
                $whole = rtrim(rtrim($whole), '\\').' '.$lines[$next];
            }

            $found[$index + 1] = $whole;
        }

        return $found;
    }

    /**
     * The lines inside fenced code blocks, in order — the commands, without the prose about them.
     *
     * The distinction matters: a sentence explaining why a command was *replaced* names the old
     * command, and a guard that read the whole section would see it as an instruction.
     *
     * @return list<string>
     */
    private function fencedCommands(string $text): array
    {
        preg_match_all('/```(?:bash|sh|shell)?\n(.*?)```/s', $text, $blocks);

        $commands = [];

        foreach ($blocks[1] as $block) {
            foreach (explode("\n", $block) as $line) {
                $line = trim($line);

                if ($line !== '' && ! str_starts_with($line, '#')) {
                    $commands[] = $line;
                }
            }
        }

        return $commands;
    }

    /** One `##` section of a document, up to the next one. */
    private function section(string $text, string $heading): string
    {
        $start = strpos($text, $heading);
        $this->assertIsInt($start, 'the document no longer has a section headed "'.$heading.'"');

        $end = strpos($text, "\n## ", $start + strlen($heading));

        return $end === false ? substr($text, $start) : substr($text, $start, $end - $start);
    }
}
