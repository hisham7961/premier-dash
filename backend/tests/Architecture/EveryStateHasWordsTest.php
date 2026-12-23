<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Every state a record can be in is said in both languages.
 *
 * `WordsOfCodesTest` begins at the pages and asks whether what they print has words. This one begins
 * at the database, which knows every state there is: a state added to a table and worded nowhere is
 * found here before a page prints it as the machine writes it.
 */
final class EveryStateHasWordsTest extends TestCase
{
    use RefreshDatabase;

    /** The columns that say where something stands. */
    private const SAYS_WHERE_IT_STANDS = '/(?:status|state|standing|outcome|verdict|result|adjudication|ended_because|decision)$/';

    /**
     * States with no list of words of their own: what is said in their place, or why nobody is told.
     *
     * @var array<string, string>
     */
    private const SAID_ANOTHER_WAY = [
        'ai_attachments.scan_state' => 'A sentence of `AttachmentView::scan`, with the scanner and the day.',
        'books_audit_sweeps.state' => 'The page says in a sentence how far it came and when it stopped.',
        'books_audit_units.state' => 'Counted in columns with headings of their own. What was not looked at gives its reason in words.',
        'company_mailboxes.state' => 'The list holds the ones authorised, each with who and since when. One withdrawn is not on it.',
        'compliance_record_deadlines.state' => 'A date, or a sentence of `RecordVocabulary::clockWords` that says why there is none.',
        'jurisdictions.coverage_status' => 'The pages say what `PlaceCoverage` counts. This column is worked out from the packs and shown to nobody.',
        'legal_audit_periods.state' => 'Counted in columns with headings of their own.',
        'legal_audit_remediation_requests.state' => 'It follows its task, and the task is what is shown.',
        'legal_audit_runs.state' => 'The page says in a sentence how far it came and when it stopped.',
        'legal_closing_exceptions.ended_because' => 'Kept for the record of the close. An exception that ended lifts nothing, and what it held is listed again.',
        'legal_closing_versions.ended_because' => 'Kept for the record of the close. The history of the period says who opened it again and why.',
        'legal_form_definitions.status' => '`ReferencePresenter` sends its words with it.',
        'legal_obligation_evidence.review_state' => 'What it is worth is said by `EvidenceStanding`, which begins at the review.',
        'legal_source_checks.outcome' => 'Each that failed has a sentence under `monitoring.why_asked`. One that was read needs none.',
        'legal_sources.monitoring_state' => 'What is known of a source is said by `SourceHealth`.',
        'legal_taxonomies.status' => '`ReferencePresenter` sends its words with it.',
        'notification_deliveries.outcome' => 'Kept to see why a notice did not arrive. No page shows it.',
        'product_claim_verdicts.state' => 'The page lists the one in force and the ones suggested under headings of their own.',
        'what_if_scenarios.planning_status' => 'The page says whether it was adopted, from the approval.',
    ];

    #[Test]
    public function every_state_the_database_allows_is_said_in_both_languages(): void
    {
        $words = $this->words();
        self::assertGreaterThan(400, count($words), 'the words are no longer found');
        $silent = [];
        $checked = 0;

        foreach ($this->states() as $column => $codes) {
            $checked++;

            foreach ($words as $said) {
                if (array_diff($codes, $said) === []) {
                    continue 2;
                }
            }

            if (! $this->isDescribed($codes)) {
                $silent[] = $column;
            }
        }

        self::assertGreaterThan(80, $checked, 'the lists of the database are no longer found');
        sort($silent);
        self::assertSame(array_keys(self::SAID_ANOTHER_WAY), $silent, 'Word every state of the column in both languages, or say here what is said in its place.');
    }

    /** @return array<string, list<string>> each column that says where something stands, and everything it may hold */
    private function states(): array
    {
        $states = [];

        foreach (DB::select("SELECT r.relname AS held_by, pg_get_constraintdef(c.oid) AS said FROM pg_constraint c JOIN pg_class r ON r.oid = c.conrelid JOIN pg_namespace n ON n.oid = r.relnamespace WHERE c.contype = 'c' AND n.nspname = current_schema()") as $check) {
            preg_match_all('/\(*"?([a-z_]+)"?\)*(?:::text)?\)* = ANY \(\(?ARRAY\[([^\]]+)\]/', $check->said, $lists, PREG_SET_ORDER);

            foreach ($lists as [, $column, $allowed]) {
                preg_match_all("/'((?:[^']|'')*)'/", $allowed, $codes);

                // A second condition can name some of them. The longest list is all of them.
                if (preg_match(self::SAYS_WHERE_IT_STANDS, $column) === 1 && count($codes[1]) > count($states[$check->held_by.'.'.$column] ?? [])) {
                    $states[$check->held_by.'.'.$column] = $codes[1];
                }
            }
        }

        ksort($states);

        return $states;
    }

    /** @return list<list<string>> the codes of each list of words there is, on the web, on the server and in the code */
    private function words(): array
    {
        $lists = [];

        foreach (['en', 'ar'] as $locale) {
            $file = tempnam(sys_get_temp_dir(), 'words').'.mjs';
            file_put_contents($file, sprintf("import words from '%s';\nprocess.stdout.write(JSON.stringify(words));", resource_path("js/i18n/{$locale}.js")));
            self::collect((array) json_decode((string) shell_exec('node '.escapeshellarg($file).' 2>/dev/null'), true), 'web', $lists[$locale]);
            @unlink($file);

            foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
                self::collect(require $file, basename($file), $lists[$locale]);
            }
        }

        $both = [];

        foreach ($lists['en'] as $where => $codes) {
            $both[] = array_values(array_intersect($codes, $lists['ar'][$where] ?? []));
        }

        foreach (self::classes() as $class) {
            foreach (self::keptIn($class) as $kept) {
                self::pairs($kept, $both);
            }
        }

        return array_values(array_filter($both));
    }

    /**
     * @param  array<array-key, mixed>  $words
     * @param  array<string, list<string>>|null  $lists
     */
    private static function collect(array $words, string $where, ?array &$lists): void
    {
        foreach ($words as $code => $said) {
            if (is_array($said)) {
                self::collect($said, $where.'.'.$code, $lists);
            }

            // A state can have a name and a meaning beside it.
            if (is_array($said) || trim((string) $said) !== '') {
                $lists[$where][] = (string) $code;
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $kept
     * @param  list<list<string>>  $both
     */
    private static function pairs(array $kept, array &$both): void
    {
        $codes = [];

        foreach ($kept as $code => $said) {
            if (! is_array($said)) {
                continue;
            }

            if (preg_match('/\p{Arabic}/u', implode(' ', array_filter($said, is_string(...)))) === 1) {
                $codes[] = (string) $code;
            } else {
                self::pairs($said, $both);
            }
        }

        $both[] = $codes;
    }

    /**
     * What a class holds in its constants, and what it hands out as labels.
     *
     * @param  class-string  $class
     * @return list<array<array-key, mixed>>
     */
    private static function keptIn(string $class): array
    {
        $reflection = new ReflectionClass($class);
        $kept = array_values(array_filter($reflection->getConstants(), is_array(...)));

        foreach ($reflection->getMethods(ReflectionMethod::IS_STATIC) as $method) {
            if ($method->class === $class && $method->getNumberOfParameters() === 0 && (string) $method->getReturnType() === 'array' && preg_match('/(?:labels|words)$/i', $method->name) === 1) {
                $kept[] = (array) $method->invoke(null);
            }
        }

        return $kept;
    }

    /**
     * Whether some class says each of these when it is given the code.
     *
     * @param  list<string>  $codes
     */
    private function isDescribed(array $codes): bool
    {
        foreach (self::classes() as $class) {
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_STATIC) as $method) {
                if ($method->class !== $class || ! $method->isPublic() || $method->getNumberOfRequiredParameters() !== 1 || ! str_starts_with($method->name, 'describe')) {
                    continue;
                }

                $say = static function (string $code) use ($method): string {
                    try {
                        return implode(' ', array_filter((array) $method->invoke(null, $code), is_string(...)));
                    } catch (\Throwable) {
                        return '';
                    }
                };
                $anything = $say('no_such_code');

                // One that says the same of any code says nothing of this one.
                if (array_filter($codes, static fn (string $code): bool => $say($code) === $anything || preg_match('/\p{Arabic}/u', $say($code)) !== 1) === []) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<class-string> */
    private static function classes(): array
    {
        static $classes = null;

        if ($classes !== null) {
            return $classes;
        }

        $classes = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr((string) $file, strlen(app_path()) + 1));

            // A trait cannot be asked for what it holds.
            if (str_ends_with((string) $file, '.php') && (class_exists($class) || interface_exists($class))) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
