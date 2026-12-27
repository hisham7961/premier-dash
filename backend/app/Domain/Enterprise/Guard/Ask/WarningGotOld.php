<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Technology\KindsOfTrouble;
use App\Domain\Enterprise\Technology\Troubles;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\FabricIncident;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** Warnings of a source about security stand open longer than they should, the grave ones sooner. They are counted by how grave they are, and what is weak is not written here. */
final class WarningGotOld extends OverACompany
{
    protected const USUAL = ['days' => '30', 'urgent_days' => '7'];

    public function __construct(string $key, string $right, private readonly KindsOfTrouble $kinds, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        if (! $this->kinds->isAnyToldOf((int) $company->id, ['security'])) {
            return self::cannot('no_security');
        }

        $now = CarbonImmutable::now();
        $open = Troubles::of((int) $company->id, $this->clock->today($company)->utc(), $now, ['security'])->filter(static fn (FabricIncident $one): bool => in_array($one->state, ['open', 'watched'], true));
        $age = static fn (FabricIncident $one): int => (int) CarbonImmutable::parse($one->opened_at)->diffInDays($now);
        $name = static fn (FabricIncident $one): string => "warning:{$one->connect_source_id}:{$one->key}";
        $found = [];

        foreach ([['critical', 'high'], ['medium']] as $at => $grave) {
            $old = $open->filter(fn (FabricIncident $one): bool => in_array($one->severity, $grave, true) && $age($one) >= (int) $this->at($at === 0 ? 'urgent_days' : 'days'));

            $old = collect($this->stands()->stillToSay($old->values()->all(), $name));

            if ($old->isNotEmpty()) {
                $many = (int) $old->sum(static fn (FabricIncident $one): int => $one->count ?? 1);
                $oldest = (int) $old->max($age);
                $found[] = $this->found('warnings', ['n' => $many, 'days' => $oldest, 'severity' => self::say('severity.'.$grave[0])], $at === 0 ? Insight::URGENT : Insight::NOTABLE, ['days' => $oldest, 'number' => $many], $oldest, ['/enterprise/technology', ['view' => 'technology.risks']], 'warnings:'.$grave[0], Insight::UP,
                    happened: $old->map(static fn (FabricIncident $one): array => ['id' => $name($one), 'on' => null])->values()->all());
            }
        }

        return $found;
    }
}
