<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\StrategyTasks;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyTools;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\StrategyCompany;
use App\Models\StrategyIncident;
use App\Models\StrategyOfficerStep;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\StrategyRecords;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What the one assistant reads of the strategic center of a company, and what it is never told. */
final class WhatTheAdviserReadsTest extends TestCase
{
    use AsksTheAssistant;
    use RefreshDatabase;
    use StrategyWorld;

    private const ASK = '/api/v1/ai/conversations/ask';

    private User $asker;

    private User $narrow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->travelTo('2027-06-01 09:00:00');
        $books = array_map(static fn ($book): int => (int) $book->id, [$this->books['ours'], $this->books['gulf'], $this->books['riyadh']]);
        $see = [P::STRATEGY_VIEW, P::STRATEGY_USE_AI, P::AI_USE];
        $this->asker = $this->userWith(array_values(array_unique([...StrategyGround::mayRestOn(), ...$see, P::STRATEGY_PREPARE, P::REPORTS_VIEW_COMBINED])), $books);
        $this->narrow = $this->userWith($see, $books);

        DB::table('strategy_companies')->where('legal_entity_id', $this->ours->id)->delete();
        StrategyRecords::makeFor($this->ours, $this->owner);
        $this->turnFor($this->ours, true);

        $this->unattended($this->ours, function (): void {
            StrategyProfileVersion::make($this->ours, [
                Section::ACTIVITIES => [new Statement('activity:care', 'Personal care', Standing::OWNER_STATED)],
                Section::GOALS => [new Statement('goal:secret', 'Double the Velvet line', Standing::OWNER_STATED, needs: [P::STRATEGY_VIEW_FINANCE])],
            ], $this->owner);
            app(RivalBook::class)->name(app(CompanyKnowledge::class)->of($this->ours), ['name' => 'Karizma Rival', 'website' => 'https://karizma-rival.example'], $this->owner);
            StrategyIncident::query()->whateverItNeeds()->first()->forceFill(['state' => StrategyIncident::OPEN, 'needs' => [P::STRATEGY_VIEW_FINANCE], 'titled' => ['en' => 'Sales of Velvet Oud fell', 'ar' => 'تراجعت مبيعات عود']])->save();
        });
    }

    #[Test]
    public function every_tool_answers_in_both_languages_and_writes_nothing(): void
    {
        $wrote = [];
        DB::listen(static function (QueryExecuted $query) use (&$wrote): void {
            preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1 && $wrote[] = $query->sql;
        });

        foreach (['en', 'ar'] as $language) {
            foreach (StrategyTools::ALL as $class) {
                $key = app($class)->key();
                $told = $this->read($key, $this->asker, $this->ours, $language, match ($key) {
                    'strategy_find' => ['words' => 'Karizma'],
                    'strategy_draft' => ['draft' => 'opportunity', 'name' => 'Sell in Oman', 'because' => 'Buyers there ask for it.'],
                    default => [],
                });
                $said = json_encode($told->data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                self::assertStringNotContainsString('strategy_cso.', $said, $key);
                self::assertStringNotContainsString('something_did_not_answer":true', $said, $key);
                self::assertNotSame([], $told->data['rows'], $key.' read nothing of one of each');
                self::assertSame([(int) $this->ours->id], array_values(array_unique(array_column($told->sources, 'legal_entity_id'))), $key);
            }
        }

        self::assertSame([], $wrote);
    }

    #[Test]
    public function every_line_says_what_it_is_and_names_what_it_names(): void
    {
        $told = $this->read('strategy_competitors', $this->asker, $this->ours);
        // Both clients draw it as a mark, beside the name and not after the details.
        self::assertSame(['what' => 'dimension', 'kind' => 'mark'], array_slice(array_column($told->data['columns'], 'kind', 'key'), 0, 2));
        $rival = $told->data['rows'][0]['group'];

        self::assertSame(['Karizma Rival', trans('strategy_cso.kinds.'.Kinds::RECORDED)], [$rival['what'], $rival['kind']]);
        self::assertContains('Karizma Rival', array_column($told->entities, 'name'));
        self::assertContains('Rosalie Trading', array_column($told->entities, 'name'));
        self::assertContains('strategy_competitor', array_column($told->sources, 'kind'));
    }

    #[Test]
    public function what_a_reader_may_not_see_is_said_to_be_held_back_and_neither_told_nor_counted(): void
    {
        $full = $this->read('strategy_incidents', $this->asker, $this->ours);
        $less = $this->read('strategy_incidents', $this->narrow, $this->ours);
        $said = static fn (ToolResult $one): string => json_encode($one->payload(), JSON_THROW_ON_ERROR);

        self::assertStringContainsString('Velvet Oud', $said($full));
        self::assertStringNotContainsString('Velvet Oud', $said($less));
        self::assertTrue($less->data['something_is_held_back']);
        self::assertStringContainsString('held back', $less->note['en']);
        self::assertSame('0', $less->data['findings'][0]['count']);
        self::assertStringNotContainsString('Nothing is on record', $less->note['en']);

        $known = $this->read('strategy_profile', $this->narrow, $this->ours);
        self::assertStringContainsString('Personal care', $said($known));
        self::assertStringNotContainsString('Velvet', $said($known));
        self::assertTrue($known->data['something_is_held_back']);
    }

    #[Test]
    public function one_company_is_read_and_with_several_in_view_none_is_but_beside_each_other(): void
    {
        try {
            $this->read('strategy_overview', $this->asker, null);
            self::fail('it answered for several companies at once');
        } catch (ToolRefused $refused) {
            self::assertSame(ToolRefused::SEVERAL_ENTITIES, $refused->reason);
        }

        $beside = $this->read('strategy_portfolio', $this->asker, null);
        self::assertSame(['Gulf Harbour', 'Rosalie Trading'], collect($beside->data['rows'])->pluck('group.company')->unique()->sort()->values()->all());

        $this->turnFor($this->ours, false);
        $this->expectException(ToolRefused::class);
        $this->read('strategy_overview', $this->asker, $this->ours);
    }

    #[Test]
    public function a_draft_is_an_offer_with_the_words_it_would_send_and_no_figure_of_a_model(): void
    {
        $asked = ['draft' => 'opportunity', 'name' => 'Sell in Oman', 'because' => 'Buyers there ask for it.', 'type' => 'market'];
        $offer = $this->read('strategy_draft', $this->asker, $this->ours, 'en', $asked)->offers[0];

        self::assertTrue($offer['can_make']);
        $made = $this->actingAs($this->asker)->postJson('/api/v1'.$offer['path'], $offer['parameters']);
        $made->assertCreated();

        $plan = $this->read('strategy_draft', $this->asker, $this->ours, 'ar', ['draft' => 'plan', 'name' => 'خطة 2028', 'because' => 'النمو في 2028 يحتاج خطة.'])->offers[0];
        $this->actingAs($this->asker)->postJson('/api/v1'.$plan['path'], $plan['parameters'])->assertCreated();

        self::assertFalse($this->read('strategy_draft', $this->narrow, $this->ours, 'en', $asked)->offers[0]['can_make']);

        $this->expectException(ToolRefused::class);
        $this->read('strategy_draft', $this->asker, $this->ours, 'en', ['because' => 'It would bring 40 percent more.'] + $asked);
    }

    #[Test]
    public function a_question_on_strategy_goes_to_the_adviser_and_one_of_law_or_sales_does_not(): void
    {
        $context = new ToolContext($this->asker, $this->contextFor($this->asker), 'en');
        $to = static fn (string $question): string => app(TaskClassifier::class)->classify($question, $context)->agent->key;

        foreach (['Who are our competitors and what changed?', 'من هم منافسونا؟', 'Where does our strategic plan stand?', 'ما القرارات الاستراتيجية التي تنتظر؟', 'What is the state of the research budget?'] as $question) {
            self::assertSame(AgentRegistry::STRATEGY, $to($question), $question);
        }

        self::assertNotSame(AgentRegistry::STRATEGY, $to('How much did we sell last month?'));
        self::assertSame([], array_diff(array_keys(StrategyTasks::WORDS), StrategyTasks::ALL));

        // Somebody without the right to ask is answered by another, who has none of these tools.
        $without = $this->userWith([P::STRATEGY_VIEW, P::AI_USE], [(int) $this->books['ours']->id]);
        self::assertSame(AgentRegistry::FALLBACK, app(TaskClassifier::class)->classify('Who are our competitors?', new ToolContext($without, $this->contextFor($without), 'en'))->agent->key);
    }

    #[Test]
    public function an_answer_closes_with_the_right_it_rested_on_with_the_center_and_with_the_company(): void
    {
        $this->switchTheAssistantOn();
        $this->instance(Answers::class, $this->answererWith([$this->modelCalls('strategy_incidents', []), $this->modelSays('Sales of one product fell.')], app(ToolRegistry::class)));
        $told = $this->actingAs($this->asker)->postJson(self::ASK, ['question' => 'What did the guardians find?', 'context' => ['kind' => 'strategy_company', 'id' => (string) $this->ours->id]])->assertCreated()->json('data');

        self::assertSame(AgentRegistry::STRATEGY, $told['message']['answered_by']['agent']);
        $mine = fn (): array => $this->actingAs(User::query()->findOrFail($this->asker->id))->getJson('/api/v1/ai/conversations/'.$told['conversation']['id'])->assertOk()->json('data.messages.1');
        self::assertStringContainsString('fell', json_encode($mine(), JSON_THROW_ON_ERROR));

        $this->turnFor($this->ours, false);
        self::assertStringNotContainsString('Sales of one product', json_encode($mine(), JSON_THROW_ON_ERROR));
        $this->turnFor($this->ours, true);
        self::assertStringContainsString('fell', json_encode($mine(), JSON_THROW_ON_ERROR));

        $this->asker->permissionOverrides()->detach(Permission::query()->where('key', P::STRATEGY_VIEW_FINANCE)->value('id'));
        self::assertStringNotContainsString('Sales of one product', json_encode($mine(), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function the_adviser_says_first_how_it_stands_and_calls_carried_out_only_what_was_done(): void
    {
        $rows = fn (): array => array_column($this->read('strategy_adviser', $this->asker, $this->ours)->data['rows'], 'group');
        $line = static fn (array $rows, string $what): ?array => collect($rows)->firstWhere('what', $what);
        $this->unattended($this->ours, function (): void {
            $step = StrategyOfficerStep::query()->sole();

            foreach ([StrategyOfficerStep::FAILED, StrategyOfficerStep::WAITS_FOR_A_YES, StrategyOfficerStep::LEFT_OUT, StrategyOfficerStep::NOTHING] as $state) {
                $step->replicate()->forceFill(['slot' => $state, 'state' => $state])->save();
            }
        });

        $told = $rows();
        $duty = trans('strategy_cso.duties.drafts.name');
        $this->assertSame(trans('strategy_cso.tools.adviser_works'), $told[0]['says']);
        $this->assertSame(trans('strategy_cso.modes.alone'), $line($told, $duty)['says']);
        $this->assertArrayNotHasKey('kind', $line($told, $duty), 'The usual terms were approved by nobody.');
        $kinds = collect($told)->where('what', trans('strategy_cso.parts.guard_look'))->pluck('kind', 'says');
        $this->assertSame([trans('strategy_cso.steps.done')], $kinds->filter(static fn (?string $kind): bool => $kind === trans('strategy_cso.kinds.carried_out'))->keys()->all());
        $this->assertCount(5, $kinds);

        $stands = fn (array $as) => StrategyCompany::query()->withoutGlobalScopes()->where('legal_entity_id', $this->ours->id)->update($as);
        // On the clock of the company the pause ends with the beginning of the third of June.
        $stands(['is_paused' => true, 'paused_at' => now(), 'paused_until' => '2027-06-02 21:00:00']);
        $this->assertSame(trans('strategy_cso.tower.paused_until', ['day' => '2 June 2027']), $rows()[0]['says']);
        $stands(['is_stopped' => true, 'paused_until' => null]);
        $told = $rows();
        $this->assertSame([trans('strategy_cso.tower.stopped'), null], [$told[0]['says'], $line($told, $duty)]);
    }

    #[Test]
    public function no_figure_leaves_in_the_name_or_the_reason_of_a_draft_and_a_year_does(): void
    {
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [Section::OFFERS => [new Statement('offer:oud', ['name' => 'Oud 24', 'kind' => 'product'], Standing::OWNER_STATED)]], $this->owner));
        $isOffered = function (string $name, string $because): bool {
            try {
                return $this->read('strategy_draft', $this->asker, $this->ours, 'en', ['draft' => 'decision', 'name' => $name, 'because' => $because])->offers !== [];
            } catch (ToolRefused) {
                return false;
            }
        };

        foreach (['Invest 750,000 KWD in Egypt', 'Egypt for a 35% return', 'Open 2028 shops', 'مصر مقابل ٧٥٠ دينار', 'Two million for Egypt', 'Oud 24 for 30 dinars'] as $name) {
            $this->assertFalse($isOffered($name, 'It fits what we do.'), $name);
        }

        foreach (['It costs 2000 dinars a month and brings 1950 more.', 'It is paid back in 2027 days.', 'We could stop before 2028 KWD are spent.', 'It costs ۷۵۰ dinars.', 'It saves ten percent.', 'يوفر عشرين ألف دينار.'] as $because) {
            $this->assertFalse($isOffered('Egypt', $because), $because);
        }

        $this->assertTrue($isOffered('Sell Oud 24 in Egypt', 'Rivals open there in 2028, and nobody sells Oud 24 yet.'));
    }

    /** @param array<string, mixed> $arguments */
    private function read(string $tool, User $reader, ?LegalEntity $company, string $language = 'en', array $arguments = []): ToolResult
    {
        app()->setLocale($language);
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolve($reader, $company === null ? null : [(int) $company->id]);

        return app()->make(ToolRegistry::class)->invoke($tool, $arguments, new ToolContext($reader, app(CompanyContext::class), $language));
    }
}
