<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\Charged;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Research\ClauseWriter;
use App\Domain\Ai\Research\RuleDrafter;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\Definitions\ReportCatalogueTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Documents\Contracts\ClauseAsked;
use App\Domain\Legal\Documents\Contracts\ClauseWorded;
use App\Domain\Legal\Packs\Research\DraftsRead;
use App\Domain\Legal\Packs\Research\PartOfALaw;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\AiSpend;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\TestCase;

/**
 * What one question costs, however many calls it takes and however it ends.
 *
 * The model of these tests charges 3 USD for a million tokens it reads and 15 for a million it writes,
 * and an answer is asked for with at most 3,000 tokens, so 0.045 USD of every hold is the answer. The
 * price of a call is what the scripted gateway says of it.
 */
final class WhatAQuestionMaySpendTest extends TestCase
{
    use AsksTheAssistant, RefreshDatabase;

    private Company $alpha;

    private User $reader;

    private Factory $paid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->alpha] = $this->seedCompanies();
        $this->switchTheAssistantOn();
        $this->reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_VIEW], [$this->alpha->id]);
        $this->actingAs($this->reader);
        config(['premier.ai.answer_max_tokens' => 3000]);
    }

    // ─── How it ends ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_answer_that_was_paid_for_and_cannot_be_read_counts_at_its_price(): void
    {
        $budget = $this->limit('1.000000');
        $broken = ['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'list_metrics', 'arguments' => '{"broken']],
        ]]]], 'usage' => ['prompt_tokens' => 9000, 'completion_tokens' => 600]];

        self::assertSame(AiFailure::MALFORMED_RESPONSE, $this->asked([[$broken, '0.040000']])->failure);

        $spend = AiSpend::query()->sole();
        self::assertSame([AiSpend::SETTLED, true, 9000, 600], [$spend->state, $spend->cost_known, $spend->prompt_tokens, $spend->completion_tokens]);
        self::assertSame('0.040000', $this->committed($budget));
    }

    #[Test]
    public function the_turns_before_a_failure_and_the_failed_one_count_together(): void
    {
        $budget = $this->limit('1.000000');

        // 0.040 for the first turn, and the second was turned away by a provider that was not there.
        $this->asked([[$this->looksUp(), '0.040000'], [['error' => ['message' => 'No healthy deployment available']], null, 429]]);
        self::assertSame('0.040000', $this->committed($budget));

        // The same, and the gateway stopped waiting for the second: its estimate stands beside the first.
        AiSpend::query()->delete();
        $this->asked([[$this->looksUp(), '0.040000'], [['error' => ['message' => 'Gateway timeout']], null, 504]]);
        self::assertGreaterThan(0.085, (float) $this->committed($budget));
        self::assertFalse(AiSpend::query()->sole()->cost_known);
        self::assertSame($this->committed($budget), app(BudgetKeeper::class)->standing($budget)['unmeasured']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function brokenConnections(): array
    {
        return [
            'stopped waiting for the answer' => ['cURL error 28: Operation timed out after 60001 milliseconds with 0 bytes received', AiSpend::SETTLED],
            'the connection was cut' => ['cURL error 56: Recv failure: Connection reset by peer', AiSpend::SETTLED],
            'an empty reply' => ['cURL error 52: Empty reply from server', AiSpend::SETTLED],
            'nobody listening' => ['cURL error 7: Failed to connect to 127.0.0.1 port 4000: Connection refused', AiSpend::RELEASED],
            'no connection in time' => ['cURL error 28: Connection timed out after 5001 milliseconds', AiSpend::RELEASED],
            'no such host' => ['cURL error 6: Could not resolve host: gateway', AiSpend::RELEASED],
        ];
    }

    #[Test]
    #[DataProvider('brokenConnections')]
    public function a_question_that_had_left_is_not_free_and_one_that_never_did_is(string $said, string $state): void
    {
        $budget = $this->limit('1.000000');
        $this->paid = new Factory;
        $this->paid->fake(static fn () => throw new ConnectionException($said));

        self::assertSame(AiFailure::UNREACHABLE, $this->answerer()->answer($this->reader, $this->scope(), 'Which metrics can you tell me about?')->failure);

        $spend = AiSpend::query()->sole();
        self::assertSame([$state, false], [$spend->state, $spend->cost_known]);
        self::assertSame($state === AiSpend::SETTLED ? $spend->estimated_cost : '0.000000', $this->committed($budget));
    }

    #[Test]
    public function a_specialist_that_asks_once_closes_its_hold_the_same_way(): void
    {
        $budget = $this->limit('1.000000');
        $this->paid = new Factory;
        $this->paid->fake(['*' => $this->paid->response(['choices' => []], 200, ['x-litellm-response-cost' => '0.012000'])]);
        $asked = new ClauseAsked('A service agreement', 'Notice', 'Thirty days in writing.', ['en']);

        (new ClauseWriter(new AiChat($this->paid), new Router, app(BudgetKeeper::class)))->word($asked, $this->reader);

        self::assertSame('0.012000', $this->committed($budget));
    }

    #[Test]
    public function a_clause_and_a_draft_from_a_law_are_asked_of_a_paid_model_only_under_a_limit(): void
    {
        $this->paid = new Factory;
        $this->paid->fake(['*' => $this->paid->response(['choices' => []], 200, ['x-litellm-response-cost' => '0.012000'])]);
        $with = [new AiChat($this->paid), new Router, app(BudgetKeeper::class)];
        $clause = fn (): ?string => (new ClauseWriter(...$with))->word(new ClauseAsked('A service agreement', 'Notice', 'Thirty days in writing.', ['en']), $this->reader)->problem;
        $draft = fn (): ?string => (new RuleDrafter(...$with))->from(new PartOfALaw('Somewhere', 'Tax', 'en', 'The rate is five percent.'), $this->reader, 'a law')->why;

        self::assertSame([ClauseWorded::NO_SPENDING_LIMIT, DraftsRead::AT_THE_LIMIT], [$clause(), $draft()]);
        $this->paid->assertNothingSent();

        $this->limit('1.000000');
        self::assertNotContains(ClauseWorded::NO_SPENDING_LIMIT, [$clause()]);
        self::assertNotContains(DraftsRead::AT_THE_LIMIT, [$draft()]);
        $this->paid->assertSentCount(2);
    }

    #[Test]
    public function whoever_takes_a_hold_closes_it_through_the_keeper_and_minds_the_ceiling(): void
    {
        $who = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code = (string) file_get_contents($file->getPathname());

            if (preg_match('/udgets?->reserve\(|eeper->reserve\(/', $code) !== 1) {
                continue;
            }

            $who[] = $file->getFilename();
            self::assertStringContainsString('->closeAfter(', $code, $file->getFilename());

            // The check of one model goes by no routing profile, which is where a ceiling stands.
            if ($file->getFilename() !== 'ModelVerifier.php') {
                self::assertStringContainsString('ceiling:', $code, $file->getFilename());
            }
        }

        self::assertGreaterThanOrEqual(7, count($who), implode(', ', $who));
    }

    #[Test]
    public function a_question_of_which_one_call_has_no_price_is_an_estimate_as_a_whole(): void
    {
        $budget = $this->limit('1.000000');

        $answer = $this->asked([[$this->looksUp(), '0.040000'], [$this->modelSays('There are several.'), null]]);

        self::assertSame([null, false], [$answer->cost, $answer->costKnown]);
        self::assertGreaterThan(0.085, (float) $this->committed($budget), '0.040 and at least 0.045 of the second');
    }

    // ─── How far it may go ────────────────────────────────────────────────────────────────

    #[Test]
    public function a_limit_holds_for_every_turn_of_a_question_together(): void
    {
        $budget = $this->limit('0.150000');
        $turn = [$this->modelCalls('list_metrics', []), '0.040000'];

        // Spent before a turn: 0, 0.04, 0.08 and 0.12. Each asks for 0.045 and what it reads, a tenth of
        // that at most. The fourth would need more than 0.165.
        $answer = $this->asked([$turn, $turn, $turn, $turn, [$this->modelSays('There are several.'), '0.040000']], new ToolRegistry([$this->aTableWithOneFigure()]));

        self::assertCount(3, $this->paid->recorded());
        self::assertSame('0.120000', $this->committed($budget));
        self::assertStringContainsString('budget is spent', (string) $answer->text);
        self::assertSame(1, AiSpend::query()->count(), 'one question is one line of the ledger');
    }

    #[Test]
    public function another_question_does_not_see_room_that_this_one_holds(): void
    {
        $this->limit('0.100000');
        $keeper = app(BudgetKeeper::class);
        $model = AiModel::query()->sole();

        // 0.045 each: two fit and the third does not.
        $first = $keeper->reserve($model, $this->reader, 0, 3000);
        $keeper->reserve($model, $this->reader, 0, 3000);
        $keeper->answered($first, new Charged('0.010000', 10, 10));

        // 0.010 spent, 0.045 held by the other and 0.045 for the next turn is all of it, to the last cent.
        $keeper->hold($first, $model, $this->reader, 0, 3000);
        self::assertSame('0.055000', $first->row->fresh()->estimated_cost);

        $keeper->answered($first, new Charged('0.010001', 10, 10));
        $this->expectExceptionMessage('already committed');
        $keeper->hold($first, $model, $this->reader, 0, 3000);
    }

    #[Test]
    public function what_was_read_before_the_money_ran_out_is_shown_with_the_reason(): void
    {
        $this->limit('0.080000');

        $answer = $this->asked([[$this->modelCalls('list_metrics', []), '0.040000']], new ToolRegistry([$this->aTableWithOneFigure()]));

        self::assertTrue($answer->wasAnswered());
        self::assertStringContainsString('budget is spent', $answer->text);
        self::assertStringContainsString('This is what was read', $answer->text);
        self::assertStringContainsString('417', json_encode($answer->blocks, JSON_THROW_ON_ERROR));
        self::assertSame('0.040000', $answer->cost);
    }

    #[Test]
    public function a_call_that_could_cost_more_than_one_request_may_is_not_made(): void
    {
        AiRoutingProfile::query()->update(['per_request_ceiling' => '0.044000']);

        $answer = $this->asked([[$this->modelSays('There are several.'), '0.001000']]);

        self::assertCount(0, $this->paid->recorded());
        self::assertSame(AiFailure::BUDGET_EXCEEDED, $answer->failure);
        self::assertSame(BudgetKeeper::MORE_THAN_ONE_MAY_COST, $answer->said, 'and it is not said that a budget is spent');
        self::assertSame(0, AiSpend::query()->count());
    }

    #[Test]
    public function the_ceiling_of_one_request_holds_for_its_later_turns_too(): void
    {
        AiRoutingProfile::query()->update(['per_request_ceiling' => '0.080000']);

        // 0.040 is spent, and 0.045 more is over 0.080. No budget is set at all.
        $answer = $this->asked([[$this->looksUp(), '0.040000'], [$this->modelSays('There are several.'), '0.040000']]);

        self::assertCount(1, $this->paid->recorded());
        self::assertSame(BudgetKeeper::MORE_THAN_ONE_MAY_COST, $answer->said);
        self::assertSame('0.040000', AiSpend::query()->sole()->actual_cost);
    }

    #[Test]
    public function a_model_that_is_too_dear_for_one_request_gives_way_to_one_that_is_not(): void
    {
        AiRoutingProfile::query()->update(['per_request_ceiling' => '0.020000']);
        $cheap = AiModel::query()->sole()->replicate()->fill(['gateway_name' => 'cheap-model', 'cost_input_per_million' => '0.3', 'cost_output_per_million' => '1.5']);
        $cheap->save();
        AiRoutingStep::query()->create(['ai_routing_profile_id' => AiRoutingProfile::query()->value('id'), 'ai_model_id' => $cheap->id, 'position' => 2]);

        $this->asked([[$this->modelSays('There are several.'), '0.001000']]);

        self::assertSame('cheap-model', json_decode($this->paid->recorded()[0][0]->body(), true)['model']);
    }

    #[Test]
    public function every_answer_is_asked_for_with_an_end(): void
    {
        AiModel::query()->update(['max_output_tokens' => 1200]);

        $this->asked([[$this->modelSays('There are several.'), '0.001000']]);

        self::assertSame(1200, json_decode($this->paid->recorded()[0][0]->body(), true)['max_tokens'], 'what the model can write, where that is less');
    }

    #[Test]
    public function a_question_whose_process_died_after_an_answer_keeps_what_that_cost(): void
    {
        $budget = $this->limit('1.000000');
        $keeper = app(BudgetKeeper::class);
        $model = AiModel::query()->sole();
        $answered = $keeper->reserve($model, $this->reader, 0, 3000);
        $keeper->answered($answered, new Charged('0.020000', 100, 100, 'call-1'));
        $keeper->reserve($model, $this->reader, 0, 3000);

        $this->travelTo(CarbonImmutable::now()->addMinutes(16));
        $keeper->reserve($model, $this->reader, 0, 0);

        self::assertSame('0.020000', $this->committed($budget));
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────────────────

    private function limit(string $usd): AiBudget
    {
        return AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => $usd, 'is_enabled' => true]);
    }

    private function committed(AiBudget $budget): string
    {
        return app(BudgetKeeper::class)->standing($budget)['committed'];
    }

    /** @return array<string, mixed> a turn that asks for a lookup and answers nothing */
    private function looksUp(): array
    {
        return $this->modelCalls('list_metrics', []) + ['usage' => ['prompt_tokens' => 9000, 'completion_tokens' => 600]];
    }

    /** @param list<array{0: array<string, mixed>, 1: ?string, 2?: int}> $replies the body, the price the gateway names and the status */
    private function asked(array $replies, ?ToolRegistry $tools = null): Answer
    {
        $this->paid = new Factory;
        $this->paid->fake(['127.0.0.1:4000/*' => $this->paid->sequence(array_map(
            fn (array $one) => $this->paid->response($one[0], $one[2] ?? 200, $one[1] === null ? [] : ['x-litellm-response-cost' => $one[1]]), $replies,
        ))]);

        return $this->answerer($tools)->answer($this->reader, $this->scope(), 'Which metrics can you tell me about?');
    }

    private function answerer(?ToolRegistry $tools = null): Answerer
    {
        return new Answerer(new Router, app(BudgetKeeper::class), new AiChat($this->paid), $tools ?? new ToolRegistry([new MetricCatalogueTool, new ReportCatalogueTool]), new TaskClassifier);
    }

    /** Under the name of a lookup every specialist may use. */
    private function aTableWithOneFigure(): AiTool
    {
        return new class implements AiTool
        {
            public function key(): string
            {
                return 'list_metrics';
            }

            public function purpose(): string
            {
                return 'Reads one figure.';
            }

            public function schema(): array
            {
                return ['type' => 'object', 'properties' => (object) [], 'required' => [], 'additionalProperties' => false];
            }

            public function ceiling(): string
            {
                return Classification::INTERNAL;
            }

            public function permission(): ?string
            {
                return null;
            }

            public function run(array $arguments, ToolContext $context): ToolResult
            {
                return new ToolResult(data: ['columns' => [['key' => 'orders', 'label' => 'Orders', 'label_ar' => 'الطلبات', 'kind' => 'metric']],
                    'rows' => [['metrics' => ['orders' => ['value' => '417', 'state' => 'ok']]], ['metrics' => ['orders' => ['value' => '26', 'state' => 'ok']]]],
                ]);
            }
        };
    }

    private function scope(): CompanyContext
    {
        return app(CompanyContext::class)->resolve($this->reader);
    }
}
