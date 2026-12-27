<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Raised;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\GuardPages;
use App\Domain\Strategy\Said;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What the guardians found and nobody closed. Each is told by the guardian that saw it, and stays an incident of theirs. */
final readonly class OfTheGuardians implements RaisesAlerts
{
    public const KIND = 'guard.incident';

    /** Of which parts of the business they speak. */
    private const AREAS = [
        Guardians::REVENUE => 'commerce', Guardians::PROFIT => 'finance', Guardians::CUSTOMER => 'commerce', Guardians::INVENTORY => 'operations', Guardians::SUPPLIER => 'operations',
        Guardians::CASH => 'finance', Guardians::MARKET => 'strategy', Guardians::OPERATIONAL => 'operations',
        'sources' => 'technology', 'marketing' => 'marketing', 'commerce' => 'commerce', 'treasury' => 'finance', 'supply' => 'operations', 'technology' => 'technology', 'excellence' => 'operations', 'enterprise' => 'strategy',
    ];

    /** A subject that is one thing, and not a source or an article of which many things can be told. */
    private const NAMES_A_THING = '/^(?:account|payout|dispute|resource|charge|order|movement):/';

    /** What is written of an incident and shown with it. The rest of it is read on its own page. */
    private const READ = ['id', 'legal_entity_id', 'guardian', 'subject', 'severity', 'state', 'titled', 'told', 'confidence', 'opened_at', 'data_as_of', 'last_seen_at', 'quiet_until', 'holder_id', 'events'];

    public function __construct(private StrategySwitch $switch) {}

    public function from(): string
    {
        return 'guardians';
    }

    public function heard(User $reader, array $companies): Heard
    {
        $open = self::openTo($reader, $companies, $this->switch);
        $gaps = count($open) === count($companies) ? [] : [Said::of('enterprise_tower.gaps.guardians', ['n' => count($companies) - count($open)])];

        if ($open === []) {
            return new Heard(gaps: $gaps);
        }

        $found = StrategyIncident::query()->whereIn('legal_entity_id', $open)->whereIn('state', [...StrategyIncident::LIVE, ...StrategyIncident::PUT_OFF])->toBase()->get(self::READ);
        $hidden = StrategyIncident::query()->whateverItNeeds()->whereIn('legal_entity_id', $open)->whereIn('state', StrategyIncident::LIVE)->count()
            - $found->filter(static fn (object $one): bool => in_array($one->state, StrategyIncident::LIVE, true))->count();
        $hidden > 0 && $gaps[] = Said::of('enterprise_tower.gaps.closed', ['n' => $hidden]);
        $ways = $found->isEmpty() ? [] : StrategyRemedy::query()->whereIn('legal_entity_id', $open)->whereIn('state', [StrategyRemedy::OFFERED, StrategyRemedy::WAITING, StrategyRemedy::APPROVED])->whereIn('incident_id', $found->pluck('id'))
            ->orderByDesc('rank')->toBase()->pluck('effort', 'incident_id');

        return new Heard($found->map(static fn (object $one): Signal => self::signal($one, $ways[$one->id] ?? null))->values()->all(), $gaps);
    }

    /**
     * Where the center of the guardians is on and open to this reader. It has a door of its own.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public static function openTo(User $reader, array $companies, StrategySwitch $switch): array
    {
        return array_values(array_filter($companies, static fn (int $one): bool => $switch->isOnFor($one) && CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, $one)));
    }

    private static function signal(object $one, ?string $effort): Signal
    {
        $company = (int) $one->legal_entity_id;
        $events = array_filter(array_column(json_decode((string) ($one->events ?? '[]'), true) ?? [], 'id'), is_string(...));
        $sure = json_decode((string) $one->confidence, true)['level'] ?? null;

        return new Signal(
            'guardians', self::KIND, (int) $one->id, $company, $one->severity,
            match ($one->state) {
                StrategyIncident::TAKEN => Signal::TAKEN,
                StrategyIncident::OPEN => Signal::OPEN,
                default => Signal::PUT_OFF,
            },
            CarbonImmutable::parse($one->opened_at, 'UTC')->toDateString(),
            static fn (): array => ['title' => self::two($one->titled), 'says' => self::two($one->told)],
            GuardPages::INCIDENTS.'/'.$one->id.'?entity='.$company,
            [...array_values($events), ...preg_match(self::NAMES_A_THING, (string) $one->subject) === 1 ? [(string) $one->subject] : []],
            [self::AREAS[$one->guardian] ?? 'operations'],
            holder: $one->holder_id === null ? null : (int) $one->holder_id, sure: $sure === 'unknown' ? null : $sure,
            asOf: CarbonImmutable::parse($one->data_as_of ?? $one->last_seen_at, 'UTC')->toIso8601String(), effort: $effort, until: $one->quiet_until,
        );
    }

    private static function two(string $kept): Said
    {
        $words = json_decode($kept, true) ?? [];

        return Said::of('enterprise_tower.as_told', ['what' => ['en' => (string) ($words['en'] ?? ''), 'ar' => (string) ($words['ar'] ?? '')]]);
    }
}
