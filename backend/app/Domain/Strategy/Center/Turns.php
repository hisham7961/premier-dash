<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Support\WorkTurns;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\SyncRun;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use LogicException;
use Throwable;

/**
 * The unattended work of the center, one company at a time: what is due, and taking it.
 *
 * Work of one company runs as nobody and inside that company alone, so it can reach no other whatever a part
 * asks for. A slot is taken once, by one worker, and what came of it is kept in `work_turns`.
 */
final readonly class Turns
{
    /** A part stops by itself after this long. Its worker is given more, so that it can say how far it came. */
    public const MINUTES = 10;

    /** The mirror is read every few minutes, and what follows from it is worked out no more often than this. */
    private const SYNC_HEARD_EVERY_MINUTES = 60;

    private const HEARD_OF_SYNC = 'strategy.core.sync';

    public function __construct(
        private Container $parts,
        private StrategySwitch $switch,
        private WorkTurns $turns,
        private LegalEntityContext $entities,
        private CompanyContext $companies,
        private EntityClock $clock,
        private Changes $changes,
    ) {}

    /**
     * Every company work is done for now.
     *
     * @return list<LegalEntity>
     */
    public function companies(): array
    {
        if (! $this->switch->isOn()) {
            return [];
        }

        return $this->entities->runUnscoped(static fn (): array => StrategyCompany::query()->with('legalEntity')
            ->where('is_on', true)->where('is_paused', false)->orderBy('legal_entity_id')->get()
            ->map(static fn (StrategyCompany $one): ?LegalEntity => $one->legalEntity)->filter()->values()->all());
    }

    /**
     * What is due for a company on its own clock and nobody has finished. A part that cannot say keeps no other
     * from its turn.
     *
     * @return list<array{part: TakesATurn, slot: string}>
     */
    public function due(LegalEntity $company): array
    {
        return $this->inside($company, function () use ($company): array {
            $now = CarbonImmutable::now($this->clock->zoneOf($company)['zone']);
            $due = [];

            foreach ($this->parts->tagged(TakesATurn::class) as $part) {
                try {
                    $slot = $part->dueSlot($company, $now);
                } catch (Throwable $e) {
                    report($e);

                    continue;
                }

                if ($slot !== null && ! $this->isOver($part->name(), $company, $slot)) {
                    $due[] = ['part' => $part, 'slot' => $slot];
                }
            }

            return $due;
        });
    }

    /** Take one, unless the center was turned off or paused meanwhile or somebody else has it. */
    public function take(int $entityId, string $name, string $slot): ?WorkTurn
    {
        return $this->inside($entityId, function () use ($entityId, $name, $slot): ?WorkTurn {
            $company = LegalEntity::query()->find($entityId);

            if ($company === null || ! $this->switch->worksFor($company)) {
                return null;
            }

            $part = $this->part($name);
            $turn = $this->turns->claim($name, Book::ofEntity($company), $slot);

            if ($turn === null) {
                return null;
            }

            try {
                $told = $part->take(new Turn($company, $slot, CarbonImmutable::now()->addMinutes(self::MINUTES), $turn->takes));
            } catch (Throwable $e) {
                $this->turns->fail($turn);

                throw $e;
            }

            $told->state === TurnTold::REFUSED
                ? $this->turns->refuse($turn, $told->couldNot === [] ? 'refused' : $told->couldNot[0]->key)
                : $this->turns->finish($turn, $told->toKept());

            return $turn->refresh();
        });
    }

    /** For a worker that was killed before it could write down that it did not finish. */
    public function wasCutOff(int $entityId, string $name, string $slot): void
    {
        $this->turns->wasCutOff($name, Book::ofEntity($entityId), $slot);
    }

    /** Tell the parts that the mirror of a company has read something new since they last heard. */
    public function tellOfSync(LegalEntity $company): bool
    {
        return $this->inside($company, function () use ($company): bool {
            $accounts = Company::query()->whereKey(CompanyAuthority::companiesBehind((int) $company->id))->pluck('odoo_connection_id')->filter()->unique()->all();
            $read = $accounts === [] ? null : SyncRun::query()->whereIn('odoo_connection_id', $accounts)
                ->whereIn('status', ['succeeded', 'partial'])->whereNotNull('finished_at')->orderByDesc('finished_at')->value('finished_at');

            if ($read === null) {
                return false;
            }

            $read = CarbonImmutable::parse($read)->utc();
            $whose = Book::ofEntity($company);
            $heard = WorkTurn::query()->where($whose->columns())->where('what', self::HEARD_OF_SYNC)
                ->where('taken_at', '>', CarbonImmutable::now()->subMinutes(self::SYNC_HEARD_EVERY_MINUTES))->exists();

            return ! $heard && $this->turns->once(self::HEARD_OF_SYNC, $whose, $read->format('Y-m-d\TH:i:s'), function () use ($company, $read): array {
                $this->changes->tell($company, new Change(Change::SYNC, $read));

                return [];
            }) !== null;
        });
    }

    private function part(string $name): TakesATurn
    {
        foreach ($this->parts->tagged(TakesATurn::class) as $part) {
            if ($part->name() === $name) {
                return $part;
            }
        }

        throw new LogicException("No part of the center takes the turn '{$name}'.");
    }

    private function isOver(string $name, LegalEntity $company, string $slot): bool
    {
        return WorkTurn::query()->where(Book::ofEntity($company)->columns())->where('what', $name)->where('slot', $slot)
            ->where(static fn ($over) => $over->where('state', WorkTurn::FINISHED)
                ->orWhere(static fn ($spent) => $spent->where('takes', '>=', WorkTurns::TAKEN_AT_MOST)->where('state', '!=', WorkTurn::RUNNING)))
            ->exists();
    }

    /**
     * Work a person or a change has asked for, in the same room as a turn: one company, on nobody's behalf, and
     * nothing at all where the center does not work for it any more. A job calls it with what it was given.
     *
     * @param  \Closure(LegalEntity): mixed  $work
     */
    public function workFor(int $companyId, \Closure $work): void
    {
        $this->inside($companyId, function () use ($companyId, $work): void {
            $company = LegalEntity::query()->find($companyId);

            if ($company !== null && $this->switch->worksFor($company)) {
                $work($company);
            }
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inside(LegalEntity|int $company, \Closure $work): mixed
    {
        $id = $company instanceof LegalEntity ? (int) $company->id : $company;

        return $this->entities->runOnly($id, fn (): mixed => $this->companies->runOver(CompanyAuthority::companiesBehind($id), $work));
    }
}
