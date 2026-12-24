<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Officer\Terms;
use App\Models\LegalEntity;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOfficerStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;

/** The strategic center with pieces of work that a test makes itself, so that it knows what each of them says. */
trait OfficerWorld
{
    use StrategyWorld;

    private Container $parts;

    private User $second;

    /** @var list<string> */
    private array $worked = [];

    private function openTheOfficer(): void
    {
        $this->parts = new Container;
        $this->app->when(Turns::class)->needs(ContainerContract::class)->give(fn (): Container => $this->parts);
        $this->openTheStrategy([P::STRATEGY_PREPARE, P::STRATEGY_ADMINISTER]);
        $this->second = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER, P::STRATEGY_PREPARE], array_map(static fn ($book): int => $book->id, [$this->books['ours'], $this->books['gulf'], $this->books['riyadh']])), $this->ownBooks, $this->planned);
        $this->travelTo('2027-06-01 09:00:00');
        // The others only make noise here.
        foreach ([$this->twoBooks, $this->ownBooks, $this->planned, $this->theirs] as $company) {
            $this->turnFor($company, false);
        }
    }

    /** A piece of work, called as one the officer knows, that does what the test says. */
    private function piece(string $name, ?Closure $does = null, string|Closure|null $slot = null, string $queue = 'strategy'): void
    {
        $does ??= static fn (): TurnTold => new TurnTold(TurnTold::DONE);
        $piece = new class($name, function (Turn $turn) use ($name, $does): TurnTold {
            $this->worked[] = $name;

            return $does($turn);
        }, $slot, $queue) implements TakesATurn {

            public function __construct(private string $name, private Closure $does, private string|Closure|null $slot, private string $queue) {}

            public function name(): string
            {
                return $this->name;
            }

            public function queue(): string
            {
                return $this->queue;
            }

            public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
            {
                return $this->slot instanceof Closure ? ($this->slot)($now) : ($this->slot ?? $now->toDateString());
            }

            public function take(Turn $turn): TurnTold
            {
                return ($this->does)($turn);
            }
        };
        $this->parts->instance($name, $piece);
        $this->parts->tag($name, TakesATurn::class);
    }

    private function tick(): void
    {
        $this->artisan('premier:strategy-turns')->assertSuccessful();
    }

    /** @return array<string, string> state of each piece of our company, by its name */
    private function states(): array
    {
        return $this->unattended($this->ours, static fn (): array => StrategyOfficerStep::query()->orderBy('id')->get()->mapWithKeys(static fn (StrategyOfficerStep $one): array => [$one->part => $one->state])->all());
    }

    /** @param  array<string, mixed>  $changes */
    private function terms(array $changes = []): array
    {
        $terms = Terms::usual()->toKept();

        return [...$terms, ...$changes, 'duties' => [...$terms['duties'], ...$changes['duties'] ?? []], 'limits' => [...$terms['limits'], ...$changes['limits'] ?? []]];
    }

    /** A mandate the first person asked for and the second one approved, through the addresses. */
    private function mandate(array $changes = [], array $with = []): StrategyOfficerMandate
    {
        $asked = $this->callAs($this->insider, 'POST', $this->officer('mandates'), [...$this->terms($changes), 'responsible_id' => $this->insider->id, 'because' => 'We agreed on it.', ...$with])->assertCreated()->json('data');
        $this->callAs($this->second, 'POST', $this->officer('mandates/'.$asked['id'].'/approve'), ['digest' => $asked['approval']['digest']])->assertOk();

        return $this->unattended($this->ours, static fn (): StrategyOfficerMandate => StrategyOfficerMandate::query()->findOrFail($asked['id']));
    }

    private function officer(string $path = ''): string
    {
        return '/api/v1/strategy/companies/'.$this->ours->id.'/officer'.($path === '' ? '' : '/'.$path);
    }
}
