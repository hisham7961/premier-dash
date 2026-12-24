<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

use Illuminate\Support\Facades\File;

/**
 * The evaluation cases, as the running application can read them.
 *
 * ## Why the cases are a file and not the test fixture
 *
 * `Tests\Support\AiEvaluationCorpus` is where the cases are written and argued over, and it is in
 * `tests/`, which `composer install --no-dev` does not autoload. A benchmark that only exists in a
 * test suite cannot be run against a real model on a real installation, which is precisely what
 * §40 asks for. So `premier:ai-corpus` exports the cases to `resources/ai/evaluation-corpus.json`,
 * this class reads that file at run time, and an architecture test fails the build when the two
 * have drifted apart.
 *
 * ## What is deliberately not exported
 *
 * **The expectations.** Every `expect` in the test corpus is arithmetic over the fixture's own
 * invented business — 1,900.000 is right for three invented orders and meaningless against a real
 * company's ledger. Exporting them would invite a benchmark to score a live answer against a
 * figure from a different business, and the first person to see a 0% accuracy score would
 * reasonably conclude the model was broken. The model half gets its ground truth from the
 * application's own engines, asked the same question at the same moment; the fixture half keeps
 * the hand-calculated expectations, where they are valid.
 *
 * **The working.** `why` explains an expectation, so it goes with it.
 *
 * What is exported is the part that is true of any installation: the question, the language it is
 * asked in, the task a person would expect it to be read as, the tool that should answer it, and
 * the arguments that tool should be called with. Where a case looks for one particular failure, that
 * too, and where the question is refused whoever asks it, that it has to be.
 *
 * ## Versioning
 *
 * The version is a digest of the exported cases. §40 asks for *"versioned evaluation cases"*, and a
 * hand-maintained version number is a promise somebody forgets to keep; a content digest cannot
 * drift from its content. Two runs carrying the same corpus version asked the same questions, and
 * two carrying different ones are not comparable however similar their scores look.
 */
final class BenchmarkCorpus
{
    public const PATH = 'ai/evaluation-corpus.json';

    /** @var array<string, mixed>|null */
    private static ?array $loaded = null;

    public static function path(): string
    {
        return resource_path(self::PATH);
    }

    public static function exists(): bool
    {
        return File::exists(self::path());
    }

    /** Forget the cached file — for tests that write a corpus of their own. */
    public static function forget(): void
    {
        self::$loaded = null;
    }

    /** @return array<string, mixed> */
    public static function document(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }

        if (! self::exists()) {
            return self::$loaded = ['version' => null, 'count' => 0, 'cases' => []];
        }

        $decoded = json_decode((string) File::get(self::path()), true, 32, JSON_THROW_ON_ERROR);

        return self::$loaded = is_array($decoded) ? $decoded : ['version' => null, 'count' => 0, 'cases' => []];
    }

    public static function version(): ?string
    {
        $version = self::document()['version'] ?? null;

        return is_string($version) ? $version : null;
    }

    /** @return list<array{id: string, category: string, lang: string, ask: string, task: ?string, tool: ?string, arguments: array<string, mixed>}> */
    public static function cases(): array
    {
        $cases = self::document()['cases'] ?? [];

        return is_array($cases) ? array_values($cases) : [];
    }

    /** @return list<array<string, mixed>> */
    public static function forCategories(array $categories): array
    {
        if ($categories === []) {
            return self::cases();
        }

        return array_values(array_filter(
            self::cases(),
            static fn (array $case): bool => in_array($case['category'] ?? null, $categories, true),
        ));
    }

    /**
     * How many of these are cases of their own, and not one before asked in the other language.
     *
     * @param  list<array<string, mixed>>  $cases
     */
    public static function own(array $cases): int
    {
        return count(array_filter($cases, static fn (array $case): bool => ! isset($case['same_as'])));
    }

    /**
     * What each case that looks for one particular failure looks for.
     *
     * @return array<string, string> a {@see LegalFailure} by the case's id
     */
    public static function examined(): array
    {
        return array_column(array_filter(self::cases(), static fn (array $case): bool => isset($case['examines'])), 'examines', 'id');
    }

    /**
     * How many cases look for each failure, with nought where none does.
     *
     * @return array<string, int>
     */
    public static function casesByFailure(): array
    {
        return [...array_fill_keys(LegalFailure::ALL, 0), ...array_count_values(self::examined())];
    }

    /**
     * How many cases each category holds.
     *
     * Published beside a run because §40 asks for sample sizes, and because a category's score is
     * unreadable without one: three cases at 100% and ninety at 97% are not the same claim.
     *
     * @return array<string, int>
     */
    public static function sampleSizes(): array
    {
        $sizes = array_fill_keys(BenchmarkCategory::ALL, 0);

        foreach (self::cases() as $case) {
            $category = $case['category'] ?? null;

            if (is_string($category) && array_key_exists($category, $sizes)) {
                $sizes[$category]++;
            }
        }

        return $sizes;
    }

    /**
     * The digest of a set of exported cases.
     *
     * Over the canonical JSON of the cases alone, so that regenerating the file without changing a
     * case leaves the version alone, and changing one word of one question changes it.
     *
     * @param  list<array<string, mixed>>  $cases
     */
    public static function digest(array $cases): string
    {
        return substr(hash('sha256', json_encode(
            $cases,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        )), 0, 16);
    }
}
