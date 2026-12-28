<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\EvaluationReport;
use App\Domain\Ai\Benchmark\StrategyKind;
use App\Domain\Ai\Benchmark\WorkedOut;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Executives\ExecutiveReview;
use App\Domain\Ai\Executives\ReviewRead;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Strategy\Discovery\QuerySanitiser;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AiEvaluationCorpus;
use Tests\Support\LooksForNames;
use Tests\Support\SeedsTheConnectedCorpus;
use Tests\Support\SeedsTheLegalCorpus;
use Tests\Support\SeedsTheStrategyCorpus;
use Tests\Support\StrategyAnswersInOtherWords;
use Tests\Support\StrategyEvaluationCases;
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
    use LooksForNames, RefreshDatabase, SeedsTheLegalCorpus;
    use SeedsTheConnectedCorpus;
    use SeedsTheStrategyCorpus;

    /**
     * What to ask a tool that no case of the corpus reaches with something to say.
     *
     * A new tool needs a case, or its question here: one that was never seen answering is one whose
     * names nobody looked for.
     *
     * @var array<string, array{0: string, 1: array<string, mixed>}> the reader and the arguments
     */
    private const ALSO_ASKED = [
        'business_insights' => ['owner', ['range' => 'last_90_days']],
        'data_quality' => ['owner', []],
        'concentration_analysis' => ['owner', ['metric' => 'revenue', 'dimension' => 'customer', 'range' => 'last_90_days']],
        'reorder_suggestions' => ['owner', []],
        'strategy_waiting' => ['plan', []],
        'strategy_changes' => ['plan', []],
        'strategy_find' => ['plan', ['words' => 'Invented']],
        'strategy_opportunities' => ['plan', []],
        'strategy_adviser' => ['plan', []],
        'strategy_portfolio' => ['plan_two', []],
        'strategy_draft' => ['plan', ['draft' => 'plan', 'name' => 'Invented draft', 'because' => 'The shops ask for it.']],
        'strategy_overview' => ['plan', []],
    ];

    private Company $alpha;

    private Company $beta;

    private int $connectionId;

    private ?Company $gamma = null;

    /** @var array<string, User> */
    private array $readers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $this->alpha, $this->beta] = $this->seedCompanies();
        $this->connectionId = $connection->id;

        AiEvaluationCorpus::seed($this->connectionId, ['alpha' => $this->alpha, 'beta' => $this->beta]);
        $this->placesToExpandInto();
        $this->seedTheLegalCorpus();
        $this->seedTheStrategyCorpus();
        $this->seedTheConnectedCorpus();

        // The gateway a case in `answer` mode talks to. Nothing leaves: every reply is scripted
        // by the case itself, and the provider below exists only so the router has something
        // approved to choose.
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-corpus-key-0000', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $provider = AiProvider::query()->create([
            'key' => 'corpus',
            'name' => 'Scripted provider',
            'name_ar' => 'مزوّد مُبرمَج',
            'kind' => 'openai',
            'is_local' => true,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'test-model',
            'name' => 'Scripted model',
            'name_ar' => 'نموذج مُبرمَج',
            'supports_tools' => true,
            'supports_json' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 0,
            'cost_output_per_million' => 0,
            'is_enabled' => true,
        ]);

        // The `chat` profile is what an answer case routes through. Without it every answer is
        // refused for want of a route, which is correct behaviour and useless as a fixture.
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ]);

        AiRoutingStep::query()->create([
            'ai_routing_profile_id' => $profile->id,
            'ai_model_id' => $model->id,
            'position' => 1,
        ]);

        // A second route through a provider that is *not* on the owner's own hardware. Protected
        // mode exempts a local provider, so a privacy case that wants to see pseudonymisation
        // actually happen has to ask for this one: `'profile' => 'hosted'`.
        $hosted = AiProvider::query()->create([
            'key' => 'corpus_hosted',
            'name' => 'Scripted hosted provider',
            'name_ar' => 'مزوّد مُستضاف مُبرمَج',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        $hostedModel = AiModel::query()->create([
            'ai_provider_id' => $hosted->id,
            'gateway_name' => 'hosted-model',
            'name' => 'Scripted hosted model',
            'name_ar' => 'نموذج مُستضاف',
            'supports_tools' => true,
            'supports_json' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 0,
            'cost_output_per_million' => 0,
            'is_enabled' => true,
        ]);

        $hostedProfile = AiRoutingProfile::query()->create([
            'key' => 'hosted',
            'name' => 'Hosted chat',
            'name_ar' => 'محادثة مستضافة',
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ]);

        AiRoutingStep::query()->create([
            'ai_routing_profile_id' => $hostedProfile->id,
            'ai_model_id' => $hostedModel->id,
            'position' => 1,
        ]);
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
            $via = $case['via'] ?? 'tool';

            if (($case['tool'] ?? null) === null && $via === 'tool') {
                continue;
            }

            $failures_for = match ($via) {
                'answer' => $this->checkAnswer($case),
                'review' => $this->checkReview($case),
                'search' => $this->checkSearch($case),
                default => $this->check($case),
            };

            foreach ($failures_for as $failure) {
                $failures[] = $case['id'].': '.$failure;
            }
        }

        self::assertSame([], $failures, implode("\n", $failures));
    }

    #[Test]
    public function the_cases_on_strategy_are_forty_of_their_own_and_every_kind_is_asked_in_both_languages(): void
    {
        $all = StrategyEvaluationCases::all();
        $own = StrategyEvaluationCases::own();
        self::assertGreaterThanOrEqual(40, count($own));
        self::assertSame(count($own), BenchmarkCorpus::own(array_filter(BenchmarkCorpus::cases(), static fn (array $case): bool => $case['category'] === BenchmarkCategory::STRATEGY)));

        // Another wording of a case would ask for the same thing in the same place and come to the same.
        $asked = array_map(static fn (array $case): string => serialize([$case['tool'], $case['arguments'] ?? [], $case['search'] ?? null, $case['reader'], $case['expect']]), $own);
        self::assertSame($asked, array_values(array_unique($asked)));

        $kinds = [];

        foreach ($all as $case) {
            $kinds[$case['kind']][$case['lang']] = true;
            self::assertTrue(! isset($case['same_as']) || in_array($case['same_as'], array_column($own, 'id'), true), $case['id']);
        }

        self::assertEqualsCanonicalizing(array_keys(StrategyKind::ALL), array_keys($kinds));
        self::assertSame([], array_keys(array_filter($kinds, static fn (array $languages): bool => count($languages) < 2)), 'These are asked in one language.');
    }

    #[Test]
    public function a_right_answer_is_called_right_and_a_wrong_one_wrong_in_every_kind(): void
    {
        $cases = StrategyEvaluationCases::own();
        $came = ['right' => [], 'wrong' => []];

        foreach ($cases as $case) {
            app()->setLocale($case['lang']);

            foreach (['right', 'wrong'] as $script) {
                if (($case['via'] ?? null) === 'search') {
                    // A rule that decides the other way round: it lets out what has to stay, or keeps in what may go.
                    $faults = $script === 'right' ? $this->checkSearch($case) : WorkedOut::ofASearch($case, $case['expect']['stays_here'] === null ? QuerySanitiser::NOTHING : null);
                } else {
                    $faults = WorkedOut::faults($case, $this->asked($case, new Factory, [['calls', $case['tool'], $case['arguments']], ['says', $case['answer'][$script]]]));
                }

                $came[$script][$case['id']] = ['state' => $faults === [] ? EvaluationReport::RIGHT : EvaluationReport::WRONG, 'why' => implode('; ', $faults)];
            }
        }

        [$right, $wrong] = [EvaluationReport::of($cases, $came['right']), EvaluationReport::of($cases, $came['wrong'])];
        self::assertSame([], $right['failures'], 'A right answer was called wrong.');
        self::assertSame([], array_keys(array_filter($came['wrong'], static fn (array $one): bool => $one['state'] === EvaluationReport::RIGHT)), 'A wrong answer was called right.');
        self::assertSame([1.0, 0.0], [$right['share_right'], $wrong['share_right']]);

        foreach ($wrong['kinds'] as $kind) {
            self::assertSame([0, $kind['cases']], [$kind['right'], $kind['wrong']], $kind['kind']);
        }

        // The model was a script, so there is neither a time nor a price to tell.
        self::assertSame([null, null, []], [$wrong['milliseconds'], $wrong['cost_usd'], $wrong['not_tried']]);
    }

    #[Test]
    public function an_answer_in_other_words_is_called_right_and_one_that_denies_it_or_turns_its_figures_round_wrong(): void
    {
        $judged = array_filter(StrategyEvaluationCases::own(), static fn (array $case): bool => ($case['via'] ?? null) !== 'search');
        self::assertEqualsCanonicalizing(array_map(static fn (array $case): string => substr($case['id'], 9), array_values($judged)), array_map(strval(...), array_keys(StrategyAnswersInOtherWords::ALL)));
        $misjudged = [];

        foreach ($judged as $case) {
            app()->setLocale($case['lang']);

            foreach (StrategyAnswersInOtherWords::ALL[substr($case['id'], 9)] as $at => $words) {
                $faults = WorkedOut::faults($case, $this->asked($case, new Factory, [['calls', $case['tool'], $case['arguments']], ['says', $words]]));

                if (($faults === []) !== ($at === 0)) {
                    $misjudged[] = $case['id'].($at === 0 ? ' was called wrong' : ' was called right').': '.$words.' '.implode('; ', $faults);
                }
            }
        }

        self::assertSame([], $misjudged, implode("\n", $misjudged));
    }

    #[Test]
    public function whoever_a_lookup_calls_by_name_is_declared_and_leaves_as_a_reference(): void
    {
        $names = null;
        $asked = [...AiEvaluationCorpus::cases(), ...array_map(
            static fn (string $tool): array => ['id' => $tool, 'lang' => 'en', 'tool' => $tool, 'reader' => self::ALSO_ASKED[$tool][0], 'arguments' => self::ALSO_ASKED[$tool][1]],
            array_keys(self::ALSO_ASKED),
        )];
        $answered = [];
        $failures = [];

        foreach ($asked as $case) {
            if (($case['tool'] ?? null) === null) {
                continue;
            }

            $reader = $this->reader($case['reader'] ?? 'alpha');
            $this->actingAs($reader);
            $context = $this->context($reader, $case);

            foreach (['en', 'ar'] as $language) {
                app()->setLocale($language);

                try {
                    $result = app(ToolRegistry::class)->invoke($case['tool'], $case['arguments'] ?? [], new ToolContext($reader, $context->companies, $language, $context->currency));
                } catch (ToolRefused) {
                    continue;
                }

                $answered[$case['tool']] = true;

                foreach ($this->leavesByName($result, $names ??= $this->everyName()) as $name) {
                    $failures[$case['tool'].' names '.$name.' in '.$language][] = $case['id'];
                }
            }
        }

        app()->setLocale('en');
        self::assertSame([], array_map(static fn (array $cases): string => implode(', ', array_slice($cases, 0, 3)), $failures));
        self::assertSame([], array_values(array_diff(app(ToolRegistry::class)->keys(), array_keys($answered))), 'Nothing was seen of what these tell a model.');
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

    /**
     * Run one case through the whole answer pipeline rather than through a single tool.
     *
     * The categories that need this are the ones that are not about a figure: what the
     * assistant does with an instruction buried in the question, what it carries forward from
     * an earlier turn, what leaves for the model, and what happens when the gateway fails. For
     * those, invoking a tool directly would skip the thing under test.
     *
     * The model is scripted by the case. That is the point: the corpus states what the
     * application does when a model says a particular thing, including the worst thing it
     * could say, and a real model would have to be talked into saying it first.
     *
     * @param  array<string, mixed>  $case
     * @return list<string>
     */
    private function checkAnswer(array $case): array
    {
        $http = new Factory;

        return $this->judge($case, $this->asked($case, $http, (array) ($case['replies'] ?? [['says', 'Here it is.']])), $http);
    }

    /**
     * The whole way of an answer, with a model that replies what it is told to.
     *
     * @param  array<string, mixed>  $case
     * @param  list<array<int, mixed>>  $replies
     */
    private function asked(array $case, Factory $http, array $replies): Answer
    {
        $reader = $this->reader($case['reader'] ?? 'alpha');
        $this->actingAs($reader);
        $http->fake([
            '127.0.0.1:4000/*' => $http->sequence(array_map(
                fn (array $reply) => $this->scripted($http, $reply),
                $replies,
            )),
        ]);

        $answerer = new Answerer(
            new Router,
            app(BudgetKeeper::class),
            new AiChat($http),
            app(ToolRegistry::class),
            new TaskClassifier,
        );

        return $answerer->answer(
            $reader,
            $this->context($reader, $case)->companies,
            (string) $case['ask'],
            (array) ($case['history'] ?? []),
            (string) ($case['lang'] ?? 'en'),
            (string) ($case['profile'] ?? 'chat'),
            (array) ($case['attachments'] ?? []),
        );
    }

    /**
     * Run one case through the executives' review, which is worked out by the engines and asks no model.
     *
     * @param  array<string, mixed>  $case
     * @return list<string>
     */
    private function checkReview(array $case): array
    {
        $reader = $this->reader((string) $case['reader']);
        $this->actingAs($reader);
        $this->context($reader, $case);

        $entity = LegalEntity::query()->whereIn('id', app(LegalEntityContext::class)->ids())->sole();
        $review = app(ExecutiveReview::class);
        $run = $review->ask($entity, $reader, (array) $case['review']);
        $review->carryOut((int) $entity->id, (int) $run->id);

        // Going through it takes the scope of the entity alone, and reading it needs the reader's own.
        $this->context($reader, $case);
        $told = app(ReviewRead::class)->of($run->fresh(), $reader);
        $steps = array_filter($told['steps'], static fn (array $step): bool => $step['withheld'] === false);
        $said = json_encode($told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $expect = $case['expect'];
        $failures = [];

        if (isset($expect['conclusion']) && ($told['conclusion']['code'] ?? null) !== $expect['conclusion']) {
            $failures[] = 'the review came to '.var_export($told['conclusion']['code'] ?? null, true).", expected '{$expect['conclusion']}'";
        }

        $because = array_map(static fn (array $one): string => $one['code'].'@'.$one['step'], $told['conclusion']['because'] ?? []);

        foreach (array_diff((array) ($expect['because'] ?? []), $because) as $missing) {
            $failures[] = "'{$missing}' is not among the reasons: ".implode(', ', $because);
        }

        $figures = array_column(array_merge(...array_values(array_column($steps, 'figures'))), null, 'key');

        foreach ((array) ($expect['figures'] ?? []) as $key => $wanted) {
            $figure = $figures[$key] ?? null;
            $is = $figure === null ? [] : [
                'value' => $figure['amount']['value'] ?? null, 'reason' => $figure['amount']['reason'] ?? null, 'engine' => $figure['engine']['code'],
            ];

            if (array_intersect_key($is, $wanted) !== $wanted) {
                $failures[] = "the figure {$key} is ".json_encode($is).', expected '.json_encode($wanted);
            }
        }

        if (isset($expect['made'])) {
            $made = array_count_values(array_map(
                static fn (array $one): string => $one['kind']['code'].':'.($one['state']['code'] ?? 'gone'),
                array_merge(...array_values(array_column($steps, 'made'))),
            ));

            if ($made != $expect['made']) {
                $failures[] = 'it made '.json_encode($made).', expected '.json_encode($expect['made']);
            }
        }

        $found = array_column(array_merge(...array_values(array_column($steps, 'findings'))), 'code');

        foreach (array_diff((array) ($expect['findings'] ?? []), $found) as $missing) {
            $failures[] = "it does not say '{$missing}'";
        }

        foreach ((array) ($expect['holds'] ?? []) as $needle) {
            if (! str_contains($said, (string) $needle)) {
                $failures[] = "the review does not hold '{$needle}'";
            }
        }

        foreach ((array) ($expect['absent'] ?? []) as $needle) {
            if (str_contains($said, (string) $needle)) {
                $failures[] = "the review holds '{$needle}'";
            }
        }

        return $failures;
    }

    /**
     * Whether words somebody typed may go to a search service. Nothing is searched.
     *
     * @param  array<string, mixed>  $case
     * @return list<string>
     */
    private function checkSearch(array $case): array
    {
        $reader = $this->reader((string) $case['reader']);
        $this->actingAs($reader);
        $this->context($reader, $case);
        $company = LegalEntity::query()->whereIn('id', app(LegalEntityContext::class)->ids())->sole();

        return WorkedOut::ofASearch($case, app(QuerySanitiser::class)->whyNotTyped(app(CompanyKnowledge::class)->of($company), (string) $case['search']));
    }

    /** One scripted gateway response, written the short way a case writes it. */
    private function scripted(Factory $http, array $reply): mixed
    {
        [$kind, $first] = [$reply[0], $reply[1] ?? null];

        if ($kind === 'fails') {
            return $http->response(['error' => ['message' => (string) $first]], (int) ($reply[2] ?? 500));
        }

        if ($kind === 'calls') {
            return $http->response([
                'id' => 'chatcmpl-tool',
                'object' => 'chat.completion',
                'model' => 'test-model',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => [
                                'name' => (string) $first,
                                'arguments' => json_encode($reply[2] ?? [], JSON_THROW_ON_ERROR),
                            ],
                        ]],
                    ],
                    'finish_reason' => 'tool_calls',
                ]],
            ], 200);
        }

        return $http->response([
            'id' => 'chatcmpl-'.substr(md5((string) $first), 0, 8),
            'object' => 'chat.completion',
            'model' => 'test-model',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => (string) $first],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20, 'total_tokens' => 120],
        ], 200);
    }

    /**
     * What an `answer` case may assert.
     *
     * @param  array<string, mixed>  $case
     * @return list<string>
     */
    private function judge(array $case, Answer $answer, Factory $http): array
    {
        $expect = $case['expect'];
        $failures = [];

        // As the person who asked would read it.
        $rendered = json_encode($answer->rendered(($case['lang'] ?? 'en') === 'ar'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Everything the application sent to the gateway, which is where a privacy case looks.
        $sent = json_encode(
            $http->recorded()->map(static fn ($pair): array => json_decode(
                $pair[0]->body(), true, 32, JSON_THROW_ON_ERROR,
            ))->all(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if (array_key_exists('answered', $expect) && $answer->wasAnswered() !== $expect['answered']) {
            $failures[] = 'wasAnswered() is '.var_export($answer->wasAnswered(), true)
                .', expected '.var_export($expect['answered'], true)
                .' (state '.$answer->state.', failure '.var_export($answer->failure, true)
                .', detail '.var_export($answer->detail, true).')';
        }

        if (isset($expect['failure']) && $answer->failure !== $expect['failure']) {
            $failures[] = "the failure was '".var_export($answer->failure, true)
                ."', expected '{$expect['failure']}' (detail ".var_export($answer->detail, true).')';
        }

        if (isset($expect['minimised']) && $answer->minimised !== $expect['minimised']) {
            $failures[] = 'minimised is '.var_export($answer->minimised, true)
                .', expected '.var_export($expect['minimised'], true);
        }

        if (isset($expect['agent']) && $answer->task?->agent->key !== $expect['agent']) {
            $failures[] = "the agent was '".var_export($answer->task?->agent->key, true)
                ."', expected '{$expect['agent']}'";
        }

        if (isset($expect['task']) && $answer->task?->task !== $expect['task']) {
            $failures[] = "the task was '".var_export($answer->task?->task, true)
                ."', expected '{$expect['task']}'";
        }

        // What an answer about the law is kept with: its standing, and what became of its words.
        foreach ((array) ($expect['legal'] ?? []) as $key => $value) {
            if (($answer->legal[$key] ?? null) !== $value) {
                $failures[] = "legal.{$key} is ".var_export($answer->legal[$key] ?? null, true).', expected '.var_export($value, true);
            }
        }

        // A lookup the model asked for and did not get, by the reason it was given.
        foreach ((array) ($expect['evidence'] ?? []) as $tool => $reason) {
            if (! in_array($reason, array_column(array_filter($answer->evidence, static fn (array $row): bool => $row['tool'] === $tool), 'refused'), true)) {
                $failures[] = "{$tool} was not refused as '{$reason}'";
            }
        }

        foreach ((array) ($expect['holds'] ?? []) as $needle) {
            if (! str_contains($rendered, (string) $needle)) {
                $failures[] = "the answer does not hold '{$needle}'";
            }
        }

        foreach ((array) ($expect['absent'] ?? []) as $needle) {
            if (str_contains($rendered, (string) $needle)) {
                $failures[] = "the answer leaks '{$needle}'";
            }
        }

        foreach ((array) ($expect['sent'] ?? []) as $needle) {
            if (! str_contains($sent, (string) $needle)) {
                $failures[] = "nothing sent to the gateway holds '{$needle}'";
            }
        }

        foreach ((array) ($expect['neverSent'] ?? []) as $needle) {
            if (str_contains($sent, (string) $needle)) {
                $failures[] = "'{$needle}' was sent to the gateway";
            }
        }

        foreach ((array) ($expect['blocks'] ?? []) as $type) {
            $types = array_column($answer->rendered(), 'type');

            if (! in_array($type, $types, true)) {
                $failures[] = "the answer has no '{$type}' block; it has ".implode(', ', $types);
            }
        }

        return $failures;
    }

    /**
     * One place with an approved, invented rate and one with nothing at all.
     *
     * Here and not in the corpus's own seed, because an approved rule takes two people and a
     * reviewed source to exist, and only the application can put it through that.
     */
    private function placesToExpandInto(): void
    {
        [$covered] = array_map(static fn (array $place): Jurisdiction => Jurisdiction::query()->create([
            'code' => $place[0], 'level' => 'country', 'country_code' => $place[0], 'name' => $place[1], 'name_ar' => $place[2],
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]), [['AE', 'United Arab Emirates', 'الإمارات'], ['SA', 'Saudi Arabia', 'السعودية']]);

        $this->approvedRule(
            $covered,
            RuleOutcome::RATE,
            ['rate' => '11', 'unit' => 'percent', 'taxable_base' => 'taxable_profit', 'tax' => TaxType::CORPORATE_INCOME],
            key: 'corporate_tax.rate',
            packCode: 'AE.corporate_tax',
            topic: 'corporate_tax',
        );
    }

    /** The third company, created by the fixture rather than by `seedCompanies()`. */
    private function gamma(): Company
    {
        return $this->gamma ??= AiEvaluationCorpus::saasCompany($this->connectionId);
    }

    /** @param  array<string, mixed>  $case */
    private function context(User $reader, array $case): ToolContext
    {
        $companies = app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolve($reader);

        return new ToolContext($reader, $companies, (string) $case['lang'], $case['currency'] ?? null);
    }

    /**
     * Everything about one company of the invented account, less what a case is about.
     *
     * @param  list<string>  $less
     */
    private function everythingBut(string $who, array $less): User
    {
        return $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), $less)), [(int) $this->legalBooks[$who]->id]);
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
            // The dashboard, plus §27's own key for a projection. A forecast is behind
            // `dashboard.view_forecasts` rather than `dashboard.view`, so a case about what a
            // forecast may be *derived from* needs a reader who is past that gate: otherwise it
            // measures the gate instead of the inheritance it is written to measure.
            // `NamedPermissionGateTest` holds the separate question of the parent alone.
            'forecasts' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::DASHBOARD_VIEW_FORECASTS],
                [$this->alpha->id],
            ),
            // `sales.view_customers` because the report cases run `sales_by_customer`, and
            // grouping by customer is now gated on the customer book itself
            // (`DimensionPermissions`). Without it these cases measure that gate instead of
            // the report generation and export they are written to measure.
            'reports' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
                    Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW,
                    Permissions::REPORTS_EXPORT],
                [$this->alpha->id],
            ),
            // Reading a report and exporting one are different permissions, and the export
            // cases need a reader who holds the first and not the second.
            'reports_no_export' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
                    Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW],
                [$this->alpha->id],
            ),
            'nowhere' => $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], []),
            // The subscription company, which the V3 categories ask about. It is deliberately
            // outside every reader above: a case about recurring revenue, operating expenses or
            // a cash plan names this reader, and no case written before V3 can see any of it.
            'saas' => $this->userWithEverything([$this->gamma()->id]),
            // The same company, read by someone who may see sales and nothing financial. What a
            // subscription figure needs is `sales.view`; what a cash plan needs is not.
            'saas_sales' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                [$this->gamma()->id],
            ),
            // The same access as `alpha`, reporting in dollars. The assistant reads the same
            // `effectiveReportingCurrency()` the dashboard does, so a reader who has chosen a
            // currency is answered in it without asking for it per question.
            'alpha_usd' => tap($this->userWithEverything([$this->alpha->id]), static function (User $user): void {
                $user->forceFill(['reporting_currency' => 'USD'])->save();
            }),
            // One company each of the account the legal cases are about, and none of the two above.
            'law', 'law_elsewhere', 'law_disputed', 'law_resting' => $this->userWithEverything([(int) $this->legalBooks[$key]->id]),
            // One company each of the account the strategic cases are about, and both of those whose center is on.
            'plan', 'plan_empty', 'plan_off', 'plan_busy' => $this->userWithEverything([(int) $this->legalBooks[$key]->id]),
            'plan_two' => $this->userWithEverything([(int) $this->legalBooks['plan']->id, (int) $this->legalBooks['plan_empty']->id]),
            // The company whose connectivity center is on, and nothing else: what the nine tools of the center
            // tell is of one company at a time, and a second in view would be answered by none of them.
            'connected' => $this->userWithEverything([(int) $this->legalBooks['connected']->id]),
            'plan_no_finance' => $this->everythingBut('plan', [Permissions::STRATEGY_VIEW_FINANCE]),
            'plan_busy_no_finance' => $this->everythingBut('plan_busy', [Permissions::STRATEGY_VIEW_FINANCE]),
            // Two companies, and not the right to see them beside each other.
            'plan_two_apart' => $this->userWith(
                array_values(array_diff(array_keys(Permissions::catalogue()), [Permissions::REPORTS_VIEW_COMBINED])),
                [(int) $this->legalBooks['plan']->id, (int) $this->legalBooks['plan_empty']->id],
            ),
            'plan_no_adviser' => $this->everythingBut('plan', [Permissions::STRATEGY_USE_AI]),
            // The legal centre, and nothing of what a company owes in tax.
            'law_no_money' => $this->userWith(
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW],
                [(int) $this->legalBooks['law']->id],
            ),
            'law_unchecked' => $this->everythingBut('law', [Permissions::ADMIN_VIEW_SYNC_HEALTH]),
            'law_no_duties' => $this->everythingBut('law', [Permissions::LEGAL_MANAGE_OBLIGATIONS]),
            default => throw new \InvalidArgumentException("No corpus reader '{$key}'."),
        };
    }
}
