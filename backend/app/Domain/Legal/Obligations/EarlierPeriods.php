<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Duties whose time was over before anybody looked, found once and put on the list.
 *
 * A walk of today asks what the period of today asks. A company entered in January, or a country whose
 * rules were approved in the middle of a year, would have no line for last quarter's return, and
 * nothing would say that one is missing. This looks back to a day it states, and what the law of then
 * asked for and nobody recorded is put on the list as that: nothing is recorded about it. It is not
 * said to be done, and nobody is said to have missed it.
 *
 * It is done once and not each night. The same look is taken again when a rule, a fact, a registration
 * or a place it was read from has changed, and when a month has gone by. A duty that somebody has
 * taken up since, or put evidence to, is theirs, and no look changes that.
 */
final readonly class EarlierPeriods
{
    /** What the rule asks about was not on record for some of the days it was asked for. */
    public const FACTS_ARE_MISSING = 'facts_of_then_are_missing';

    public function __construct(
        private DutiesOfThen $then,
        private ObligationEngine $engine,
        private ObligationRegistry $registry,
        private MonitoringRuns $runs,
        private CompanyContext $companies,
        private EntityClock $clock,
    ) {}

    /** The first day that is looked at: that of the month so many months before the one it is. */
    public static function horizon(CarbonImmutable $today): CarbonImmutable
    {
        return $today->startOfDay()->startOfMonth()->subMonthsNoOverflow(self::months());
    }

    public static function months(): int
    {
        return max(1, (int) config('premier.legal.look_back_months'));
    }

    /** Whether nobody has looked since what decides the answer last changed. */
    public function isDue(LegalEntity $entity): bool
    {
        return ! $entity->isPlanned() && ! LegalMonitoringRun::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject', LegalMonitoringRun::LOOK_BACK)
            ->where('slot', $this->slot($entity, $this->clock->today($entity)))
            ->whereIn('state', [LegalMonitoringRun::RUNNING, LegalMonitoringRun::FINISHED])
            ->exists();
    }

    /** One name for the look that would be taken now. */
    public function slot(LegalEntity $entity, CarbonImmutable $today): string
    {
        return 'back:'.substr(hash('sha256', json_encode([self::horizon($today)->toDateString(), $this->then->restsOn($entity, $today)], JSON_THROW_ON_ERROR)), 0, 48);
    }

    /** Look, and keep what came of it. Null where this look was taken already. */
    public function look(LegalEntity $entity): ?LegalMonitoringRun
    {
        $today = $this->clock->today($entity)->startOfDay();
        $from = self::horizon($today);
        $run = $this->runs->claim($entity, LegalMonitoringRun::LOOK_BACK, $this->slot($entity, $today), LegalMonitoringRun::BY_SCHEDULE, [
            'looked_from' => $from->toDateString(),
        ]);

        if (! $run instanceof LegalMonitoringRun) {
            return null;
        }

        try {
            $found = $this->then->between($entity, $from, $today->subDay());
            [$placed, $untold] = $this->place($entity, $found['asked'], $from, $today, array_filter(array_column($found['gaps'], 'rule_id')), $found['switched_off']);
            $run->forceFill(['not_looked' => [
                ...$found['gaps'],
                ...($found['switched_off'] === [] ? [] : [['why' => NotWorkedOut::SWITCHED_OFF, 'company_id' => null, 'rule_id' => null]]),
                ...array_map(static fn (int $rule, int $howMany): array => [
                    'why' => self::FACTS_ARE_MISSING, 'company_id' => null, 'rule_id' => $rule, 'how_many' => $howMany,
                ], array_keys($untold), $untold),
            ]]);
            $this->runs->finish($run, count($placed), array_map(static fn (int $id): array => ['kind' => 'legal_obligation', 'id' => $id], $placed));
        } catch (Throwable $e) {
            $this->runs->fail($run);

            throw $e;
        }

        return $run;
    }

    /**
     * What a reader is told of the last look: from which day, when, how many duties nothing is recorded
     * about, and for how many periods nobody can say whether one was owed.
     *
     * @return array<string, mixed>
     */
    public static function told(LegalEntity $entity): array
    {
        $looks = LegalMonitoringRun::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject', LegalMonitoringRun::LOOK_BACK)
            ->orderByDesc('started_at')->orderByDesc('id');
        $last = $looks->clone()->where('state', LegalMonitoringRun::FINISHED)->first();
        $gaps = collect($last?->not_looked ?? []);
        $rules = LegalRule::query()->whereKey($gaps->pluck('rule_id')->filter()->unique()->all())->get(['id', 'title', 'title_ar'])->keyBy('id');

        return [
            'state' => match (true) {
                $last !== null => 'looked',
                $looks->clone()->where('state', LegalMonitoringRun::FAILED)->exists() => 'failed',
                default => 'not_yet',
            },
            'from' => $last?->looked_from?->toDateString(),
            'looked_at' => $last?->finished_at?->toIso8601String(),
            'months' => self::months(),
            'nothing_recorded' => LegalObligation::query()->where('legal_entity_id', $entity->id)
                ->where('lifecycle_state', '!=', LegalObligation::CLOSED)->untold()->count(),
            'could_not_tell' => (int) $gaps->sum('how_many'),
            'gaps' => $gaps->map(static fn (array $gap): array => NotWorkedOut::say($gap['why'], $rules->get((int) $gap['rule_id'])) + [
                'how_many' => $gap['how_many'] ?? null,
            ])->values()->all(),
        ];
    }

    /**
     * Put on the list what applied, and bring up to date what an earlier look put there.
     *
     * @param  list<AskedDuty>  $asked
     * @param  array<int, int>  $unsettled  rules nothing could be concluded from
     * @param  list<int>  $switchedOff  places whose rules were not read
     * @return array{0: list<int>, 1: array<int, int>} what was placed, and how many periods nobody can say anything of, by the rule
     */
    private function place(LegalEntity $entity, array $asked, CarbonImmutable $from, CarbonImmutable $today, array $unsettled, array $switchedOff): array
    {
        $on = $today->toDateString();
        $summary = ['declined' => [], 'incomplete' => [], 'obligations' => []];
        $seen = [];
        $placed = [];
        $untold = [];
        $byDuty = [];

        foreach ($asked as $one) {
            $byDuty[$one->name()][] = $one;
        }

        foreach ($byDuty as $lines) {
            $duty = $lines[0];
            $identity = $duty->identity((int) $entity->id);
            $row = LegalObligation::query()->where($identity)->first();

            if ($row === null) {
                $answers = array_map(static fn (AskedDuty $line): string => $line->verdict->answer, $lines);
                $open = array_search('unknown', $answers, true);

                if (! in_array('yes', $answers, true) && $open !== false && ! $duty->isExcused()) {
                    $rule = (int) $lines[$open]->rule->id;
                    $untold[$rule] = ($untold[$rule] ?? 0) + 1;
                }

                if (! in_array('yes', $answers, true) || $duty->isExcused() || $this->isWalkedEachNight($duty, $today) || $this->isOnRecord($entity, $duty)) {
                    continue;
                }
            } elseif ($row->looked_back_on === null) {
                // It was put on the list while its time ran, and is judged there each night.
                continue;
            }

            // The day it was due may still be to come although its period is over. That one is work like
            // any other.
            $isOver = array_all($lines, static fn (AskedDuty $line): bool => $line->deadline->on === null || $line->deadline->on->toDateString() < $on);

            foreach ($lines as $line) {
                $this->engine->writeDown($line, $entity, $today, $summary, LegalObligationEvaluation::LOOK_BACK, $isOver ? ['looked_back_on' => $on] : []);
            }

            foreach ($duty->reliefs as $relief) {
                $this->registry->exempt($identity, $relief, $on, LegalObligationEvaluation::LOOK_BACK);
            }

            $written = LegalObligation::query()->where($identity)->firstOrFail();

            if ($row !== null) {
                $this->registry->endExemptions($written, array_column($duty->reliefs, 'legal_rule_id'), [], $today, LegalObligationEvaluation::LOOK_BACK);
            } else {
                $placed[] = (int) $written->id;
            }

            $seen[] = (int) $written->id;
        }

        $this->registry->closeWhatWasNotAskedThen($entity, $from, $seen, array_values($unsettled), $switchedOff);

        return [$placed, $untold];
    }

    /**
     * Whether something that happened is recent enough for the walk of every night, which puts it on the
     * list itself.
     */
    private function isWalkedEachNight(AskedDuty $duty, CarbonImmutable $today): bool
    {
        return $duty->which[1] !== ''
            && ! ($duty->deadline->on ?? $duty->about)->lessThan($today->subMonths(Happenings::LOOKED_AT_FOR_MONTHS));
    }

    /**
     * Whether something on record is about these days already: a duty of the same name over other days
     * of the same time, or a return that was handed in for them.
     */
    private function isOnRecord(LegalEntity $entity, AskedDuty $duty): bool
    {
        $from = $duty->when['period_start'] ?? null;
        $to = $duty->when['period_end'] ?? null;

        if ($from === null || $to === null) {
            return false;
        }

        $same = static fn (Builder $query): Builder => $query
            ->where('jurisdiction_id', $duty->place->id)->where('obligation_key', $duty->key);

        return LegalObligation::query()->where('legal_entity_id', $entity->id)->tap($same)
            ->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)
            ->where(static fn (Builder $open): Builder => $open->whereNull('closure_reason')->orWhereNotIn('closure_reason', ObligationRegistry::GAVE_WAY))
            ->exceptUntold()
            ->exists()
            || $this->companies->runOver(EntityBooks::verifiedCompanies($entity), static fn (): bool => LegalFiling::query()
                ->where('legal_entity_id', $entity->id)->whereIn('status', LegalFiling::FILED)
                ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
                ->whereHas('obligation', $same)
                ->exists());
    }
}
