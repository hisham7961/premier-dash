<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Enterprise\Value\Links;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;
use App\Models\User;

/** One leak as its page tells it: what was expected and why, what is there, what makes it right or what is missing to say, and what may be done. */
final readonly class LeakTold
{
    /** What a finder may have seen, in the order it is read. Anything else of the evidence stays inside. */
    private const array EVIDENCE = ['number', 'said', 'state', 'way', 'delivered', 'returned', 'invoiced', 'credited', 'price', 'reduction', 'bills', 'code', 'value', 'ended', 'percent', 'payments', 'where', 'grace', 'read_until', 'by'];

    private const array AMOUNTS = ['returned', 'invoiced', 'credited', 'price', 'reduction'];

    public function __construct(private Links $links, private WhatWasPromisedUs $promised) {}

    public static function kind(string $kind): Said
    {
        return Said::of((in_array($kind, FabricCase::KINDS, true) ? 'enterprise_ties.kinds.' : 'enterprise_assure.kinds.').$kind);
    }

    public static function page(EnterpriseLeak $one): string
    {
        return self::at((int) $one->id, (int) $one->legal_entity_id);
    }

    public static function at(int $id, int $company): string
    {
        return '/enterprise/leaks/'.$id.'?entity='.$company;
    }

    /** @return array<string, mixed> */
    public function one(EnterpriseLeak $its, User $reader): array
    {
        $company = (int) $its->legal_entity_id;
        $follows = ($held = $this->links->holderOf($company, EnterpriseImprovementLink::LEAK, (int) $its->id)) === null ? null : EnterpriseImprovement::query()->where('legal_entity_id', $company)->find($held);
        $waits = $its->approval_id !== null && $its->approval()->first()?->status === Approval::PENDING;
        $holds = static fn (string $right): bool => CompanyAuthority::holdsForEntity($reader, $right, $company);
        $money = static fn (?string $amount): Metric => $amount === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok(Money::fromDatabase($amount, $its->money()));

        return [
            'id' => (int) $its->id, 'kind' => $its->kind, 'title' => self::kind($its->kind), 'place' => LeakKinds::placeOf($its->kind), 'about' => ['kind' => $its->about_kind, 'key' => $its->about_key, 'source' => $its->connectSource()->first()?->name, 'period' => $its->period === '' ? null : $its->period],
            'state' => $its->state, 'reason' => $its->reason, 'expected' => $money($its->expected), 'observed' => $money($its->observed), 'exposure' => $money($its->exposure), 'suspected' => $its->suspected === null ? null : $money($its->suspected), 'recovered' => $its->suspected === null ? null : $money($its->recovered ?? '0'),
            'evidence' => $this->evidence($its, $reader), 'on_day' => $its->on_day->toDateString(), 'due_on' => $its->due_on?->toDateString(), 'suspected_at' => $its->suspected_at?->toIso8601ZuluString(), 'moved_at' => $its->moved_at->toIso8601ZuluString(), 'closed_at' => $its->closed_at?->toIso8601ZuluString(),
            // That somebody follows it is told, and what exactly only to whoever may read that.
            'followed' => $held === null ? null : ['title' => $follows === null ? null : ImprovementTold::title($follows), 'stage' => $follows?->stage, 'link' => $follows === null ? null : Improvements::page($follows)],
            'waits' => $waits ? RequestsOfTheCenter::page((int) $its->approval_id, (int) $its->legal_entity_id, $reader) : null, 'accepted_by' => $its->acceptedBy()->first()?->name, 'why' => $its->why, 'lock_version' => (int) $its->lock_version,
            'may' => [
                ...($its->state === EnterpriseLeak::OPEN && $held === null && $holds(P::ENTERPRISE_IMPROVE) && $holds(P::ENTERPRISE_VIEW_OPERATIONS) ? ['follow'] : []),
                ...($its->state === EnterpriseLeak::OPEN && ! $waits && $holds(P::ENTERPRISE_RECONCILE) ? ['accept'] : []),
            ],
        ];
    }

    /** @return list<array{label: Said, value: mixed}> */
    private function evidence(EnterpriseLeak $its, User $reader): array
    {
        $told = [];

        foreach (self::EVIDENCE as $key) {
            $value = $its->evidence[$key] ?? null;
            // A contract is named to whoever may open it today, and not as it was when the money was looked for.
            $key === 'where' && $value !== null && $value = $this->promised->said((string) $value, $reader);

            if ($value === null) {
                continue;
            }

            $told[] = ['label' => Said::of('enterprise_assure.evidence.'.$key), 'value' => match (true) {
                in_array($key, self::AMOUNTS, true) => Metric::ok(Money::fromDatabase((string) $value, $its->money())),
                $key === 'by' => Said::of('enterprise_assure.by.'.$value),
                default => Said::of('enterprise_assure.as_told', ['what' => (string) $value]),
            }];
        }

        return $told;
    }
}
