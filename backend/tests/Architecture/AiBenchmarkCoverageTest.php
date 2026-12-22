<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AiEvaluationCorpus;
use Tests\TestCase;

/**
 * V3 §40's two lists, restated here in the specification's own words.
 *
 * The point of writing them out again is that this test fails when somebody quietly drops one. A
 * benchmark centre that measures fifteen of sixteen things, or that has twelve categories because
 * the thirteenth was awkward, still looks complete on a screen — the missing column is simply not
 * there to notice. So the spec's lists live here as literals, and the code's lists are asserted
 * against them rather than against themselves.
 *
 * Both lists are also asserted to be *in §40's order*, because the order is how a reader checks
 * them against the brief.
 */
final class AiBenchmarkCoverageTest extends TestCase
{
    /**
     * §40: *"Measure: numerical accuracy; tool selection accuracy; evidence grounding; report
     * generation success; Arabic language quality; English language quality; financial reasoning;
     * context understanding; follow-up understanding; privacy compliance; authorization compliance;
     * response latency; token usage; cost; structured output reliability; error recovery."*
     */
    private const MEASURES = [
        'numerical accuracy' => BenchmarkMeasure::NUMERICAL_ACCURACY,
        'tool selection accuracy' => BenchmarkMeasure::TOOL_SELECTION,
        'evidence grounding' => BenchmarkMeasure::EVIDENCE_GROUNDING,
        'report generation success' => BenchmarkMeasure::REPORT_GENERATION,
        'Arabic language quality' => BenchmarkMeasure::ARABIC_QUALITY,
        'English language quality' => BenchmarkMeasure::ENGLISH_QUALITY,
        'financial reasoning' => BenchmarkMeasure::FINANCIAL_REASONING,
        'context understanding' => BenchmarkMeasure::CONTEXT_UNDERSTANDING,
        'follow-up understanding' => BenchmarkMeasure::FOLLOW_UP_UNDERSTANDING,
        'privacy compliance' => BenchmarkMeasure::PRIVACY_COMPLIANCE,
        'authorization compliance' => BenchmarkMeasure::AUTHORIZATION_COMPLIANCE,
        'response latency' => BenchmarkMeasure::LATENCY,
        'token usage' => BenchmarkMeasure::TOKEN_USAGE,
        'cost' => BenchmarkMeasure::COST,
        'structured output reliability' => BenchmarkMeasure::STRUCTURED_OUTPUT,
        'error recovery' => BenchmarkMeasure::ERROR_RECOVERY,
    ];

    /**
     * §40: *"Create evaluation categories for: sales; accounting; customers; products; tax;
     * inventory; SaaS subscriptions; expenses; forecasts; cash flow; what-if scenarios; reporting;
     * data quality."*
     */
    private const CATEGORIES = [
        'sales' => BenchmarkCategory::SALES,
        'accounting' => BenchmarkCategory::ACCOUNTING,
        'customers' => BenchmarkCategory::CUSTOMERS,
        'products' => BenchmarkCategory::PRODUCTS,
        'tax' => BenchmarkCategory::TAX,
        'inventory' => BenchmarkCategory::INVENTORY,
        'SaaS subscriptions' => BenchmarkCategory::SUBSCRIPTIONS,
        'expenses' => BenchmarkCategory::EXPENSES,
        'forecasts' => BenchmarkCategory::FORECASTS,
        'cash flow' => BenchmarkCategory::CASH_FLOW,
        'what-if scenarios' => BenchmarkCategory::WHAT_IF,
        'reporting' => BenchmarkCategory::REPORTING,
        'data quality' => BenchmarkCategory::DATA_QUALITY,
    ];

    #[Test]
    public function every_measure_the_brief_names_exists_in_the_brief_s_order(): void
    {
        self::assertSame(array_values(self::MEASURES), BenchmarkMeasure::ALL);
        self::assertSame(array_values(self::MEASURES), BenchmarkMeasure::keys());
    }

    #[Test]
    public function every_measure_is_described_in_both_languages_and_says_how_it_is_scored(): void
    {
        foreach (BenchmarkMeasure::all() as $key => $measure) {
            self::assertNotSame('', trim($measure['label']), "{$key} has no English label.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $measure['label_ar'], "{$key} has no Arabic label.");
            self::assertNotSame('', trim($measure['scored_by']), "{$key} does not say how it is scored.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $measure['scored_by_ar'], "{$key} does not say in Arabic how it is scored.");
            self::assertContains($measure['half'], [BenchmarkMeasure::FIXTURE, BenchmarkMeasure::MODEL, BenchmarkMeasure::BOTH]);
            self::assertContains($measure['unit'], [
                BenchmarkMeasure::SHARE, BenchmarkMeasure::MILLISECONDS,
                BenchmarkMeasure::TOKENS, BenchmarkMeasure::MONEY,
            ]);
        }
    }

    #[Test]
    public function every_category_the_brief_names_exists_in_the_brief_s_order(): void
    {
        // The thirteen first and in order, then the one the legal officer brought with it.
        $all = [...array_values(self::CATEGORIES), BenchmarkCategory::LEGAL];

        self::assertSame($all, BenchmarkCategory::ALL);
        self::assertSame($all, BenchmarkCategory::keys());
    }

    #[Test]
    public function every_category_is_described_in_both_languages(): void
    {
        foreach (BenchmarkCategory::all() as $key => $category) {
            self::assertNotSame('', trim($category['label']), "{$key} has no English label.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $category['label_ar'], "{$key} has no Arabic label.");
            self::assertNotSame('', trim($category['covers']), "{$key} does not say what it covers.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $category['covers_ar'], "{$key} does not say in Arabic what it covers.");
        }
    }

    // ── The corpus and the file it is exported to ─────────────────────────────────────

    #[Test]
    public function the_exported_corpus_is_current(): void
    {
        self::assertTrue(BenchmarkCorpus::exists(), 'No corpus has been exported. Run php artisan premier:ai-corpus.');

        $exported = BenchmarkCorpus::cases();
        $fixture = AiEvaluationCorpus::cases();

        self::assertCount(
            count($fixture),
            $exported,
            'The exported corpus and the fixture hold different numbers of cases. Run php artisan premier:ai-corpus.',
        );

        self::assertSame(
            BenchmarkCorpus::digest($exported),
            BenchmarkCorpus::version(),
            'The exported corpus\'s version does not match its own cases.',
        );

        $ids = array_column($fixture, 'id');
        sort($ids);
        $exportedIds = array_column($exported, 'id');
        sort($exportedIds);

        self::assertSame($ids, $exportedIds, 'The exported corpus is out of date. Run php artisan premier:ai-corpus.');
    }

    #[Test]
    public function every_case_belongs_to_exactly_one_category(): void
    {
        $uncategorised = [];

        foreach (AiEvaluationCorpus::cases() as $case) {
            if (BenchmarkCategory::ofCase((string) $case['id']) === null) {
                $uncategorised[] = $case['id'];
            }
        }

        self::assertSame([], $uncategorised, 'These cases belong to no evaluation category: '.implode(', ', $uncategorised));
    }

    #[Test]
    public function no_category_is_empty(): void
    {
        foreach (BenchmarkCorpus::sampleSizes() as $category => $size) {
            // §40 asks for a category per business area, and a category with no questions in it is
            // a column of blanks on the comparison screen — which reads as "this model was not
            // tested here" when what it means is "nobody wrote the questions".
            self::assertGreaterThan(0, $size, "The {$category} category has no evaluation cases.");
        }
    }

    #[Test]
    public function the_exported_corpus_carries_no_expected_answers(): void
    {
        foreach (BenchmarkCorpus::cases() as $case) {
            // The expectations are arithmetic over an invented fixture business and are valid
            // only against it. Exporting them would invite a benchmark to score a live answer
            // against another company's figures. `BenchmarkCorpus` sets out the reasoning.
            self::assertArrayNotHasKey('expect', $case, "{$case['id']} was exported with its fixture expectation.");
            self::assertArrayNotHasKey('why', $case, "{$case['id']} was exported with its fixture working.");
        }
    }

    #[Test]
    public function the_corpus_reaches_the_three_hundred_cases_the_brief_asks_for(): void
    {
        // V2.1 §24: *"at least 300 distinct evaluation cases"*.
        self::assertGreaterThanOrEqual(300, count(BenchmarkCorpus::cases()));
    }
}
