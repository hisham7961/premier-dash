<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pausing and stopping the work nobody asked for. Both hold from that moment, also for what waits in the queue
 * and for what is being done: it asks again before each piece. What is there is read as before.
 *
 * A pause is made longer by whoever may set one, never shorter: it would then go on by itself, and going on takes the
 * password. It is taken off by a person or by its day. What was stopped begins again with a mandate that is approved
 * anew, because the old one was laid down with it.
 */
final readonly class Pausing
{
    /** What the pieces look at again after a pause, because nothing was told to them meanwhile. */
    private const TOLD_AFTERWARDS = [Change::SYNC, Change::PROFILE, Change::LAW, Change::BUDGET, Change::EVIDENCE, Change::PLAN];

    public function __construct(private AuditLogger $audit, private Changes $changes, private EntityClock $clock) {}

    /** @return list<string> */
    public function pause(int $companyId, ?string $until, ?string $because, User $by): array
    {
        $company = LegalEntity::query()->findOrFail($companyId);
        $now = CarbonImmutable::now($this->clock->zoneOf($company)['zone']);
        // It works again from the beginning of the day after the last one of its pause.
        $ends = $until === null ? null : CarbonImmutable::parse($until, $now->getTimezone())->addDay()->startOfDay();

        if ($ends !== null && $ends <= $now) {
            return ['until_is_past'];
        }

        return $this->change($companyId, $by, function (StrategyCompany $row) use ($by, $ends, $because): array {
            if ($row->is_stopped) {
                return ['it_is_stopped'];
            }

            if ($row->rests() && $ends !== null && ($row->paused_until === null || $ends < $row->paused_until)) {
                return ['rests_longer_already'];
            }

            $row->forceFill(['is_paused' => true, 'paused_at' => $row->rests() ? $row->paused_at : now(), 'paused_by' => $by->id, 'paused_because' => $because, 'paused_until' => $ends?->utc()])->save();
            $this->audit->log('strategy.officer.paused', $row, actor: $by);

            return [];
        });
    }

    /** @return list<string> */
    public function goOn(int $companyId, User $by): array
    {
        return $this->change($companyId, $by, function (StrategyCompany $row) use ($by): array {
            if ($row->is_stopped) {
                return ['it_is_stopped'];
            }

            if ($row->is_paused) {
                self::takeOff($row);
                $this->audit->log('strategy.officer.resumed', $row, actor: $by);
                $this->tellAfterwards((int) $row->legal_entity_id);
            }

            return [];
        });
    }

    /** @return list<string> */
    public function stop(int $companyId, ?string $because, User $by): array
    {
        return $this->change($companyId, $by, function (StrategyCompany $row) use ($by, $because): array {
            if ($row->is_stopped) {
                return [];
            }

            $row->forceFill([
                'pause_before_the_stop' => $row->rests() ? ['at' => $row->paused_at?->toIso8601String(), 'by' => $row->paused_by, 'because' => $row->paused_because, 'until' => $row->paused_until?->toIso8601String()] : null,
                'is_paused' => true, 'is_stopped' => true, 'paused_at' => now(), 'paused_by' => $by->id, 'paused_because' => $because, 'paused_until' => null,
            ])->save();
            $open = StrategyOfficerRun::query()->where('legal_entity_id', $row->legal_entity_id)->where('state', StrategyOfficerRun::OPEN)->first();

            if ($open !== null) {
                // What is being done just now says itself how far it came.
                StrategyOfficerStep::query()->where('run_id', $open->id)->whereIn('state', [StrategyOfficerStep::WAITING, StrategyOfficerStep::WAITS_FOR_A_YES])
                    ->update(['state' => StrategyOfficerStep::LEFT_OUT, 'why' => Why::STOPPED, 'ended_at' => now(), 'updated_at' => now()]);
                $open->forceFill(['state' => StrategyOfficerRun::STOPPED, 'ended_at' => now(), 'stopped_by' => $by->id])->save();
            }

            StrategyOfficerMandate::query()->where('legal_entity_id', $row->legal_entity_id)->where('state', StrategyOfficerMandate::IN_FORCE)
                ->update(['state' => StrategyOfficerMandate::LAID_DOWN, 'ended_at' => now(), 'ended_by' => $by->id, 'updated_at' => now()]);
            $this->audit->log('strategy.officer.stopped', $row, actor: $by);

            return [];
        });
    }

    /**
     * A mandate was approved: what had been stopped goes on. A pause somebody set stays until it is taken off, also one
     * that was set before the stop.
     *
     * @param  bool  $letsMore  whether it lets something be done that was not done before; that hears what it missed
     */
    public function beginsAnew(int $companyId, User $by, bool $letsMore): void
    {
        $row = StrategyCompany::query()->where('legal_entity_id', $companyId)->first();

        if ($row?->is_stopped === true) {
            $before = $row->pause_before_the_stop;
            self::takeOff($row);

            if ($before !== null) {
                $row->forceFill([
                    'is_paused' => true, 'paused_at' => CarbonImmutable::parse($before['at'])->utc(), 'paused_because' => $before['because'],
                    'paused_by' => User::query()->withTrashed()->whereKey($before['by'])->value('id'), 'paused_until' => $before['until'] === null ? null : CarbonImmutable::parse($before['until'])->utc(),
                ])->save();
            }

            $this->audit->log('strategy.officer.began_anew', $row, actor: $by);

            if ($row->rests()) {
                return;
            }

            // The day it was paused until came while it was stopped.
            $row->is_paused && self::takeOff($row);
            $this->tellAfterwards($companyId);
        } elseif ($letsMore && $row?->is_on === true && ! $row->rests()) {
            $this->tellAfterwards($companyId);
        }
    }

    /** The day a pause was set to end has come: it is taken off, and the pieces hear what they missed. */
    public function endWhereItsDayHasCome(int $companyId): void
    {
        DB::transaction(function () use ($companyId): void {
            $row = StrategyCompany::query()->where('legal_entity_id', $companyId)->lockForUpdate()->first();

            if ($row !== null && $row->is_paused && ! $row->rests()) {
                self::takeOff($row);
                $this->audit->log('strategy.officer.resumed', $row);
                $this->tellAfterwards($companyId);
            }
        });
    }

    /**
     * @param  \Closure(StrategyCompany): list<string>  $change
     * @return list<string>
     */
    private function change(int $companyId, User $by, \Closure $change): array
    {
        if (! CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_ADMINISTER, $companyId)) {
            return ['not_permitted'];
        }

        return DB::transaction(static function () use ($companyId, $change): array {
            $row = StrategyCompany::query()->where('legal_entity_id', $companyId)->lockForUpdate()->first();

            return $row === null || ! $row->is_on ? ['center_is_off'] : $change($row);
        });
    }

    private static function takeOff(StrategyCompany $row): void
    {
        $row->forceFill(['is_paused' => false, 'is_stopped' => false, 'paused_until' => null, 'paused_at' => null, 'paused_by' => null, 'paused_because' => null, 'pause_before_the_stop' => null])->save();
    }

    private function tellAfterwards(int $companyId): void
    {
        $company = LegalEntity::query()->findOrFail($companyId);

        foreach (self::TOLD_AFTERWARDS as $kind) {
            $this->changes->tell($company, new Change($kind, now()->toImmutable()));
        }
    }
}
