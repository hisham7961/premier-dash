<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Sync\SyncFailure;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Whoever sets up an account of Odoo reads two documents beside the page. What they call a button, a state or
 * a refusal has to be what the page calls it, or it is looked for in vain.
 */
final class AccountInstructionsTest extends TestCase
{
    private const INTEGRATION = 'docs/ODOO_INTEGRATION.md';

    private const DEPLOYMENT = 'docs/v4/DEPLOYMENT_AND_ROLLBACK.md';

    #[Test]
    public function every_refusal_the_instructions_explain_is_one_the_platform_says(): void
    {
        $said = $this->whatThePlatformSays();

        foreach ([self::INTEGRATION => '## 11. When an account is refused', self::DEPLOYMENT => '### 5.3 Why it is refused'] as $path => $from) {
            $rows = $this->firstColumn($this->part($path, $from), 'say');
            self::assertGreaterThan(4, count($rows), $path);

            foreach ($rows as $row) {
                // A row may name several, one after the other.
                $left = trim(str_replace($said, '', $row), ' ,');
                self::assertSame('', $left, "{$path} explains a refusal nobody is shown: {$row}");
            }
        }
    }

    #[Test]
    public function a_303_a_missing_database_a_refused_host_a_wrong_key_and_a_missing_right_are_all_explained(): void
    {
        $text = $this->part(self::INTEGRATION, '## 11. When an account is refused');

        foreach (['redirect_to_login', 'redirect_to_database_selector', 'database_unknown', 'unsafe_host', 'host_not_approved', 'auth', 'permission', 'company_scope'] as $refusal) {
            self::assertStringContainsString(SyncFailure::describe($refusal)['title']['en'], (string) preg_replace('/\s+/', ' ', $text), $refusal);
        }
    }

    #[Test]
    public function every_button_and_every_step_the_instructions_name_is_on_the_page(): void
    {
        $page = (string) file_get_contents(base_path('resources/js/i18n/en.js'));
        $steps = array_map(static fn (string $step): string => (string) trans("odoo.setup.step.{$step}", [], 'en'), OdooSetupGuide::STEPS);
        $names = [];

        foreach ($this->firstColumn($this->part(self::DEPLOYMENT, '### 5.2 A second account'), 'On the page') as $row) {
            $names[] = explode(':', $row)[0];
        }

        preg_match_all('/"([^"]{4,40})"/', $this->part(self::INTEGRATION, '## 11. When an account is refused'), $quoted);
        self::assertGreaterThan(8, count($names));

        foreach ([...$names, ...$quoted[1]] as $name) {
            self::assertTrue(str_contains($page, "'{$name}'") || in_array($name, $steps, true), "No button and no step is called: {$name}");
        }
    }

    #[Test]
    public function every_command_of_the_integration_document_and_each_option_of_it_exists(): void
    {
        preg_match_all('/`(?:php artisan )?((?:odoo|premier):[a-z-]+)((?: --[a-z-]+(?:=[^\s`]+)?)*)`/', $this->document(self::INTEGRATION), $named, PREG_SET_ORDER);
        self::assertGreaterThan(5, count($named));

        foreach ($named as [$whole, $command, $options]) {
            self::assertArrayHasKey($command, Artisan::all(), $whole);
            preg_match_all('/--([a-z-]+)/', $options, $each);

            foreach ($each[1] as $option) {
                self::assertTrue(Artisan::all()[$command]->getDefinition()->hasOption($option), "{$whole} has no --{$option}");
            }
        }
    }

    /** What was read out of invented answers is not told as if a server had given them. */
    #[Test]
    public function no_release_but_the_one_that_was_read_is_called_tried_on_a_server(): void
    {
        $said = (string) preg_replace('/\s+/', ' ', $this->part(self::INTEGRATION, '### What was proved, and on what'));

        self::assertStringContainsString('| A real server of any release but 19.0 | **Never.**', $said);
        self::assertStringContainsString("| A second account of the owner's | **Not shown.**", $said);
        self::assertStringContainsString('None of these but the one named was ever read for real', (string) preg_replace('/\s+/', ' ', $this->part(self::DEPLOYMENT, '### 5.2 A second account')));
    }

    /** @return list<string> longest first, so that no name is taken for a part of another */
    private function whatThePlatformSays(): array
    {
        $all = [];

        foreach ((new ReflectionClass(SyncFailure::class))->getConstants() as $constant) {
            if (is_array($constant) && isset($constant['redirect_to_login'])) {
                $all = array_map(static fn (string $refusal): string => SyncFailure::describe($refusal)['title']['en'], array_keys($constant));
            }
        }

        usort($all, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        self::assertNotEmpty($all);

        return $all;
    }

    /** @return list<string> the first cell of each row of the table whose heading holds these words */
    private function firstColumn(string $text, string $heading): array
    {
        self::assertSame(1, preg_match('/^\|[^|\n]*'.preg_quote($heading, '/').'[^|\n]*\|.*\n\|[-| ]+\n((?:\|.*\n)+)/m', $text, $table), "no table headed: {$heading}");

        return array_map(static fn (string $row): string => trim(explode('|', $row)[1]), explode("\n", trim($table[1])));
    }

    private function part(string $path, string $from): string
    {
        $text = $this->document($path);
        $start = strpos($text, $from);
        self::assertNotFalse($start, "{$path} has no part: {$from}");
        $level = strspn($from, '#');
        preg_match('/\n#{2,'.$level.'} /', $text, $end, PREG_OFFSET_CAPTURE, $start + 1);

        return substr($text, $start, ($end[0][1] ?? strlen($text)) - $start)."\n";
    }

    private function document(string $path): string
    {
        return (string) file_get_contents(base_path('../'.$path));
    }
}
