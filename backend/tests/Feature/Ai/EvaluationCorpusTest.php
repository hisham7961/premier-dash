<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AiEvaluationCorpus;
use Tests\TestCase;

/**
 * The §24 evaluation corpus, driven.
 *
 * One fixture, written down by hand in `Tests\Support\AiEvaluationCorpus`, and a list of
 * questions a person would actually type, each with the answer worked out from that fixture
 * rather than captured from a run. The driver is small on purpose: all the judgement is in the
 * corpus, where it can be read beside the arithmetic that justifies it.
 *
 * ## What this evaluates, and what it cannot
 *
 * Stated plainly because §24 asks for honesty about it and because the distinction decides what
 * a green run means:
 *
 * - **It evaluates** the deterministic half — how a question is classified, which specialist
 *   answers it, which tools that specialist may call, what the application measures for the
 *   question's own period and scope, what it refuses, and what it reports as unavailable rather
 *   than zero.
 * - **It does not evaluate** whether a real model picks the right tool and the right arguments
 *   for a question. No real model has answered: every test here runs against a scripted fake.
 *   Tool *selection* is what the optional real-provider benchmark is for, and that command does
 *   not run without the owner's authorisation (`docs/v2/AI_CORE.md` §8).
 *
 * So a case carries the arguments its question implies, and what is checked is that the
 * application, asked that, returns the figure the fixture says it should. A case is not a claim
 * about the model's reasoning.
 */
final class EvaluationCorpusTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    private int $connectionId;

    /** @var array<string, User> */
    private array $readers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $this->alpha, $this->beta] = $this->seedCompanies();
        $this->connectionId = $connection->id;

        AiEvaluationCorpus::seed($this->connectionId, ['alpha' => $this->alpha, 'beta' => $this->beta]);
    }

    // ─── The corpus's own shape ───────────────────────────────────────────────────────────

    #[Test]
    public function every_case_is_distinct_and_complete(): void
    {
        $cases = AiEvaluationCorpus::cases();

        self::assertNotSame([], $cases);

        $ids = array_column($cases, 'id');
        $asks = array_column($cases, 'ask');

        // *"at least 300 distinct evaluation cases"* — distinct questions, not 300 assertions
        // and not one question asked in several ways. Both are checked, because a corpus that
        // reaches its count by repeating a question with a different id is the failure the
        // requirement names.
        self::assertSame(count($cases), count(array_unique($ids)), 'Two cases share an id.');
        self::assertSame(count($cases), count(array_unique($asks)), 'Two cases ask the same question.');

        foreach ($cases as $case) {
            $id = $case['id'];

            self::assertArrayHasKey('lang', $case, "{$id} does not say what language it is in.");
            self::assertContains($case['lang'], ['en', 'ar'], "{$id} is in neither language.");
            self::assertArrayHasKey('why', $case, "{$id} states an expectation with no working.");
            self::assertNotSame('', trim((string) $case['why']), "{$id}'s working is empty.");
            self::assertArrayHasKey('expect', $case, "{$id} expects nothing.");
            self::assertNotSame([], $case['expect'], "{$id} expects nothing.");

            if (($case['tool'] ?? null) !== null) {
                self::assertContains(
                    $case['tool'],
                    app(ToolRegistry::class)->keys(),
                    "{$id} names a tool this installation does not have.",
                );
            }
        }
    }

    #[Test]
    public function both_languages_are_evaluated_and_not_merely_compiled(): void
    {
        $cases = AiEvaluationCorpus::cases();
        $arabic = array_filter($cases, static fn (array $c): bool => $c['lang'] === 'ar');

        // `eval-arabic-questions-near-zero`: the Arabic path has to be asked questions, not
        // handed translations of the English ones. A third is the floor; the corpus aims at half.
        self::assertGreaterThan(
            count($cases) / 3,
            count($arabic),
            'Fewer than a third of the corpus is in Arabic.',
        );

        foreach ($arabic as $case) {
            self::assertMatchesRegularExpression(
                '/\p{Arabic}/u',
                (string) $case['ask'],
                "{$case['id']} is marked Arabic but is not written in it.",
            );
        }
    }

    // ─── The cases ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_application_measures_what_the_corpus_says_it_should(): void
    {
        $failures = [];

        foreach (AiEvaluationCorpus::cases() as $case) {
            if (($case['tool'] ?? null) === null) {
                continue;
            }

            foreach ($this->check($case) as $failure) {
                $failures[] = $case['id'].': '.$failure;
            }
        }

        self::assertSame([], $failures, implode("\n", $failures));
    }

    #[Test]
    public function the_classifier_sends_each_question_where_a_person_would_expect(): void
    {
        $classifier = new TaskClassifier;
        $failures = [];

        foreach (AiEvaluationCorpus::cases() as $case) {
            if (! array_key_exists('task', $case)) {
                continue;
            }

            $reader = $this->reader($case['reader'] ?? 'alpha');
            $this->actingAs($reader);
            $decision = $classifier->classify(
                (string) $case['ask'],
                $this->context($reader, $case),
                $case['screen'] ?? null,
            );

            $expected = $case['task'] ?? 'unclassified';

            if ($decision->task !== $expected) {
                $failures[] = $case['id'].": '{$case['ask']}' was read as '{$decision->task}', not '{$expected}'.";
            }
        }

        self::assertSame([], $failures, implode("\n", $failures));
    }

    // ─── Running one case ─────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $case
     * @return list<string>
     */
    private function check(array $case): array
    {
        $reader = $this->reader($case['reader'] ?? 'alpha');
        $this->actingAs($reader);

        $expect = $case['expect'];
        $failures = [];

        try {
            $result = app(ToolRegistry::class)->invoke(
                (string) $case['tool'],
                (array) ($case['arguments'] ?? []),
                $this->context($reader, $case),
            );
        } catch (ToolRefused $refused) {
            if (! isset($expect['refused'])) {
                return ['was refused — '.$refused->getMessage()];
            }

            if (! str_contains($refused->getMessage(), (string) $expect['refused'])) {
                return ["was refused, but not for '{$expect['refused']}' — ".$refused->getMessage()];
            }

            return [];
        }

        if (isset($expect['refused'])) {
            return ["should have been refused for '{$expect['refused']}' and was not"];
        }

        $payload = $result->payload();

        foreach ((array) ($expect['figures'] ?? []) as $metric => $value) {
            $actual = $payload['totals'][$metric]['value'] ?? null;

            if ($actual !== $value) {
                $failures[] = "{$metric} measured ".var_export($actual, true).', expected '.var_export($value, true);
            }
        }

        foreach ((array) ($expect['rows'] ?? []) as $index => $row) {
            foreach ($row as $key => $value) {
                $actual = $payload['rows'][$index]['group'][$key]
                    ?? $payload['rows'][$index]['metrics'][$key]['value']
                    ?? null;

                if ($actual !== $value) {
                    $failures[] = "row {$index} {$key} was ".var_export($actual, true).', expected '.var_export($value, true);
                }
            }
        }

        if (isset($expect['rowCount']) && count((array) ($payload['rows'] ?? [])) !== $expect['rowCount']) {
            $failures[] = 'returned '.count((array) ($payload['rows'] ?? [])).' rows, expected '.$expect['rowCount'];
        }

        foreach ((array) ($expect['state'] ?? []) as $metric => $state) {
            $actual = $payload['totals'][$metric]['state'] ?? null;

            if ($actual !== $state) {
                $failures[] = "{$metric} is '".var_export($actual, true)."', expected '{$state}'";
            }
        }

        foreach ((array) ($expect['meta'] ?? []) as $key => $value) {
            if (($payload[$key] ?? null) !== $value) {
                $failures[] = "payload.{$key} is ".var_export($payload[$key] ?? null, true).', expected '.var_export($value, true);
            }
        }

        foreach ((array) ($expect['period'] ?? []) as $key => $value) {
            if (($payload['period'][$key] ?? null) !== $value) {
                $failures[] = "period.{$key} is ".var_export($payload['period'][$key] ?? null, true)
                    .', expected '.var_export($value, true);
            }
        }

        // Under a comparison the engine replaces each total with a small record of the two
        // periods and the movement between them, so `figures` has nothing to read. This reads
        // one named part of that record, and unwraps it when the part is itself a metric.
        foreach ((array) ($expect['compare'] ?? []) as $metric => $parts) {
            foreach ((array) $parts as $key => $value) {
                $actual = $payload['totals'][$metric][$key] ?? null;

                if (is_array($actual) && array_key_exists('value', $actual)) {
                    $actual = $actual['value'];
                }

                if ($actual !== $value) {
                    $failures[] = "{$metric}.{$key} was ".var_export($actual, true)
                        .', expected '.var_export($value, true);
                }
            }
        }

        foreach ((array) ($expect['holds'] ?? []) as $needle) {
            if (! str_contains(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $needle)) {
                $failures[] = "does not mention '{$needle}'";
            }
        }

        foreach ((array) ($expect['absent'] ?? []) as $needle) {
            if (str_contains(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $needle)) {
                $failures[] = "leaks '{$needle}'";
            }
        }

        if (array_key_exists('measured', $expect) && $result->measured() !== $expect['measured']) {
            $failures[] = 'measured() is '.var_export($result->measured(), true)
                .', expected '.var_export($expect['measured'], true);
        }

        if (isset($expect['classification']) && $result->classification !== $expect['classification']) {
            $failures[] = "classification is '{$result->classification}', expected '{$expect['classification']}'";
        }

        return $failures;
    }

    /** @param  array<string, mixed>  $case */
    private function context(User $reader, array $case): ToolContext
    {
        return new ToolContext(
            $reader,
            app(CompanyContext::class)->resolve($reader),
            (string) $case['lang'],
            $case['currency'] ?? null,
        );
    }

    /**
     * The readers a case may run as, built once each.
     *
     * Named by what they can see rather than by a job title, because what a case is testing when
     * it names one is a permission boundary.
     */
    private function reader(string $key): User
    {
        return $this->readers[$key] ??= match ($key) {
            'owner' => $this->userWithEverything([$this->alpha->id, $this->beta->id]),
            'alpha' => $this->userWithEverything([$this->alpha->id]),
            'beta' => $this->userWithEverything([$this->beta->id]),
            'sales' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                [$this->alpha->id],
            ),
            'dashboard' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW],
                [$this->alpha->id],
            ),
            'reports' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
                    Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT],
                [$this->alpha->id],
            ),
            'nowhere' => $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], []),
            default => throw new \InvalidArgumentException("No corpus reader '{$key}'."),
        };
    }
}
