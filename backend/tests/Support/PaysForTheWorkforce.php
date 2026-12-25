<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Budget\Reservation;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Costs\BudgetDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSpend;
use App\Models\User;
use App\Models\WorkforceBudget;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Throwable;

/** Money for the invented offices: a priced provider that is never called, budgets, and work that is charged to them. */
trait PaysForTheWorkforce
{
    use SignsInAfresh;
    use WorkforceWorld;

    private AiModel $priced;

    private function openTheBooksOfCost(): void
    {
        $this->openTheOffices([P::WORKFORCE_VIEW_COSTS, P::WORKFORCE_MANAGE_BUDGETS]);
        $this->priced = $this->pricedModel('invented');
    }

    /** One US dollar for a million tokens in, two for a million out. */
    private function pricedModel(string $key, string $in = '1.0000', string $out = '2.0000', bool $isLocal = false): AiModel
    {
        $provider = AiProvider::query()->create(['key' => $key, 'name' => 'Invented provider', 'name_ar' => 'مزوّد مخترع', 'kind' => 'openai', 'max_classification' => Classification::INTERNAL, 'is_enabled' => true, 'is_local' => $isLocal]);

        return AiModel::query()->create(['ai_provider_id' => $provider->id, 'gateway_name' => $key.'-model', 'name' => 'Invented model', 'name_ar' => 'نموذج مخترع', 'generation_ok' => true, 'generation_at' => now(),
            'cost_input_per_million' => $in, 'cost_output_per_million' => $out, 'is_enabled' => true])->refresh();
    }

    /** @param  array<string, mixed>  $says */
    private function budget(WorkforceOffice $office, string $month, array $says = []): WorkforceBudget
    {
        [$budget, $problems] = $this->inOffice($office, $this->owner, fn (): array => app(BudgetDesk::class)->ask($office, $says + [
            'scope' => 'office', 'currency' => 'USD', 'month_money' => $month, 'day_money' => null, 'run_money' => null, 'paid_sources' => ['invented'],
            'limits' => [], 'when_near' => 'go_on', 'until' => null, 'because' => 'Invented reason',
        ], $this->owner, true));
        self::assertSame([], $problems);

        return $budget;
    }

    private function employeeFor(WorkforceOffice $office, ?WorkforceDeployment $who, ?WorkforceOrder $order = null, ?User $person = null): ActingFor
    {
        $person ??= $this->insider;

        return $this->pastTheDoors(static fn (): ActingFor => $who === null ? ActingFor::person($person, $office, $order) : ActingFor::employee($who, $person, $office, $person->permissionKeys(), $order));
    }

    private function atWork(ActingFor $acting, Closure $work): mixed
    {
        return app(OfficeContext::class)->as($acting, $work);
    }

    /** A call to the priced model is held. A thousand tokens in are a tenth of a cent. */
    private function held(ActingFor $acting, int $tokens = 1_000_000, ?AiModel $model = null): Reservation
    {
        return $this->atWork($acting, fn (): Reservation => app(BudgetKeeper::class)->reserve($model ?? $this->priced, $acting->user, $tokens, 0, 'workforce'));
    }

    /** The same, and it was charged for. */
    private function paid(ActingFor $acting, string $cost, int $tokens = 1_000_000, ?AiModel $model = null): AiSpend
    {
        return app(BudgetKeeper::class)->settle($this->held($acting, $tokens, $model), $cost, $tokens, 0, 'call-invented');
    }

    /** @return string what a person is told of the refusal */
    private function refused(Closure $work): string
    {
        $before = AiSpend::query()->count();

        try {
            $work();
        } catch (AiGatewayException $refused) {
            // What is refused is not paid for and leaves nothing in the ledger.
            self::assertSame($before, AiSpend::query()->count());

            return $refused->describe()['en'];
        } catch (Throwable $other) {
            self::fail($other::class.': '.$other->getMessage());
        }

        self::fail('It was let through.');
    }
}
