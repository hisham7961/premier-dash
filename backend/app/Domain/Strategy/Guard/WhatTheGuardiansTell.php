<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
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

    private const AT_MOST = 50;

    private const IN_A_BRIEF = 6;

    public function waiting(LegalEntity $company, User $reader): array
    {
        $prepares = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_PREPARE, (int) $company->id);
        $incidents = $this->live((int) $company->id)
            ->where(static fn (Builder $either): Builder => $either->where('holder_id', $reader->id)
                ->when($prepares, static fn (Builder $any): Builder => $any->orWhere(static fn (Builder $free): Builder => $free->whereNull('holder_id')->whereIn('severity', [Severity::CRITICAL, Severity::HIGH, Severity::MEDIUM]))))
            ->limit(self::AT_MOST)->get()
            ->map(static fn (StrategyIncident $one): Waiting => new Waiting(
                $one->holder_id === null ? 'guard.incident_nobody_took' : 'guard.incident', (int) $one->id, self::titled($one), $one->severity,
                $one->opened_at->toDateString(), GuardPages::incident($one), isTheirs: (int) $one->holder_id === (int) $reader->id,
            ));
        $remedies = StrategyRemedy::query()->where('legal_entity_id', $company->id)->where('state', StrategyRemedy::APPROVED)
            ->where(static fn (Builder $either): Builder => $either->where('holder_id', $reader->id)->orWhere('asked_by', $reader->id))->with('incident')->limit(self::AT_MOST)->get()
            ->filter(static fn (StrategyRemedy $one): bool => $one->incident !== null)
            ->map(static fn (StrategyRemedy $one): Waiting => new Waiting(
                'guard.remedy_approved', (int) $one->id, Said::of('strategy_guard.waits.approved', ['way' => GuardWords::way($one->way)]), $one->incident->severity,
                $one->updated_at->toDateString(), GuardPages::incident($one->incident), $one->due_on?->toDateString(),
            ));
        $suggested = ! CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_ADMINISTER, (int) $company->id) ? collect()
            : StrategyGuardianProposal::query()->where('legal_entity_id', $company->id)->where('state', StrategyGuardianProposal::SUGGESTED)->with('watcher')->get()
                ->map(static fn (StrategyGuardianProposal $one): Waiting => new Waiting(
                    'guard.limits_suggested', (int) $one->id, Said::of('strategy_guard.waits.suggested', ['guardian' => GuardWords::guardian($one->watcher->guardian)]), Severity::LOW,
                    $one->created_at->toDateString(), GuardPages::ALL.'/guardians/'.$one->watcher->guardian.'?entity='.$company->id,
                ));

        return [...$incidents->all(), ...$remedies->values()->all(), ...$suggested->all()];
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

        // Nothing a reader may see is not the same as nothing.
        $withheld = $worst === null ? $this->withheld($company) : 0;
        $held = StrategyGuardRun::query()->where('legal_entity_id', $company)->whereIn('guardian_id', $guardians->modelKeys())->orderByDesc('id')->limit(24)->get(['guardian_id', 'state'])
            ->unique('guardian_id')->where('state', StrategyGuardRun::HELD)->count();

        return [new TowerCard(
            'guard.incidents', Said::of('strategy_guard.tower.title'),
            match (true) {
                $worst === null => $held + $withheld > 0 ? TowerCard::UNKNOWN : TowerCard::GOOD,
                Watching::rank($worst) <= 1 => TowerCard::ACT,
                $worst === Severity::MEDIUM => TowerCard::WATCH,
                default => TowerCard::PLAIN,
            },
            $worst === null ? Said::of('strategy_guard.tower.'.($withheld > 0 ? 'withheld' : ($held > 0 ? 'held' : 'nothing'))) : Said::of('strategy_guard.tower.open', ['count' => (string) $live->count(), 'worst' => IncidentBook::severitySaid($worst)]),
            count: $live->count(), asOf: $looked->min()->toIso8601String(), link: $link,
        )];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes(mb_strtolower(trim($words)), '%_\\').'%';

        return trim($words) === '' ? [] : StrategyIncident::query()->where('legal_entity_id', $company->id)
            ->where(static fn (Builder $either): Builder => $either->whereRaw("lower(titled->>'en') like ?", [$like])->orWhereRaw("lower(titled->>'ar') like ?", [$like]))
            ->orderByDesc('last_seen_at')->limit($limit)->get()
            ->map(static fn (StrategyIncident $one): Found => new Found('guard.incident', (int) $one->id, $one->titled[app()->getLocale()] ?? $one->titled['en'], GuardPages::incident($one), Said::of('strategy_guard.states.'.$one->state)))
            ->all();
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = (int) $ask->who->company->id;
        $title = Said::of('strategy_guard.brief');
        [$from, $to] = [$ask->days->utcStart(), $ask->days->utcEndExclusive()];
        $facts = StrategyIncident::query()->where('legal_entity_id', $company)->where('last_changed_at', '>=', $from)->where('last_changed_at', '<', $to)
            ->whereIn('state', [StrategyIncident::OPEN, StrategyIncident::TAKEN, StrategyIncident::SETTLED])->get()
            ->sortBy(static fn (StrategyIncident $one): array => [Watching::rank($one->severity), -$one->id])->take(self::IN_A_BRIEF)
            ->map(static fn (StrategyIncident $one): BriefFact => new BriefFact(
                $one->state === StrategyIncident::SETTLED ? Said::of('strategy_guard.over', ['title' => $one->titled]) : self::titled($one), $one->state === StrategyIncident::SETTLED ? Severity::LOW : $one->severity,
                $one->on_day->toDateString(), needs: $one->needs, link: GuardPages::incident($one),
            ))->values()->all();
        $measured = StrategyRemedy::query()->where('legal_entity_id', $company)->where('measured_at', '>=', $from)->where('measured_at', '<', $to)->with('incident')->limit(self::IN_A_BRIEF)->get()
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
            $looked === null => 'never_looked',
            $live->isEmpty() && $this->withheld((int) $company->id) > 0 => 'withheld',
            default => null,
        };

        return new PortfolioRow($company, [new PortfolioFact(
            'guard.incidents', Said::of('strategy_guard.tower.title'), value: $whyNone === null ? (string) $live->count() : null,
            whyNone: $whyNone === null ? null : Said::of('strategy_guard.tower.'.$whyNone), asOf: $looked === null ? null : (string) $looked,
            link: GuardPages::INCIDENTS.'?entity='.$company->id,
        )]);
    }

    /** Open incidents that rest on figures whoever reads may not see. */
    private function withheld(int $company): int
    {
        return StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereIn('state', StrategyIncident::LIVE)->count()
            - StrategyIncident::query()->where('legal_entity_id', $company)->whereIn('state', StrategyIncident::LIVE)->count();
    }

    /** Every guardian that is on looked in these days, over sources that could be trusted. */
    private function lookedAtEverything(int $company, \DateTimeInterface $from, \DateTimeInterface $to): bool
    {
        $on = StrategyGuardian::query()->where('legal_entity_id', $company)->where('is_on', true)->pluck('id');
        $runs = StrategyGuardRun::query()->where('legal_entity_id', $company)->where('started_at', '>=', $from)->where('started_at', '<', $to)->where('state', StrategyGuardRun::DONE)->get(['guardian_id', 'counts']);

        return $on->isNotEmpty() && $on->diff($runs->filter(static fn (StrategyGuardRun $one): bool => ($one->counts['held'] ?? 0) === 0 && ($one->counts['failed'] ?? 0) === 0)->pluck('guardian_id'))->isEmpty();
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
