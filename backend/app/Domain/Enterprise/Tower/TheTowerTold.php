<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Raised\OfTheMoney;
use App\Domain\Enterprise\Tower\Raised\OfTheSources;
use App\Domain\Strategy\Contracts\AddsToABrief;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

/**
 * What the pages that were there before know of the connectivity center: a card for the money and one for the sources, and a
 * part of the brief. What the guardians found stands on those pages already and is not told a
 * second time from here. Where the center is off for a company it says nothing.
 */
final readonly class TheTowerTold implements AddsToABrief, TellsTheTower
{
    public function __construct(private EnterpriseSwitch $switch, private Container $container) {}

    public function cards(TowerAsk $ask): array
    {
        $company = $ask->who->company;

        if (! $this->isOpen($company, $ask->reader)) {
            return [];
        }

        return [$this->card($company, $ask->reader, 'money', OfTheMoney::class), $this->card($company, $ask->reader, 'sources', OfTheSources::class)];
    }

    public function speaksOf(LegalEntity $company): bool
    {
        return $this->switch->worksFor($company);
    }

    /** How much of it there is and what came of it. What it is about is read on its page, by whoever may. */
    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = $ask->who->company;

        if (! $this->speaksOf($company)) {
            return null;
        }

        [$id, $on] = [(int) $company->id, $ask->days->endDate()];
        $facts = [];
        $add = static function (string $key, int $number, string $severity, array $needs, string $link) use (&$facts, $on): void {
            $number > 0 && $facts[] = new BriefFact(Said::of('enterprise_tower.brief.'.$key, ['n' => $number]), $severity, $on, needs: [P::ENTERPRISE_VIEW, ...$needs], link: $link);
        };
        $cases = static fn () => FabricCase::query()->where('legal_entity_id', $id)->where('reason', 'discrepancy');
        $from = $ask->days->utcStart();
        $until = $ask->days->utcEndExclusive();
        $add('cases_new', $cases()->whereIn('state', [FabricCase::OPEN, FabricCase::REOPENED])->where('opened_at', '>=', $from)->where('opened_at', '<', $until)->count(), Severity::MEDIUM, [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY], '/enterprise/treasury?entity='.$id);
        $add('cases_late', $cases()->whereIn('state', [FabricCase::OPEN, FabricCase::REOPENED])->where('due_on', '<', $on)->count(), Severity::HIGH, [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY], '/enterprise/treasury?entity='.$id);
        $results = EnterpriseImprovement::query()->whateverItNeeds()->where('legal_entity_id', $id)->whereNotNull('outcome')
            // The day of a result is the day somebody else than whoever did it wrote it down.
            ->whereHas('values', static fn ($its) => $its->where('kind', EnterpriseValue::VERIFIED)->whereNull('ended_at')->where('written_at', '>=', $from)->where('written_at', '<', $until))
            ->get(['id', 'outcome', 'needs']);

        // The bad results are told like the good ones, and before them.
        foreach (['lost' => Severity::HIGH, 'nothing' => Severity::MEDIUM, 'won' => Severity::LOW] as $outcome => $severity) {
            $its = $results->where('outcome', $outcome);
            $add('improvements_'.$outcome, $its->count(), $severity, array_values(array_unique([P::ENTERPRISE_VIEW_OPERATIONS, ...array_merge(...$its->pluck('needs')->map(static fn (mixed $one): array => is_array($one) ? $one : [])->all())])), TowerPages::view('decisions', $id));
        }

        return $facts === [] ? BriefPart::nothingChanged('enterprise', Said::of('enterprise_tower.brief.title')) : BriefPart::of('enterprise', Said::of('enterprise_tower.brief.title'), $facts, true);
    }

    private function isOpen(LegalEntity $company, User $reader): bool
    {
        return $this->switch->isOnFor($company) && CompanyAuthority::holdsForEntity($reader, P::ENTERPRISE_VIEW, (int) $company->id);
    }

    /** @param  class-string<RaisesAlerts>  $engine */
    private function card(LegalEntity $company, User $reader, string $key, string $engine): TowerCard
    {
        /** @var RaisesAlerts $one */
        $one = $this->container->make($engine);
        $heard = $one->heard($reader, [(int) $company->id]);
        // What tells of one cause is one line on the page this leads to, and is counted once here.
        $open = (new AlertsTold(Alerts::together($heard->signals), [], [], 0))->standing();
        $high = count(array_filter($open, static fn (Alert $its): bool => Severity::rank($its->severity()) <= Severity::rank(Severity::HIGH)));
        $all = count($open) + $heard->behind;

        return new TowerCard('enterprise.'.$key, Said::of('enterprise_tower.cards.'.$key), match (true) {
            $heard->gaps !== [] => TowerCard::UNKNOWN,
            $high > 0 => TowerCard::ACT,
            $all > 0 => TowerCard::WATCH,
            default => TowerCard::GOOD,
        }, $heard->gaps[0] ?? Said::of('enterprise_tower.cards.'.$key.($all === 0 ? '_none' : '_some'), ['n' => $all, 'high' => $high]), count: $all, link: TowerPages::view('alerts', (int) $company->id));
    }
}
