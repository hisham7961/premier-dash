<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Raised;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\PutOffHere;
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
    private const READ = ['id', 'legal_entity_id', 'guardian', 'subject', 'severity', 'state', 'titled', 'told', 'confidence', 'opened_at', 'data_as_of', 'last_seen_at', 'quiet_until', 'holder_id', 'events', 'parts'];

    /** What one guardian sees of an incident that is not open to this reader as a whole. */
    public const PART = 'guard.part';

    /** So many of those are looked through, as the page of the guardians does. */
    private const PARTS = 200;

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
        $parts = $hidden > 0 ? self::inPart($reader, $open, $found->pluck('id')->all()) : [];
        $hidden -= count(array_unique(array_map(static fn (Signal $one): int => $one->record, $parts)));
        $hidden > 0 && $gaps[] = Said::of('enterprise_tower.gaps.closed', ['n' => $hidden]);
        $ways = $found->isEmpty() ? [] : StrategyRemedy::query()->whereIn('legal_entity_id', $open)->whereIn('state', [StrategyRemedy::OFFERED, StrategyRemedy::WAITING, StrategyRemedy::APPROVED])->whereIn('incident_id', $found->pluck('id'))
            ->orderByDesc('rank')->toBase()->pluck('effort', 'incident_id');

        return new Heard([...$found->flatMap(static fn (object $one): array => self::signals($one, $ways[$one->id] ?? null, $reader))->values()->all(), ...$parts], $gaps);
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

    /** @return list<Signal> the matter, and beside it what each other guardian sees of it whose figures the reader may see */
    private static function signals(object $one, ?string $effort, User $reader): array
    {
        $all = $one->parts === null ? [] : json_decode($one->parts, true);
        [$titled, $told] = [json_decode((string) $one->titled, true), json_decode((string) $one->told, true)];
        // It is told in the words of one of them, who need not be the one who found it first.
        $teller = $all === [] ? $one->guardian : array_find_key($all, static fn (array $part): bool => $part['titled'] == $titled && $part['told'] == $told) ?? $one->guardian;
        $whole = self::signal($one, $teller, $effort);

        return [$whole, ...array_values(array_map(
            static fn (string $guardian, array $part): Signal => self::part($part, $guardian, self::KIND, (int) $one->id, $whole),
            array_keys($its = array_filter(array_diff_key($all, [$teller => true]), static fn (array $part): bool => ! ($part['gone'] ?? false) && self::holds($reader, $part, $whole->company))), $its,
        ))];
    }

    /**
     * Whoever may not see all of a matter may still see the part of a guardian whose figures they hold, and nothing else of it.
     *
     * @param  list<int>  $open
     * @param  list<int>  $whole
     * @return list<Signal>
     */
    private static function inPart(User $reader, array $open, array $whole): array
    {
        $off = PutOffHere::of($reader, $open);
        $found = StrategyIncident::query()->whateverItNeeds()->whereIn('legal_entity_id', $open)->whereIn('state', StrategyIncident::LIVE)->whereNotNull('parts')->whereKeyNot($whole)
            ->orderByDesc('last_changed_at')->limit(self::PARTS)->toBase()->get(['id', 'legal_entity_id', 'opened_at', 'parts']);
        $signals = [];

        foreach ($found as $one) {
            foreach (json_decode($one->parts, true) as $guardian => $part) {
                if (! ($part['gone'] ?? false) && self::holds($reader, $part, (int) $one->legal_entity_id)) {
                    $signals[] = self::part($part, $guardian, self::PART, (int) $one->id, null, $one, $off);
                }
            }
        }

        return $signals;
    }

    /** @param  array<string, mixed>  $part */
    private static function holds(User $reader, array $part, int $company): bool
    {
        return array_all($part['needs'], static fn (string $one): bool => CompanyAuthority::holdsForEntity($reader, $one, $company));
    }

    /** @param  array<string, mixed>  $part */
    private static function part(array $part, string $guardian, string $kind, int $record, ?Signal $whole, ?object $of = null, ?PutOffHere $off = null): Signal
    {
        $company = $whole->company ?? (int) $of->legal_entity_id;
        $until = $whole === null ? $off?->until($company, $kind, $record, $part['severity']) : $whole->until;
        $sure = $part['confidence']['level'] ?? null;

        return new Signal(
            Signal::GUARDIAN.$guardian, $kind, $record, $company, $part['severity'], $whole->state ?? ($until === null ? Signal::OPEN : Signal::PUT_OFF), $whole->since ?? CarbonImmutable::parse($of->opened_at, 'UTC')->toDateString(),
            static fn (): array => ['title' => self::said($part['titled']), 'says' => self::said($part['told'])], $whole->link ?? GuardPages::ALL.'?entity='.$company, $whole === null ? [self::KIND.':'.$record] : [],
            [self::AREAS[$guardian] ?? 'operations'], holder: $whole?->holder, sure: $sure === 'unknown' ? null : $sure, asOf: $part['data_as_of'] ?? $part['at'], until: $until,
        );
    }

    private static function signal(object $one, string $teller, ?string $effort): Signal
    {
        $company = (int) $one->legal_entity_id;
        $events = array_filter(array_column(json_decode((string) ($one->events ?? '[]'), true) ?? [], 'id'), is_string(...));
        $sure = json_decode((string) $one->confidence, true)['level'] ?? null;

        return new Signal(
            Signal::GUARDIAN.$teller, self::KIND, (int) $one->id, $company, $one->severity,
            match ($one->state) {
                StrategyIncident::TAKEN => Signal::TAKEN,
                StrategyIncident::OPEN => Signal::OPEN,
                default => Signal::PUT_OFF,
            },
            CarbonImmutable::parse($one->opened_at, 'UTC')->toDateString(),
            static fn (): array => ['title' => self::two($one->titled), 'says' => self::two($one->told)],
            GuardPages::INCIDENTS.'/'.$one->id.'?entity='.$company,
            [...array_values($events), ...preg_match(self::NAMES_A_THING, (string) $one->subject) === 1 ? [(string) $one->subject] : []],
            [self::AREAS[$teller] ?? 'operations'],
            holder: $one->holder_id === null ? null : (int) $one->holder_id, sure: $sure === 'unknown' ? null : $sure,
            asOf: CarbonImmutable::parse($one->data_as_of ?? $one->last_seen_at, 'UTC')->toIso8601String(), effort: $effort, until: $one->quiet_until,
        );
    }

    private static function two(string $kept): Said
    {
        return self::said(json_decode($kept, true) ?? []);
    }

    /** @param  array<string, string>  $words */
    private static function said(array $words): Said
    {
        return Said::of('enterprise_tower.as_told', ['what' => ['en' => (string) ($words['en'] ?? ''), 'ar' => (string) ($words['ar'] ?? '')]]);
    }
}
