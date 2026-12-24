<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunitySign;
use App\Models\StrategyPaperVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * How early an opportunity should be looked at, from 0 to 100, with every part of it open.
 *
 * It ranks. It is no chance of success, no forecast and no advice: what nobody knows is left out of the number and
 * named beside it, and what forbids an opportunity stands beside the number and not inside it.
 */
final class ChanceScore
{
    public const MODEL = 'chances.opportunity';

    /** @var array<string, string> what each part weighs until the company decides otherwise */
    public const WEIGHTS = [
        'demand' => '15', 'fit' => '15', 'profitability' => '15', 'ability' => '10', 'finance' => '10', 'law' => '10',
        'competition' => '5', 'timing' => '5', 'risk' => '5', 'evidence' => '10',
    ];

    /** Below this much of the weight known there is no number at all. */
    private const LEAST_COVERAGE = '50';

    /** What an answer of a person counts for. */
    public const LEVELS = ['none' => '0', 'low' => '33', 'medium' => '67', 'high' => '100'];

    private const ABILITY = ['none' => '0', 'partly' => '50', 'enough' => '100'];

    private const STRENGTH = [StrategyOpportunitySign::THIN => '17', StrategyOpportunitySign::FAINT => '33', StrategyOpportunitySign::FAIR => '67', StrategyOpportunitySign::STRONG => '100'];

    /** A window that opens in so many days is near enough to prepare for. */
    private const SOON_DAYS = 90;

    /** @var array<string, array<string, ScoreModel|int>> */
    private array $inForce = [];

    public function __construct(private readonly ScoreDesk $scores, private readonly LawOfThePlace $law, private readonly EvidenceDesk $evidence, private readonly ?Closure $workOutAgain = null) {}

    public static function model(): ScoreModel
    {
        return new ScoreModel(self::MODEL, self::WEIGHTS, self::LEAST_COVERAGE, 'strategy_chances.score.parts', 'strategy_chances.score.name');
    }

    /**
     * Works out what is known of each part now and keeps it with the opportunity.
     *
     * Everything it rests on is read whatever it needs, and each part says what its reader has to hold.
     */
    public function assess(StrategyOpportunity $one, Knowledge $who, CarbonImmutable $today): void
    {
        $signs = $one->signs()->whateverItNeeds()->where('round', $one->round)->get();
        $signs = $signs->isEmpty() ? $one->signs()->whateverItNeeds()->get() : $signs;
        $now = self::newestOf($one, $signs);
        $why = WhyUs::reasons($who, $one, WhyUs::productsOf($one));
        $paper = StrategyPaperVersion::query()->whateverItNeeds()->where('legal_entity_id', $one->legal_entity_id)
            ->whereHas('paper', static fn ($paper) => $paper->whateverItNeeds()->where('opportunity_id', $one->id)->where('round', $one->round))->orderByDesc('id')->first();
        // What was counted for days that are over is counted no more; what people said of value and cost stands.
        $isOver = $paper !== null && WhatAPaperShows::isOver($paper, $today->toDateString());
        $paper = $isOver ? null : $paper;
        $says = $one->says;
        $law = $this->law->standing($one);
        // Somebody who may not read the law changed something: what is on record of it stands as it was.
        $isHidden = $law->state === LegalStanding::NOT_PERMITTED;
        $stale = $this->evidence->staleUnder($one);
        [$finance, $tooDear] = self::finance($who, $says, $paper, $isOver);
        $inputs = [
            'demand' => self::demand($says['demand'] ?? null, $now),
            'fit' => $why === [] ? self::missing($who->isWritten() ? 'no_fit' : 'no_profile') : self::known((string) min(100, 50 + 25 * (count($why) - 1)), array_merge(...array_column($why, 'needs'))),
            'profitability' => self::profitability($says, $paper, $isOver),
            'ability' => self::answered($says['capability'] ?? null, self::ABILITY, 'nobody_said'),
            'finance' => $finance,
            'law' => match ($law->state) {
                LegalStanding::CLEAR => self::known('100', [Permissions::LEGAL_VIEW]),
                LegalStanding::PARTLY_KNOWN => self::known('50', [Permissions::LEGAL_VIEW]),
                LegalStanding::BLOCKED => self::known('0', [Permissions::LEGAL_VIEW]),
                LegalStanding::NOT_PERMITTED => $one->inputs['law'] ?? self::missing('not_worked_out', [Permissions::LEGAL_VIEW]),
                default => self::missing('law_'.$law->state, [Permissions::LEGAL_VIEW]),
            },
            'competition' => self::reversed($says['competition'] ?? null),
            'timing' => self::timing($says['timing'] ?? null, $now, $today),
            'risk' => self::risk($says['risks'] ?? null),
            'evidence' => self::evidence($signs->all(), $one->reviews()->whateverItNeeds()->count(), $stale),
        ];
        $isHidden || $inputs['law']['digest'] = WhatAPaperShows::digestOf($law);
        $leftOut = WhyUs::leftOutBy($who, $one->country, $one->titled['en'] ?? '', $one->titled['ar'] ?? '');
        $blockers = array_values(array_filter([
            $leftOut === null ? null : self::blocker('left_out', $leftOut->needs, ['name' => array_map(strval(...), WhyUs::named($leftOut))]),
            $law->state === LegalStanding::BLOCKED ? self::blocker('law', [Permissions::LEGAL_VIEW]) : null,
            ...($isHidden ? array_filter($one->blockers, static fn (array $its): bool => $its['said']['key'] === 'strategy_chances.blockers.law') : []),
            $tooDear,
            ($says['capability']['level'] ?? null) === 'none' ? self::blocker('no_capability', $says['capability']['needs'] ?? []) : null,
            isset($says['timing']['until']) && $says['timing']['until'] < $today->toDateString() ? self::blocker('too_late', $says['timing']['needs'] ?? [], ['on' => $says['timing']['until']]) : null,
            in_array(EvidenceDesk::CORRECTED, $stale, true) ? self::blocker('corrected', []) : null,
        ]));

        $one->forceFill([
            'why_us' => $why, 'inputs' => $inputs, 'blockers' => $blockers, 'confidence' => self::confidence($now, $stale)->toKept(),
            'offer_keys' => array_values(array_unique([...$one->offer_keys, ...array_filter(array_merge([], ...array_column($why, 'keys')), static fn (string $key): bool => str_starts_with($key, 'offer:'))])),
            'profile_version_id' => $who->versionId, 'worked_at' => now(),
        ])->save();

        $needs = array_values(array_unique([...$one->needs, ...array_merge([], ...array_column($inputs, 'needs'), ...array_column($blockers, 'needs'))]));
        $this->scores->keep($this->scores->work(self::MODEL, self::told($inputs), $who->company, self::said($blockers)), $who, $one, $needs);

        // Nobody asked for the law yet, and it is asked for where no reader stands in between.
        if ($isHidden && ($one->inputs['law']['value'] ?? null) === null && $this->workOutAgain !== null) {
            $one->newQueryWithoutScopes()->whereKey($one->id)->update(['worked_at' => null]);
            ($this->workOutAgain)((int) $one->legal_entity_id);
        }
    }

    /** The score as one reader may see it. A part they may not see is told as such and counts as not known to them. */
    public function forReader(StrategyOpportunity $one, User $reader): Score
    {
        $company = (int) $one->legal_entity_id;
        [$by, $version] = $this->inForce[$company] ??= $this->scores->inForce(self::MODEL, $one->loadMissing('legalEntity')->legalEntity);

        return ScoreDesk::weigh($by, $version, self::told(array_map(
            fn (array $part): array => $this->mayRead($reader, $company, $part['needs']) ? $part : self::missing('not_shown'), $one->inputs === [] ? array_map(static fn (): array => self::missing('not_worked_out'), self::WEIGHTS) : $one->inputs,
        )), self::said(array_filter($one->blockers, fn (array $blocker): bool => $this->mayRead($reader, $company, $blocker['needs']))));
    }

    /** @param  list<string>  $needs */
    public function mayRead(User $reader, int $company, array $needs): bool
    {
        foreach ($needs as $permission) {
            if (! CompanyAuthority::holdsForEntity($reader, $permission, $company)) {
                return false;
            }
        }

        return true;
    }

    /**
     * What each question says of it now. What it said before is kept to be read and counts no more.
     *
     * @param  Collection<int, StrategyOpportunitySign>  $signs
     * @return list<StrategyOpportunitySign>
     */
    private static function newestOf(StrategyOpportunity $one, Collection $signs): array
    {
        $newest = $signs->whereIn('id', array_values($one->newest_signs));
        $others = $signs->whereNotIn('finder', $newest->pluck('finder')->all())->sortByDesc('id')->unique('finder');

        return $newest->concat($others)->sortBy('id')->values()->all();
    }

    /** @param  list<StrategyOpportunitySign>  $signs */
    private static function demand(?array $said, array $signs): array
    {
        if (isset($said['level'])) {
            return self::answered($said, self::LEVELS, 'nobody_said');
        }

        // Only what others bought, or asked for, shows demand. A supplier that is late does not, nor a customer who stopped.
        $shows = array_filter($signs, static fn (StrategyOpportunitySign $one): bool => preg_match('/^(growing_|bought_together|upcoming_renewals|outside_markets)/', $one->finder) === 1);
        usort($shows, static fn (StrategyOpportunitySign $a, StrategyOpportunitySign $b): int => (int) self::STRENGTH[$b->strength] <=> (int) self::STRENGTH[$a->strength]);

        return $shows === [] ? self::missing('no_demand') : self::known(self::STRENGTH[$shows[0]->strength], $shows[0]->needs);
    }

    /** What comes back of what is put in: nothing or less is nought, twice the money is all of it. */
    private static function profitability(array $says, ?StrategyPaperVersion $paper, bool $isOver): array
    {
        $needs = [Permissions::STRATEGY_VIEW_FINANCE];
        $return = $paper === null ? null : WhatAPaperShows::value($paper->figures, 'roi');

        if ($return !== null) {
            return self::known(self::within($return), [...$needs, ...$paper->needs]);
        }

        [$value, $cost] = [$says['value'] ?? null, $says['cost'] ?? null];

        if (! isset($value['low'], $cost['low']) || $value['currency'] !== $cost['currency']) {
            return self::missing(isset($value['low'], $cost['low']) ? 'two_currencies' : ($isOver ? 'paper_is_over' : 'no_value_or_cost'), $needs);
        }

        if (! self::overTheSameTime($value, $cost)) {
            return self::missing('two_periods', $needs);
        }

        // The least it may bring against the most it may cost: what is hoped for ranks nothing.
        $most = $cost['high'] ?? $cost['low'];

        return bccomp($most, '0', 3) <= 0 ? self::missing('no_value_or_cost', $needs)
            : self::known(self::within(bcmul(bcdiv(bcsub($value['low'], $most, 3), $most, 8), '100', 4)), [...$needs, ...$value['needs'] ?? [], ...$cost['needs'] ?? []]);
    }

    /** What it may bring and what it may cost are told over as many months, or neither names any. */
    private static function overTheSameTime(array $value, array $cost): bool
    {
        return (int) ($value['over_months'] ?? 0) === (int) ($cost['over_months'] ?? 0);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>|null} */
    private static function finance(Knowledge $who, array $says, ?StrategyPaperVersion $paper, bool $isOver): array
    {
        $cost = $says['cost'] ?? null;
        $budget = array_values(array_filter($who->limits(), static fn ($one): bool => is_array($one->value) && $one->value['kind'] === 'budget' && isset($one->value['amount'])))[0] ?? null;
        $most = $paper?->figures['needed'] ?? (isset($cost['low']) ? ['amount' => $cost['high'] ?? $cost['low'], 'currency' => $cost['currency']] : null);
        $needs = [Permissions::STRATEGY_VIEW_FINANCE, ...$budget?->needs ?? [], ...$cost['needs'] ?? [], ...$paper?->needs ?? []];

        if ($most === null || $budget === null) {
            return [self::missing($most === null ? ($isOver ? 'paper_is_over' : 'no_cost') : 'no_budget', $needs), null];
        }

        if ($most['currency'] !== $budget->value['currency']) {
            return [self::missing('two_currencies', $needs), null];
        }

        $isTooDear = bccomp($most['amount'], $budget->value['amount'], 3) > 0;

        // What a part of the time costs may be above the budget already, and is never shown to be within it.
        if (! $isTooDear && ($paper?->figures['needed'] ?? null) === null && isset($says['value']['low']) && ! self::overTheSameTime($says['value'], $cost)) {
            return [self::missing('two_periods', $needs), null];
        }

        return [
            self::known($isTooDear ? '0' : (bccomp(bcmul($most['amount'], '2', 3), $budget->value['amount'], 3) > 0 ? '50' : '100'), $needs),
            $isTooDear ? self::blocker('over_budget', $needs, ['needed' => $most['amount'].' '.$most['currency'], 'budget' => $budget->value['amount'].' '.$budget->value['currency']]) : null,
        ];
    }

    /** @param  list<StrategyOpportunitySign>  $signs */
    private static function timing(?array $said, array $signs, CarbonImmutable $today): array
    {
        $needs = $said['needs'] ?? [];
        [$from, $until] = [$said['from'] ?? null, $said['until'] ?? null];

        if ($from === null && $until === null) {
            $due = array_values(array_filter($signs, static fn (StrategyOpportunitySign $one): bool => isset($one->figures['due_on'])))[0] ?? null;

            if ($due === null) {
                return self::missing('no_window');
            }

            [$until, $needs] = [(string) $due->figures['due_on'], $due->needs];
        }

        return self::known(match (true) {
            $until !== null && $until < $today->toDateString() => '0',
            $from === null || $from <= $today->toDateString() => '100',
            $from <= $today->addDays(self::SOON_DAYS)->toDateString() => '50',
            default => '25',
        }, $needs);
    }

    /** The gravest risk counts, and one with an answer to it counts as one step less grave. */
    private static function risk(?array $said): array
    {
        if (($said['items'] ?? []) === []) {
            return self::missing('nobody_said');
        }

        $grave = max(array_map(static fn (array $one): int => max(0, array_search($one['level'], ['low', 'medium', 'high'], true) + 1 - (($one['answer'] ?? null) === null ? 0 : 1)), $said['items']));

        return self::known((string) (100 - 33 * $grave), $said['needs'] ?? []);
    }

    /**
     * How much stands behind it: every kind of sign counts once.
     *
     * @param  list<StrategyOpportunitySign>  $signs
     * @param  array<int, string>  $stale
     */
    private static function evidence(array $signs, int $reviews, array $stale): array
    {
        $kinds = count(array_unique(array_map(static fn (StrategyOpportunitySign $one): string => $one->finder, $signs)));

        return $kinds === 0 ? self::missing('no_evidence') : self::known((string) max(0, min(100, 25 + 25 * $kinds + ($reviews > 0 ? 10 : 0)) - ($stale === [] ? 0 : 25)), []);
    }

    /**
     * @param  list<StrategyOpportunitySign>  $signs
     * @param  array<int, string>  $stale
     */
    private static function confidence(array $signs, array $stale): Confidence
    {
        $kinds = count(array_unique(array_map(static fn (StrategyOpportunitySign $one): string => $one->finder, $signs)));
        $isStrong = array_filter($signs, static fn (StrategyOpportunitySign $one): bool => $one->strength === StrategyOpportunitySign::STRONG) !== [];

        return match (true) {
            $kinds === 0 => Confidence::of(Confidence::UNKNOWN, Said::of('strategy_chances.confidence.no_sign')),
            $stale !== [] => Confidence::of(Confidence::LOW, Said::of('strategy_chances.confidence.stale')),
            $kinds >= 3 || ($kinds === 2 && $isStrong) => Confidence::of(Confidence::HIGH, Said::of('strategy_chances.confidence.several', ['count' => $kinds])),
            $kinds === 2 || $isStrong => Confidence::of(Confidence::MEDIUM, Said::of($kinds === 2 ? 'strategy_chances.confidence.several' : 'strategy_chances.confidence.one_clear', ['count' => $kinds])),
            default => Confidence::of(Confidence::LOW, Said::of('strategy_chances.confidence.one')),
        };
    }

    /** @param  array<string, string>  $steps */
    private static function answered(?array $said, array $steps, string $otherwise): array
    {
        return isset($said['level'], $steps[$said['level']]) ? self::known($steps[$said['level']], $said['needs'] ?? []) : self::missing($otherwise);
    }

    private static function reversed(?array $said): array
    {
        return isset($said['level']) ? self::known((string) (100 - (int) self::LEVELS[$said['level']]), $said['needs'] ?? []) : self::missing('nobody_said');
    }

    private static function within(string $percent): string
    {
        return bccomp($percent, '0', 4) <= 0 ? '0' : (bccomp($percent, '100', 4) >= 0 ? '100' : bcadd($percent, '0', 2));
    }

    /** @param  list<string>  $needs */
    private static function known(string $value, array $needs): array
    {
        return ['value' => $value, 'why' => null, 'needs' => array_values(array_unique($needs))];
    }

    /** @param  list<string>  $needs  where even that nobody knows is for some only */
    private static function missing(string $why, array $needs = []): array
    {
        return ['value' => null, 'why' => Said::of('strategy_chances.missing.'.$why)->toKept(), 'needs' => $needs];
    }

    /**
     * @param  list<string>  $needs
     * @param  array<string, mixed>  $with
     */
    private static function blocker(string $key, array $needs, array $with = []): array
    {
        return ['said' => Said::of('strategy_chances.blockers.'.$key, $with)->toKept(), 'needs' => array_values(array_unique($needs))];
    }

    /** @return array<string, string|Said> */
    private static function told(array $inputs): array
    {
        return array_map(static fn (array $one): string|Said => $one['value'] ?? Said::fromKept($one['why']), $inputs);
    }

    /** @return list<Said> */
    private static function said(array $blockers): array
    {
        return array_values(array_map(static fn (array $one): Said => Said::fromKept($one['said']), $blockers));
    }
}
