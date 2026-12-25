<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the guardians add to the surfaces every part of the center shares. */
final class WhatTheGuardiansTell implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    public const SECTION = 'guard';

    /** What an incident is called where the search finds it and where it hangs on a plan. */
    public const INCIDENT = 'guard.incident';

    private const AT_MOST = 50;

    private const IN_A_BRIEF = 6;

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $prepares = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_PREPARE, (int) $company->id);
        // Each kind for itself: many that nobody took must not push out those the reader has.
        $incidents = fn (Builder $of): array => Waiting::atMost(self::AT_MOST, $of->limit($putOff->reading(self::AT_MOST))->get()
            ->map(static fn (StrategyIncident $one): Waiting => new Waiting(
                $one->holder_id === null ? 'guard.incident_nobody_took' : 'guard.incident', (int) $one->id, self::titled($one), $one->severity,
                $one->opened_at->toDateString(), GuardPages::incident($one), isTheirs: (int) $one->holder_id === (int) $reader->id,
            )), $putOff);
        $theirs = $incidents($this->live((int) $company->id)->where('holder_id', $reader->id));
        $free = $prepares ? $incidents($this->live((int) $company->id)->whereNull('holder_id')->whereIn('severity', [Severity::CRITICAL, Severity::HIGH, Severity::MEDIUM])) : [];
        $remedies = StrategyRemedy::query()->where('legal_entity_id', $company->id)->where('state', StrategyRemedy::APPROVED)
            ->where(static fn (Builder $either): Builder => $either->where('holder_id', $reader->id)->orWhere('asked_by', $reader->id))->with('incident')->lazyById(self::AT_MOST)
            ->filter(static fn (StrategyRemedy $one): bool => $one->incident !== null)
            ->map(static fn (StrategyRemedy $one): Waiting => new Waiting(
                'guard.remedy_approved', (int) $one->id, Said::of('strategy_guard.waits.approved', ['way' => GuardWords::way($one->way)]), $one->incident->severity,
                $one->updated_at->toDateString(), GuardPages::incident($one->incident), $one->due_on?->toDateString(),
            ));
        $suggested = ! CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_ADMINISTER, (int) $company->id) ? collect()
            : StrategyGuardianProposal::query()->where('legal_entity_id', $company->id)->where('state', StrategyGuardianProposal::SUGGESTED)->with('watcher')->get()
                ->map(static fn (StrategyGuardianProposal $one): Waiting => new Waiting(
                    'guard.limits_suggested', (int) $one->id, Said::of('strategy_guard.waits.suggested', ['guardian' => GuardWords::guardian($one->watcher->guardian)]), Severity::LOW,
                    $one->created_at->toDateString(), GuardPages::ALL.'/'.$one->watcher->guardian.'?entity='.$company->id,
                ));

        return [...$theirs, ...$free, ...Waiting::atMost(self::AT_MOST, $remedies, $putOff), ...$suggested->all()];
    }

    public function cards(TowerAsk $ask): array
    {
        $company = (int) $ask->who->company->id;
        $guardians = StrategyGuardian::query()->where('legal_entity_id', $company)->where('is_on', true)->get();
        $looked = $guardians->pluck('looked_at')->filter();
        $live = $this->live($company)->get(['id', 'severity']);
        $worst = $live->sortBy(static fn (StrategyIncident $one): int => Watching::rank($one->severity))->first()?->severity;
        $link = GuardPages::INCIDENTS.'?entity='.$company;

        if ($looked->isEmpty()) {
            return [new TowerCard('guard.incidents', Said::of('strategy_guard.tower.title'), TowerCard::UNKNOWN, Said::of('strategy_guard.tower.never_looked'), link: $link)];
        }

        [$whyNone, $gravest] = $worst === null ? $this->butNotNothing($company, $guardians->modelKeys()) : [null, null];

        return [new TowerCard(
            'guard.incidents', Said::of('strategy_guard.tower.title'),
            match (true) {
                $worst === null => match (true) {
                    $whyNone === null => TowerCard::GOOD,
                    $gravest === null => TowerCard::UNKNOWN,
                    Watching::rank($gravest) <= 1 => TowerCard::WATCH,
                    default => TowerCard::PLAIN,
                },
                Watching::rank($worst) <= 1 => TowerCard::ACT,
                $worst === Severity::MEDIUM => TowerCard::WATCH,
                default => TowerCard::PLAIN,
            },
            $worst === null ? $whyNone ?? Said::of('strategy_guard.tower.nothing') : Said::of('strategy_guard.tower.open', ['count' => (string) $live->count(), 'worst' => IncidentBook::severitySaid($worst)]),
            count: $live->count(), asOf: $looked->min()->toIso8601String(), link: $link,
        )];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes(mb_strtolower(trim($words)), '%_\\').'%';

        return trim($words) === '' ? [] : StrategyIncident::query()->where('legal_entity_id', $company->id)
            ->where(static fn (Builder $either): Builder => $either->whereRaw("lower(titled->>'en') like ?", [$like])->orWhereRaw("lower(titled->>'ar') like ?", [$like]))
            ->orderByDesc('last_seen_at')->limit($limit)->get()
            ->map(self::found(...))->all();
    }

    public static function found(StrategyIncident $one): Found
    {
        return new Found(self::INCIDENT, (int) $one->id, $one->titled[app()->getLocale()] ?? $one->titled['en'], GuardPages::incident($one), Said::of('strategy_guard.states.'.$one->state));
    }

    /** The last day it was found in. What it warns of is still to come where it looks ahead, and then it stands under the day it was found. */
    private static function dayOf(StrategyIncident $one): string
    {
        return min($one->on_day->toDateString(), BusinessTime::dayOf($one->last_changed_at));
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = (int) $ask->who->company->id;
        $title = Said::of('strategy_guard.brief');
        [$from, $to] = [$ask->days->utcStart(), $ask->days->utcEndExclusive()];
        $facts = StrategyIncident::query()->where('legal_entity_id', $company)->where('last_changed_at', '>=', $from)->where('last_changed_at', '<', $to)
            ->whereIn('state', [StrategyIncident::OPEN, StrategyIncident::TAKEN, StrategyIncident::SETTLED])->get()
            ->sortBy(static fn (StrategyIncident $one): array => [Watching::rank($one->severity), -$one->id])->take($ask->most(self::IN_A_BRIEF))
            ->map(static fn (StrategyIncident $one): BriefFact => new BriefFact(
                $one->state === StrategyIncident::SETTLED ? Said::of('strategy_guard.over', ['title' => $one->titled]) : self::titled($one), $one->state === StrategyIncident::SETTLED ? Severity::LOW : $one->severity,
                self::dayOf($one), needs: $one->needs, link: GuardPages::incident($one), about: 'incident:'.$one->id.':'.$one->reopened_times,
            ))->values()->all();
        $measured = StrategyRemedy::query()->where('legal_entity_id', $company)->where('measured_at', '>=', $from)->where('measured_at', '<', $to)->with('incident')->limit($ask->most(self::IN_A_BRIEF))->get()
            ->filter(static fn (StrategyRemedy $one): bool => $one->incident !== null)
            ->map(static fn (StrategyRemedy $one): BriefFact => new BriefFact(
                Said::of('strategy_guard.came_of', ['way' => GuardWords::way($one->way), 'outcome' => GuardWords::outcome($one->outcome)]), Severity::LOW,
                $one->measured_at->toDateString(), needs: $one->needs, link: GuardPages::incident($one->incident),
            ))->values()->all();
        $facts = [...$facts, ...$measured];

        if ($facts !== []) {
            return BriefPart::of(self::SECTION, $title, $facts);
        }

        $isHidden = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('last_changed_at', '>=', $from)->where('last_changed_at', '<', $to)->exists();

        return ! $isHidden && $this->lookedAtEverything($company, $from, $to) ? BriefPart::nothingChanged(self::SECTION, $title) : null;
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $live = $this->live((int) $company->id)->get(['id', 'severity']);
        $looked = StrategyGuardian::query()->where('legal_entity_id', $company->id)->max('looked_at');
        $whyNone = match (true) {
            $looked === null => Said::of('strategy_guard.tower.never_looked'),
            $live->isEmpty() => $this->butNotNothing((int) $company->id, StrategyGuardian::query()->where('legal_entity_id', $company->id)->where('is_on', true)->pluck('id')->all())[0],
            default => null,
        };

        return new PortfolioRow($company, [new PortfolioFact(
            'guard.incidents', Said::of('strategy_guard.tower.title'), value: $whyNone === null ? (string) $live->count() : null,
            whyNone: $whyNone, asOf: $looked === null ? null : (string) $looked,
            link: GuardPages::INCIDENTS.'?entity='.$company->id,
        )]);
    }

    /**
     * Why nothing open does not mean that nothing is there: a reader may not see it, somebody put it off, or
     * it was not asked for.
     *
     * @param  list<int>  $guardians  that are on
     * @return array{0: Said|null, 1: string|null} and how grave the gravest is that was put off
     */
    private function butNotNothing(int $company, array $guardians): array
    {
        $putOff = StrategyIncident::query()->where('legal_entity_id', $company)->whereIn('state', StrategyIncident::PUT_OFF)->get(['id', 'severity'])
            ->sortBy(static fn (StrategyIncident $one): int => Watching::rank($one->severity));

        if ($putOff->isNotEmpty()) {
            return [Said::of('strategy_guard.tower.put_off', ['count' => (string) $putOff->count(), 'worst' => IncidentBook::severitySaid($putOff->first()->severity)]), $putOff->first()->severity];
        }

        $there = [...StrategyIncident::LIVE, ...StrategyIncident::PUT_OFF];
        $withheld = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereIn('state', $there)->count()
            - StrategyIncident::query()->where('legal_entity_id', $company)->whereIn('state', $there)->count();
        $last = StrategyGuardRun::query()->whereIn('id', StrategyGuardRun::query()->selectRaw('max(id)')->where('legal_entity_id', $company)->whereIn('guardian_id', $guardians)->groupBy('guardian_id'))->get(['state', 'counts']);

        return [match (true) {
            $withheld > 0 => Said::of('strategy_guard.tower.withheld'),
            $last->contains(static fn (StrategyGuardRun $one): bool => $one->state === StrategyGuardRun::HELD || self::leftUnasked($one)) => Said::of('strategy_guard.tower.held'),
            default => null,
        }, null];
    }

    /** A question that was held back, failed or was set aside has no answer. */
    private static function leftUnasked(StrategyGuardRun $run): bool
    {
        return ($run->counts['held'] ?? 0) + ($run->counts['failed'] ?? 0) + ($run->counts['set_aside'] ?? 0) > 0;
    }

    /** Every guardian that is on looked in these days, over sources that could be trusted. */
    private function lookedAtEverything(int $company, \DateTimeInterface $from, \DateTimeInterface $to): bool
    {
        $on = StrategyGuardian::query()->where('legal_entity_id', $company)->where('is_on', true)->pluck('id');
        $runs = StrategyGuardRun::query()->where('legal_entity_id', $company)->where('started_at', '>=', $from)->where('started_at', '<', $to)->where('state', StrategyGuardRun::DONE)->get(['guardian_id', 'counts']);

        return $on->isNotEmpty() && $on->diff($runs->filter(static fn (StrategyGuardRun $one): bool => ! self::leftUnasked($one))->pluck('guardian_id'))->isEmpty();
    }

    /** @return Builder<StrategyIncident> the gravest first */
    private function live(int $company): Builder
    {
        return StrategyIncident::query()->where('legal_entity_id', $company)->whereIn('state', StrategyIncident::LIVE)
            ->orderByRaw("array_position(array['critical','high','medium','low'], severity::text)")->orderByDesc('last_changed_at');
    }

    private static function titled(StrategyIncident $one): Said
    {
        return Said::of('strategy_guard.incident', ['title' => $one->titled]);
    }
}
