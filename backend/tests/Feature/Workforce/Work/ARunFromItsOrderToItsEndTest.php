<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\Library\Shelf;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\Ways\CostsSomething;
use App\Domain\Workforce\Skills\Ways\Way;
use App\Jobs\Workforce\CarryARun;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWork;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** The board, the runner, the desk of the skills and the ledger together: one skill that pays for a call, and the limits over it. */
final class ARunFromItsOrderToItsEndTest extends TestCase
{
    use InventedWork, PaysForTheWorkforce, SkillWorld {
        SkillWorld::openTheSkills as openTheRealSkills;
    }
    use RefreshDatabase;

    private PaysForACall $call;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-20 09:00:00');
        $this->call = new PaysForACall;
        $known = app(SkillCatalogue::class);
        foreach (['en' => 'An invented call', 'ar' => 'طلب مخترع'] as $language => $name) {
            __('workforce_skills.skills', [], $language);
            app('translator')->addLines(['workforce_skills.skills.invented_call' => ['name' => $name, 'purpose' => $name]], $language);
        }

        $mine = InventedShelf::with($this->call);
        $this->app->instance(SkillCatalogue::class, new class($known, $mine) implements SkillCatalogue
        {
            public function __construct(private readonly SkillCatalogue $known, private readonly Skill $mine) {}

            public function all(): array
            {
                return ['invented_call' => $this->mine] + $this->known->all();
            }

            public function get(string $key): ?Skill
            {
                return $key === 'invented_call' ? $this->mine : $this->known->get($key);
            }
        });
        $this->openTheRealSkills();
        $this->priced = $this->pricedModel('invented');
        $this->call->model = $this->priced;
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
    }

    #[Test]
    public function work_that_finds_no_room_today_waits_until_tomorrow_says_why_and_is_paid_once(): void
    {
        $this->budget($this->oursOffice, '50', ['day_money' => '1.05']);
        $this->paid($this->employeeFor($this->oursOffice, $this->employ($this->oursOffice)), '1');
        $order = $this->given();
        $this->work();

        // The call is worth ten cents and five are left of the day.
        $run = $this->lastRun($order);
        self::assertSame(['retry_scheduled', WorkforceRun::RETRY, 'office_limit', 0], [$this->stageOf($order)->value, $run->outcome, $run->why, $this->call->times]);
        self::assertSame('2027-03-20T21:00:00+00:00', $this->freshOrder($order)->retry_at?->utc()->toIso8601String(), 'The day of the office begins then.');

        $this->travelTo('2027-03-20 21:05:00');
        $this->work();
        $run = $this->lastRun($order);
        self::assertSame(['completed', 1, 1], [$this->stageOf($order)->value, $this->call->times, $run->attempt], (string) $run->why);
        self::assertSame(['0.010000'], AiSpend::query()->where('workforce_order_id', $order->id)->pluck('actual_cost')->all());
    }

    #[Test]
    public function without_a_budget_and_over_a_limit_of_its_own_it_ends_with_that_reason_and_nothing_is_paid(): void
    {
        $order = $this->given();
        $this->work();
        self::assertSame(['blocked', 'no_budget'], [$this->stageOf($order)->value, $this->lastRun($order)->why]);

        $this->budget($this->oursOffice, '50');

        foreach ([['tokens' => 1000, 'order_limit'], ['pages' => 2, 'out_of_pages']] as $limit) {
            $this->call->pages = isset($limit['pages']) ? 5 : 0;
            $order = $this->given(['limits' => array_diff_key($limit, [0 => 1])]);
            $this->work();
            self::assertSame(['blocked', $limit[0]], [$this->stageOf($order)->value, $this->lastRun($order)->why]);
        }

        self::assertSame([0, 0], [$this->call->times, AiSpend::query()->count()]);
    }

    #[Test]
    public function a_call_larger_than_the_skill_said_is_refused_by_the_ledger_with_the_limit_that_refused_it(): void
    {
        $this->budget($this->oursOffice, '50', ['run_money' => '0.15']);
        $this->call->tokens = 190_000;
        $order = $this->given();
        $this->work();

        self::assertSame(['blocked', 'run_limit'], [$this->stageOf($order)->value, $this->lastRun($order)->why]);
        self::assertSame(0, AiSpend::query()->count());
    }

    #[Test]
    public function what_breaks_each_time_ends_after_its_attempts_and_leaves_nothing_running(): void
    {
        $this->budget($this->oursOffice, '50');
        $this->call->breaks = true;
        $order = $this->given(['limits' => ['attempts' => 2]]);

        for ($day = 0; $day < 6; $day++) {
            $this->work();
            $this->travel(1)->days();
        }

        self::assertSame(['failed', 2, 2], [$this->stageOf($order)->value, $this->call->times, $this->pastTheDoors(static fn (): int => WorkforceRun::query()->where('order_id', $order->id)->count())]);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceRun::query()->where('order_id', $order->id)->where('state', '<>', WorkforceRun::ENDED)->count()));
    }

    #[Test]
    public function work_that_took_all_its_time_ends_and_says_so(): void
    {
        $this->budget($this->oursOffice, '50');
        $this->call->minutes = 20;
        $order = $this->given(['limits' => ['seconds' => 600, 'attempts' => 1]]);
        $this->work();

        self::assertSame(['blocked', 'out_of_time'], [$this->stageOf($order)->value, $this->lastRun($order)->why]);
        self::assertSame(1, $this->call->times);
    }

    #[Test]
    public function where_its_terms_name_no_model_the_work_stands_with_that_reason_and_is_not_tried_in_vain(): void
    {
        $this->budget($this->oursOffice, '50');
        $order = $this->given(model: ['policy' => 'none', 'allowed' => []]);
        $this->work();

        self::assertSame(['blocked', 'terms_name_no_model'], [$this->stageOf($order)->value, $this->lastRun($order)->why]);
        self::assertSame(0, $this->call->times);
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  array<string, mixed>  $model
     */
    private function given(array $says = [], array $model = ['policy' => 'balanced', 'allowed' => []]): WorkforceOrder
    {
        $for = $this->employ($this->oursOffice, ['skills' => [['key' => 'invented_call', 'version' => 1]], 'permissions' => [P::WORKFORCE_VIEW], 'model' => $model], state: WorkforceDeployment::ACTIVE);

        return $this->order($this->oursOffice, $for, $says + ['stage' => 'queued', 'skill_key' => 'invented_call', 'expects' => ['result' => 'What the call says']]);
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }

    private function freshOrder(WorkforceOrder $order): WorkforceOrder
    {
        return $this->pastTheDoors(static fn (): WorkforceOrder => WorkforceOrder::query()->findOrFail($order->id));
    }
}

/** Pays for one call of a model, as a skill that asks one does, and says before what it takes at most. */
final class PaysForACall implements CostsSomething, Way
{
    public ?AiModel $model = null;

    public int $times = 0;

    public int $tokens = 100_000;

    public int $pages = 0;

    public int $minutes = 0;

    public bool $breaks = false;

    public function atMost(): Amounts
    {
        return new Amounts('0.1', 'USD', tokens: 100_000, pages: $this->pages, calls: 1);
    }

    public function takes(): array
    {
        return [];
    }

    public function requires(): array
    {
        return [];
    }

    public function gives(): array
    {
        return ['figures' => ['invented'], 'tables' => []];
    }

    public function named(): string
    {
        return 'invented';
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $keeper = app(BudgetKeeper::class);
        $held = $keeper->reserve($this->model, $call->for->user, $this->tokens, 0, 'workforce');
        $this->times++;
        $keeper->settle($held, '0.01', $this->tokens, 0);
        $this->minutes === 0 || Carbon::setTestNow(now()->addMinutes($this->minutes));

        if ($this->breaks) {
            throw new \RuntimeException('Invented');
        }

        $reading->figure(new Figure('invented', ['en' => 'Invented', 'ar' => 'مخترع'], '12.5', '%', asOf: '2027-03-01'));

        return 1;
    }
}

/** Built as every skill of the library is. */
final class InventedShelf extends Shelf
{
    public static function skills(): array
    {
        return [];
    }

    public static function with(Way $way): Skill
    {
        return self::skill('invented_call', 'read_figures', ['finance'], [P::WORKFORCE_VIEW], [$way], cost: 'model');
    }
}
