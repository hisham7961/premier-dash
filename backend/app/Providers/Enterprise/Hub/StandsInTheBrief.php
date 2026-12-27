<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Hub;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\WhatFollows;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Said;
use App\Models\FabricEvent;
use Carbon\CarbonImmutable;

/** What happened at the sources stands in the brief of these days, where the company chose that it does: how often of each kind, the gravest first. */
final readonly class StandsInTheBrief implements SpeaksInABrief
{
    public const SECTION = 'happened';

    private const MOST = 6;

    private const AS = [FabricEvent::INFO => Severity::LOW, FabricEvent::NOTICE => Severity::LOW, FabricEvent::WARNING => Severity::MEDIUM, FabricEvent::CRITICAL => Severity::HIGH];

    public function __construct(private WhatFollows $follows, private SaysWhetherToRead $switch, private EntityClock $clock) {}

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = $ask->who->company;

        if ($this->switch->whyNot((int) $company->id) === 'off') {
            return null;
        }

        $kinds = $this->follows->kindsWith(WhatFollows::BRIEF);
        $zone = $this->clock->zoneOf($company)['zone'];
        $facts = [];

        // By the day it happened. One that was learned of later stands in the brief of its own day and is found on the page.
        $all = $kinds === [] ? [] : FabricEvent::query()->whereIn('type', $kinds)->where('occurred_at', '>=', $ask->days->utcStart())->where('occurred_at', '<', $ask->days->utcEndExclusive())
            ->toBase()->selectRaw('type, severity, count(*) as many, max(occurred_at) as last')->groupBy('type', 'severity')->get()->all();
        $rules = $this->follows->rules();
        $grave = array_flip(FabricEvent::SEVERITIES);
        $all = array_filter($all, static fn (object $one): bool => $grave[$one->severity] >= $grave[$rules[$one->type]['from']]);
        usort($all, static fn (object $a, object $b): int => [$grave[$b->severity], $b->last, $a->type] <=> [$grave[$a->severity], $a->last, $b->type]);

        foreach (array_slice($all, 0, $ask->most(self::MOST)) as $one) {
            $facts[] = new BriefFact(
                Said::of('enterprise_hub.brief.of_a_kind', ['what' => EventType::names($one->type), 'count' => (int) $one->many]), self::AS[$one->severity], CarbonImmutable::parse($one->last)->setTimezone($zone)->toDateString(),
                needs: array_values(array_filter([Permissions::ENTERPRISE_VIEW, EventType::of($one->type)->needs()])), link: '/enterprise/events?companies='.$company->id.'&type='.$one->type, matter: 'happened:'.$one->type,
            );
        }

        return $facts === [] ? null : BriefPart::of(self::SECTION, Said::of('enterprise_hub.brief.title'), $facts);
    }
}
