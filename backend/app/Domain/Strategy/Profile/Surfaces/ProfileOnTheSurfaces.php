<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Surfaces;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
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
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Difference;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\HowComplete;
use App\Domain\Strategy\Profile\ProfileVersions;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What the profile of a company adds to the first page, to what waits, to a brief and to the row of a company. */
final readonly class ProfileOnTheSurfaces implements SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    private const PAGE = '/strategy/knowledge';

    /** From here on a profile says enough for the pieces that rest on it. */
    private const ENOUGH = 70;

    public function __construct(private CompanyKnowledge $knowledge, private HowComplete $complete, private ProfileVersions $versions, private EntityClock $clock) {}

    public function cards(TowerAsk $ask): array
    {
        $how = $this->complete->of($ask->who->company, $ask->who);
        $waits = array_sum(array_diff_key($how['waiting'], ['conflicts' => 0]));

        if (! $ask->who->isWritten()) {
            return [new TowerCard('know.profile', Said::of('strategy_know.card.title'), TowerCard::UNKNOWN, $waits === 0 ? Said::of('strategy_know.card.not_written') : Said::of('strategy_know.card.not_written_waits', ['waits' => $waits]), count: $waits, coverage: '0', link: '/strategy/onboarding')];
        }

        return [new TowerCard(
            'know.profile', Said::of('strategy_know.card.title'),
            match (true) {
                $how['waiting']['conflicts'] > 0 => TowerCard::ACT,
                $how['percent'] < self::ENOUGH || $how['old'] !== [] => TowerCard::WATCH,
                default => TowerCard::GOOD,
            },
            $how['waiting']['conflicts'] > 0
                ? Said::of('strategy_know.card.conflicts', ['count' => $how['waiting']['conflicts'], 'waits' => $waits])
                : Said::of('strategy_know.card.stands', ['there' => $how['sections_there'], 'of' => $how['sections_asked'], 'waits' => $waits]),
            count: $waits, asOf: $how['made_on'] === null ? null : substr($how['made_on'], 0, 10), coverage: (string) $how['percent'], link: self::PAGE,
        )];
    }

    /** One line for each sort of decision, whatever the number of rows behind it: a hundred brands are looked through together. */
    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $mayDecide = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_MANAGE_PROFILE, (int) $company->id);
        $mayDecideAssets = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_MANAGE_ASSETS, (int) $company->id);
        $facts = StrategyProfileFact::query()->where('legal_entity_id', $company->id)->whereIn('state', [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED])->get();
        $conflicts = FactBook::conflicts($facts);
        $disputed = array_merge(...array_values($conflicts));
        $plain = $facts->where('state', StrategyProfileFact::PROPOSED)->reject(static fn (StrategyProfileFact $one): bool => in_array((int) $one->id, $disputed, true));
        $rows = [];
        $add = function (string $kind, int $count, mixed $since, string $severity, string $link, bool $isTheirs) use (&$rows, $company): void {
            if ($count > 0) {
                $rows[] = new Waiting('know.'.$kind, (int) $company->id, Said::of('strategy_know.waits.'.$kind, ['count' => $count]), $severity, $this->day($company, $since), $link, isTheirs: $isTheirs);
            }
        };

        $add('conflicts', count($conflicts), $facts->whereIn('id', $disputed)->where('state', StrategyProfileFact::PROPOSED)->min('created_at'), Severity::HIGH, self::PAGE.'?state=conflicts', $mayDecide);
        $add('facts', $plain->count(), $plain->min('created_at'), Severity::MEDIUM, self::PAGE.'?state=proposed', $mayDecide);

        foreach (['brands' => [StrategyBrand::query(), '/strategy/brands?state=proposed', $mayDecide], 'offers' => [StrategyOffer::query(), '/strategy/brands?tab=offers&state=proposed', $mayDecide], 'assets' => [StrategyAsset::query(), '/strategy/assets?state=proposed', $mayDecideAssets]] as $kind => [$query, $link, $isTheirs]) {
            $of = $query->where('legal_entity_id', $company->id)->where('state', StrategyBrand::PROPOSED)->toBase()->selectRaw('count(*) as total, min(created_at) as since')->first();
            $add($kind, (int) $of->total, $of->since, Severity::LOW, $link, $isTheirs);
        }

        [, $differences] = $this->versions->next($company);
        $seen = array_filter($differences, static fn (Difference $one): bool => ProfileVersions::mayRead($reader, $company, $one));

        if ($seen !== []) {
            $since = collect([$facts->whereNotNull('decided_at')->max('decided_at'), StrategyBrand::query()->where('legal_entity_id', $company->id)->max('decided_at')])->filter()->min();
            $add('version', count($seen), $since ?? now(), Severity::MEDIUM, self::PAGE.'?tab=version', $mayDecide);
        }

        return $rows;
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = $ask->who->company;

        if (! $ask->who->isWritten()) {
            return null;
        }

        $title = Said::of('strategy_know.card.title');
        $facts = [];
        $made = StrategyProfileVersion::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->orderBy('version')->get();

        foreach ($made as $at => $version) {
            $on = $this->day($company, $version->approved_at);

            if ($on < $ask->days->startDate() || $on > $ask->days->endDate()) {
                continue;
            }

            $before = $at === 0 ? [] : ProfileVersions::sectionsOf($this->knowledge->at($made[$at - 1]));
            $needs = [];
            $sections = [];

            foreach (Difference::between($before, ProfileVersions::sectionsOf($this->knowledge->at($version))) as $one) {
                // That a limit was changed is told to whoever may read limits.
                $key = implode(',', $one->needs());
                $needs[$key] = $one->needs();
                $sections[$key][$one->section] = true;
            }

            foreach ($sections as $key => $changed) {
                if ($ask->reader !== null && array_filter($needs[$key], static fn (string $permission): bool => ! CompanyAuthority::holdsForEntity($ask->reader, $permission, (int) $company->id)) !== []) {
                    continue;
                }

                $facts[] = new BriefFact(Said::of('strategy_know.brief.version', [
                    'version' => (int) $version->version,
                    'sections' => [
                        'en' => implode(', ', array_map(static fn (string $one): string => (string) __('strategy_core.sections.'.$one, [], 'en'), array_keys($changed))),
                        'ar' => implode('، ', array_map(static fn (string $one): string => (string) __('strategy_core.sections.'.$one, [], 'ar'), array_keys($changed))),
                    ],
                ]), Severity::LOW, $on, needs: $needs[$key], link: self::PAGE.'?version='.$version->version);
            }
        }

        return $facts === [] ? BriefPart::nothingChanged('know', $title) : BriefPart::of('know', $title, $facts);
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $known = $this->knowledge->of($company);
        $seen = $known->without($reader);
        $how = $this->complete->of($company, $seen);

        return new PortfolioRow($company, [new PortfolioFact(
            'know.completeness', Said::of('strategy_know.card.completeness'),
            value: $known->isWritten() ? (string) $how['percent'] : null, whyNone: $known->isWritten() ? null : Said::of('strategy_know.card.not_written'),
            asOf: $how['made_on'] === null ? null : substr($how['made_on'], 0, 10), coverage: $known->isWritten() ? '100' : '0', link: self::PAGE,
        )], $seen->withheld !== []);
    }

    private function day(LegalEntity $company, mixed $at): string
    {
        return CarbonImmutable::parse($at)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString();
    }
}
