<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Spend\CeilingDesk;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\LegalEntity;
use App\Models\ResearchUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** Two processes that take from one budget at the same moment. */
final class TwoWorkersAtOnceTest extends TestCase
{
    use SpendsOnResearch;
    use StrategyWorld;
    use WorkersOfTheirOwn;

    /** How often each of them asks. */
    private const TIMES = 40;

    #[Test]
    public function two_workers_together_never_take_more_than_a_budget_or_a_ceiling_holds(): void
    {
        $this->openTheStrategy();
        $this->writingTakesAMoment((new ResearchUsage)->getTable(), (new AiSpend)->getTable());
        $this->budgetFor($this->ours, ['limits' => ['pages' => ['month' => 50]], 'month_money' => '7', 'paid_sources' => ['provider-one']]);
        $model = $this->paidModel();
        $ours = (string) $this->ours->id;

        // Pages of one company: fifty for eighty who ask.
        $came = $this->atOnce(self::class, [['pages', $ours, 'a'], ['pages', $ours, 'b']]);
        $this->assertSame(50, array_sum(array_column($came, 'got')));
        $this->assertGreaterThan(0, min(array_column($came, 'got')), 'one was done before the other began');
        $this->assertSame(50, $this->pagesOf($this->ours));

        // Money: a dollar each, seven in all.
        $came = $this->atOnce(self::class, [['money', $ours, 'c', (string) $model->id, (string) $this->owner->id], ['money', $ours, 'd', (string) $model->id, (string) $this->owner->id]]);
        $this->assertSame(7, array_sum(array_column($came, 'got')));
        $this->assertSame(7, AiSpend::query()->where('legal_entity_id', $this->ours->id)->where('state', AiSpend::RESERVED)->count());

        // One ceiling over two companies, each asking for itself: thirty for eighty, and no company waits for good.
        [$ceiling, $problems] = app(CeilingDesk::class)->set(null, [
            'name' => 'Both', 'reaches_all' => false, 'module' => null, 'provider' => null, 'month_usd' => null, 'month_pages' => 30, 'is_on' => true,
            'companies' => [(int) $this->twoBooks->id, (int) $this->ownBooks->id],
        ], $this->owner);
        $this->assertSame([], $problems);
        $came = $this->atOnce(self::class, [['pages', (string) $this->twoBooks->id, 'e'], ['pages', (string) $this->ownBooks->id, 'f']]);
        $this->assertSame(30, array_sum(array_column($came, 'got')));
        $this->assertSame(30, $this->pagesOf($this->twoBooks) + $this->pagesOf($this->ownBooks));
        // What one company took is on its own page and not on the other's.
        $this->assertSame([$came[0]['got'], $came[1]['got']], [$this->pagesOf($this->twoBooks), $this->pagesOf($this->ownBooks)]);
    }

    /** @return array{got: int} */
    public static function work(string $what, string $company, string $run, string $model = '', string $by = ''): array
    {
        return app(LegalEntityContext::class)->runOnly((int) $company, static function () use ($what, $company, $run, $model, $by): array {
            $errand = Errand::for(LegalEntity::query()->findOrFail((int) $company), ResearchModule::MARKETS, $run);
            $got = 0;

            for ($i = 0; $i < self::TIMES; $i++) {
                if ($what === 'pages') {
                    $got += app(ResearchAllowances::class)->open($errand)->take(Allowance::PAGES, 1) ? 1 : 0;

                    continue;
                }

                try {
                    app(BudgetKeeper::class)->reserve(AiModel::query()->with('provider')->findOrFail((int) $model), User::query()->findOrFail((int) $by), 1_000_000, 0, 'research', for: $errand);
                    $got++;
                } catch (AiGatewayException) {
                    // There is no room for it.
                }
            }

            return ['got' => $got];
        });
    }

    private function pagesOf(LegalEntity $company): int
    {
        return $this->unattended($company, static fn (): int => (int) ResearchUsage::query()->where('unit', Allowance::PAGES)->sum('amount'));
    }

    /** So that the other one is always in the middle of something while the first writes. The database is built again afterwards. */
    private function writingTakesAMoment(string ...$tables): void
    {
        DB::unprepared("create or replace function takes_a_moment() returns trigger language plpgsql as 'begin perform pg_sleep(0.01); return new; end'");

        foreach ($tables as $table) {
            DB::unprepared("create trigger takes_a_moment before insert or update on {$table} for each row execute function takes_a_moment()");
        }
    }
}
