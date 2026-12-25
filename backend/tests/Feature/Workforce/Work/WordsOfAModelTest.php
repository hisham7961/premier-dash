<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\RunCarrier;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryARun;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\AiSpend;
use App\Models\WorkforcePaidAnswer;
use App\Models\WorkforceRunStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\EvaluatesModels;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\SpendsOnResearch;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What a model is given of a result, where it may read masked names only, and what the step says where it is given nothing. */
final class WordsOfAModelTest extends TestCase
{
    use AsksTheAssistant;
    use EvaluatesModels;
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use SpendsOnResearch;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_ASSIGN]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
        $this->switchTheAssistantOn();

        foreach ([$this->ours, $this->twoBooks] as $company) {
            $this->budgetFor($company, ['paid_sources' => ['scripted', 'cheap']]);
        }

        foreach ([P::AI_USE, P::WORKFORCE_USE_AI] as $one) {
            $this->insider->permissionOverrides()->syncWithoutDetaching([DB::table('permissions')->where('key', $one)->value('id') => ['granted' => true]]);
        }

        $this->answererWith(array_map($this->modelSays(...), array_fill(0, 3, 'Both stand well.')), app(ToolRegistry::class));
        $this->instance(AiChat::class, new AiChat($this->gateway));
    }

    #[Test]
    public function no_company_of_the_office_and_nobody_a_finding_names_leaves_in_clear(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted']]);
        [$one, $two] = [(string) $this->ours->displayName('en'), (string) $this->twoBooks->displayName('en')];
        $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales($one, '10.000'), self::sales($two, '20.000')], findings: [
            ['key' => 'late', 'words' => ['en' => 'Invented Customer owes the most.', 'ar' => 'Invented Customer'], 'severity' => 'urgent', 'rests_on' => []],
        ]));
        self::assertSame('done', $step->state, (string) $step->why);

        $sent = (string) json_encode($this->sentToTheModel(), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Net sales', $sent);

        foreach ([$one, $two, 'Invented Customer'] as $name) {
            self::assertStringNotContainsString($name, $sent);
        }
    }

    #[Test]
    public function where_only_names_could_be_told_no_model_is_asked_and_the_step_says_so(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted']]);
        $step = $this->words(new SkillResult(SkillResult::DONE, findings: [['key' => 'late', 'words' => ['en' => 'Invented Customer owes the most.', 'ar' => 'Invented Customer'], 'severity' => 'urgent', 'rests_on' => []]]));
        self::assertSame(['skipped', 'its_names_may_not_leave', 0], [$step->state, $step->why, count($this->sentToTheModel())]);
    }

    #[Test]
    public function without_a_budget_the_step_names_the_budget(): void
    {
        $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales('Any', '10.000')]));
        self::assertSame(['skipped', 'budget', 0], [$step->state, $step->why, count($this->sentToTheModel())]);
    }

    #[Test]
    public function the_words_are_asked_of_the_cheaper_model_that_was_shown_to_be_good_enough(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted', 'cheap']]);
        [$first, $cheap] = [AiModel::query()->sole(), $this->model('cheap')];
        $cheap->provider->forceFill(['approved_at' => now()])->save();
        $cheap->forceFill(['supports_tools' => true, 'supports_json' => true])->save();
        AiRoutingProfile::query()->where('key', 'chat')->sole()->steps()->create(['ai_model_id' => $cheap->id, 'position' => 2]);
        $asked = function (array $allowed = []): string {
            $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales('Any', '10.000')]), $allowed);
            self::assertSame('done', $step->state, (string) $step->why);

            return (string) last($this->sentToTheModel())['model'];
        };

        self::assertSame('test-model', $asked(), 'Nobody evaluated the cheaper one');
        $this->evaluated($first, 'reporting', right: 36, of: 40, cost: 9000);
        $this->evaluated($cheap, 'reporting', right: 36, of: 40, cost: 1000);
        self::assertSame('cheap-model', $asked());
        // What the version of the employee does not name is not taken, however cheap.
        self::assertSame('test-model', $asked(['test-model']));
    }

    private static function sales(string $of, string $value): Figure
    {
        return new Figure('net_sales@'.$of, ['en' => 'Net sales, '.$of, 'ar' => 'صافي المبيعات، '.$of], $value, 'money', 'KWD', 'before_tax', '2027-07-04', 'odoo');
    }

    /** @param  list<string>  $allowed */
    #[Test]
    public function a_worker_that_dies_after_the_model_was_paid_is_followed_by_one_that_does_not_pay_again(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted']]);
        $this->skillsDo(['sales' => new SkillResult(SkillResult::DONE, figures: [self::sales('Net sales', '10.000')])]);
        $order = $this->queued($this->groupOffice, terms: ['model' => ['policy' => 'balanced', 'allowed' => []]], order: ['expects' => ['result' => 'What was earned', 'words' => true, 'language' => 'en']]);
        $this->artisan('premier:workforce-turns');
        WorkforceRunStep::saved(static function (WorkforceRunStep $step): void {
            if ($step->kind === 'words' && $step->state === WorkforceRunStep::DONE && $step->tries === 1) {
                throw new DiedAfterPaying;
            }
        });

        try {
            $mine = app(RunTurns::class)->claim();
            app(RunCarrier::class)->carry($mine['run'], $mine['lease']);
            self::fail('Nothing was cut off: '.json_encode($this->lastRun($order)->steps->map->only(['kind', 'state', 'why'])->all()));
        } catch (DiedAfterPaying) {
            $kept = $this->pastTheDoors(static fn (): int => WorkforcePaidAnswer::query()->count());
            self::assertSame([1, 1], [count($this->sentToTheModel()), $kept]);
        } finally {
            WorkforceRunStep::flushEventListeners();
        }

        $this->travel(4)->minutes();
        $this->aWorkerComes();

        $step = $this->lastRun($order)->steps->firstWhere('kind', 'words');
        self::assertSame(['done', 2, 'Both stand well.'], [$step->state, $step->tries, $step->result['words']['text'] ?? null], (string) $step->why);
        self::assertCount(1, $this->sentToTheModel(), 'The model is not asked a second time.');
        self::assertSame(1, AiSpend::query()->where('workforce_run_id', $step->run_id)->count(), 'And it is on the ledger once.');
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforcePaidAnswer::query()->count()), 'With the step written down nothing of it is kept beside it.');
    }

    #[Test]
    public function a_model_that_is_down_is_followed_by_the_next_its_terms_name_and_by_no_other(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted', 'cheap']]);
        $next = $this->model('cheap');
        $next->provider->forceFill(['approved_at' => now()])->save();
        $next->forceFill(['supports_tools' => true, 'supports_json' => true])->save();
        AiRoutingProfile::query()->where('key', 'chat')->sole()->steps()->create(['ai_model_id' => $next->id, 'position' => 2]);
        $isDown = function (): void {
            $this->gateway = new Factory;
            $this->gateway->fake(['127.0.0.1:4000/*' => fn (Request $request) => $request['model'] === 'test-model' ? $this->gateway->response(['error' => ['message' => 'invented']], 503) : $this->gateway->response($this->modelSays('Both stand well.'))]);
            $this->instance(AiChat::class, new AiChat($this->gateway));
        };
        $sales = new SkillResult(SkillResult::DONE, figures: [self::sales('Any', '10.000')]);

        $isDown();
        $step = $this->words($sales);
        self::assertSame(['done', 'test-model', 'cheap-model'], [$step->state, ...array_values(array_unique(array_column($this->sentToTheModel(), 'model')))], (string) $step->why);

        $isDown();
        $step = $this->words($sales, ['test-model']);
        self::assertSame(['skipped', ['test-model']], [$step->state, array_values(array_unique(array_column($this->sentToTheModel(), 'model')))], 'The one its terms do not name is not asked instead.');
        self::assertSame('completed', $this->pastTheDoors(static fn (): ?string => $step->run()->withoutGlobalScopes()->value('outcome')), 'The figures stand without the words.');
    }

    private function words(SkillResult $result, array $allowed = []): WorkforceRunStep
    {
        $this->skillsDo(['sales' => $result]);
        $order = $this->queued($this->groupOffice, terms: ['model' => ['policy' => 'balanced', 'allowed' => $allowed]], order: ['expects' => ['result' => 'What was earned', 'words' => true, 'language' => 'en']]);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();

        return $this->lastRun($order)->steps->firstWhere('kind', 'words');
    }
}

final class DiedAfterPaying extends \RuntimeException {}
