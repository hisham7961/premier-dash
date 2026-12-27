<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Continuity\Outage;
use App\Domain\Enterprise\Continuity\Outages;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;

/**
 * A service that is watched is told to be down now. One that is not watched any more is not down: nobody knows how it
 * is, that is told as what could not be judged, and the source behind it is asked about by the guardian of the sources.
 */
final class ServiceIsDown extends OverACompany
{
    protected const USUAL = ['at_most' => '5'];

    public function __construct(string $key, string $right, private readonly Outages $outages, private readonly TellsHowFarASourceGoes $reach)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $id = (int) $company->id;
        $watching = array_filter($this->reach->among([$id]), static fn (Covered $one): bool => in_array($one->dataset, Outages::WATCHING, true) && $one->state !== Covered::NOT_READ);

        if ($watching === []) {
            return self::cannot('not_watched');
        }

        $all = $this->outages->of([$id]);
        $subject = static fn (Outage $one): string => mb_substr(Outages::keyOf($one->source, (string) ($one->service ?? $one->name)), 0, 180);
        // One whose watching fell silent did not come back by that.
        $this->leftUnknown(...array_map($subject, array_values(array_filter($all, static fn (Outage $one): bool => ! $one->isDown()))));
        $down = array_values(array_filter($all, static fn (Outage $one): bool => $one->isDown()));

        if ($down === [] && ($all !== [] || ! array_any($watching, Outages::goesOn(...)))) {
            return self::cannot('silence', ['n' => max(1, count($all))]);
        }

        return array_map(fn (Outage $one): Insight => $this->found('service', ['name' => $one->name, 'since' => $one->since?->setTimezone('UTC')->format('Y-m-d') ?? '', 'severity' => self::say('severity.'.($one->severity ?? 'unknown'))], in_array($one->severity, ['critical', 'high'], true) ? Insight::URGENT : Insight::NOTABLE,
            ['since' => $one->since?->toIso8601String(), 'severity' => $one->severity], ['critical' => 4, 'high' => 3, 'medium' => 2][$one->severity ?? ''] ?? 1, ['/enterprise/excellence', ['view' => 'excellence.continuity']], $subject($one), Insight::DOWN,
            happened: [['id' => 'down:'.($one->since?->utc()->toIso8601String() ?? ''), 'on' => null]]), array_slice($down, 0, (int) $this->at('at_most')));
    }
}
