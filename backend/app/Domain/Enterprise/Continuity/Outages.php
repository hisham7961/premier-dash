<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Models\ConnectSource;
use App\Models\EnterpriseEssential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What is down now, and of what nobody knows. Down is only what was reported down by a watching that still works. Where the
 * watching or the reading ended, the last word it said is not today's: that is told as unknown and to be looked at.
 */
final readonly class Outages
{
    /** Something watched within these days and not any more is asked about. What was given up long ago is not. */
    public const WATCHED_LATELY = 30;

    /** What a source tells of its services: what its checks found, and what was reported. */
    public const WATCHING = ['service_checks', 'incidents'];

    /** A list somebody brought is watching for so many seconds after its last day, and a paper of the past after that. */
    private const BROUGHT_LASTS = 86400;

    private const MOST = 200;

    public function __construct(private TellsHowFarASourceGoes $reach) {}

    /** Whether what is told of a source is of now: it is read whole or nearly, and it goes on. */
    public static function goesOn(Covered $reach): bool
    {
        return in_array($reach->state, [Covered::WHOLE, Covered::HOLES], true) && ($reach->why !== 'brought_by_hand' || ($reach->lag !== null && $reach->lag <= self::BROUGHT_LASTS));
    }

    public static function keyOf(int $source, string $service): string
    {
        return mb_substr("service:{$source}:{$service}", 0, 220);
    }

    /**
     * @param  list<int>  $companies
     * @return list<Outage> down first, then what nobody knows
     */
    public function of(array $companies): array
    {
        $things = EnterpriseEssential::query()->whereIn('legal_entity_id', $companies)->where('state', EnterpriseEssential::STANDS)->get(['id', 'legal_entity_id', 'kind', 'key', 'connect_source_id'])->groupBy('legal_entity_id')->map(static fn ($its) => $its->keyBy('key'));
        $open = [...$this->reported($companies, $things), ...$this->silent($companies, $things)];
        $reported = [];

        foreach ($open as $one) {
            // A service that was reported and is not watched any more is one thing to look at and not two.
            $reported[$one->source.'|'.$one->service] ??= $one;
        }

        usort($reported, static fn (Outage $a, Outage $b): int => [$b->isDown(), $a->since?->getTimestamp()] <=> [$a->isDown(), $b->since?->getTimestamp()]);

        return $reported;
    }

    /** @return list<Outage> */
    private function reported(array $companies, mixed $things): array
    {
        $rows = DB::table('fabric_incidents as i')->join('connect_sources as s', static fn ($on) => $on->on('s.id', '=', 'i.connect_source_id')->on('s.legal_entity_id', '=', 'i.legal_entity_id'))
            ->whereIn('i.legal_entity_id', $companies)->where('i.kind', 'outage')->whereIn('i.state', ['open', 'watched', 'unknown'])->whereNull('i.closed_at')->whereNull('i.gone_at')->orderByDesc('i.opened_at')->orderByDesc('i.id')->limit(self::MOST)
            ->get(['i.legal_entity_id', 'i.connect_source_id', 'i.service_key', 'i.key', 'i.severity', 'i.state', 'i.opened_at', 's.name as source_name', 's.key as source_key', 's.state as source_state']);
        $watched = [];

        return $rows->map(function (object $one) use (&$watched, $things): Outage {
            $source = (int) $one->connect_source_id;
            $reach = $watched[$source] ??= $this->reach->of($source, 'incidents');
            $isWatched = $one->source_state === ConnectSource::GIVEN && self::goesOn($reach);
            $isDown = $isWatched && $one->state !== 'unknown';
            $service = $one->service_key;
            $its = $things[(int) $one->legal_entity_id] ?? null;

            return new Outage((int) $one->legal_entity_id, $source, $service, (string) ($service ?? $one->source_name ?? $one->source_key), $isDown ? Outage::DOWN : Outage::UNKNOWN,
                $isWatched ? CarbonImmutable::parse($one->opened_at) : $reach->to ?? $reach->toldAt, $isWatched || $one->state === 'unknown' ? Outage::NOT_SAID : Outage::WAS_DOWN, $one->severity, self::thing($its, $source, $service));
        })->all();
    }

    /** @return list<Outage> */
    private function silent(array $companies, mixed $things): array
    {
        $found = [];

        foreach ($companies as $company) {
            $its = $things[$company] ?? null;
            $lost = [];
            $goesOn = [];

            foreach ($this->reach->among([$company]) as $reach) {
                if (in_array($reach->state, [Covered::LATE, Covered::HALTED, Covered::PARTIAL], true) || (in_array($reach->dataset, self::WATCHING, true) && $reach->state !== Covered::NEVER && $reach->state !== Covered::NOT_READ && ! self::goesOn($reach))) {
                    $lost[$reach->source][$reach->dataset] = $reach;
                } elseif (in_array($reach->state, [Covered::WHOLE, Covered::HOLES], true)) {
                    $goesOn[$reach->source][$reach->dataset] = true;
                }
            }

            foreach ($lost as $source => $reaches) {
                // Its services are not watched where their checks ended. Where only the reports are late the checks go on, and that is said of the source and of no service.
                if (isset($reaches['incidents'], $goesOn[$source]['service_checks'])) {
                    $found[] = new Outage($company, $source, null, (string) DB::table('connect_sources')->where('legal_entity_id', $company)->where('id', $source)->value(DB::raw('coalesce(name, key)')), Outage::UNKNOWN, $reaches['incidents']->to, Outage::ONLY_CHECKED, thing: self::thing($its, $source, null));

                    continue;
                }

                $isWatching = array_find(self::WATCHING, static fn (string $one): bool => isset($reaches[$one]));
                $names = $isWatching === null ? collect() : DB::table('fabric_service_checks')->where('legal_entity_id', $company)->where('connect_source_id', $source)->whereNull('gone_at')->where('on_day', '>=', now()->subDays(self::WATCHED_LATELY)->toDateString())
                    ->groupBy('service_key')->orderBy('service_key')->limit(self::MOST)->get(['service_key', DB::raw('max(name) as name'), DB::raw('max(on_day) as last')]);

                foreach ($names as $one) {
                    $found[] = new Outage($company, $source, $one->service_key, (string) ($one->name ?? $one->service_key), Outage::UNKNOWN, $reaches[$isWatching]->to ?? CarbonImmutable::parse($one->last), thing: self::thing($its, $source, $one->service_key));
                }

                $thing = $its?->first(static fn (EnterpriseEssential $one): bool => (int) $one->connect_source_id === $source && $one->key === 'source:'.$source);

                // Of a source that goes on telling something, one kind of rows that is late is no sign of anything.
                if ($thing !== null && $names->isEmpty() && ! isset($goesOn[$source])) {
                    $first = array_reduce($reaches, static fn (?Covered $first, Covered $one): Covered => $first === null || ($one->to !== null && ($first->to === null || $one->to->greaterThan($first->to))) ? $one : $first);
                    $found[] = new Outage($company, $source, null, '', Outage::UNKNOWN, $first->to, thing: (int) $thing->id);
                }
            }
        }

        return $found;
    }

    private static function thing(mixed $things, int $source, ?string $service): ?int
    {
        $its = $things === null ? null : ($service === null ? null : $things->get(self::keyOf($source, $service))) ?? ($service === null ? $things->get('source:'.$source) : null);

        return $its === null ? null : (int) $its->id;
    }
}
