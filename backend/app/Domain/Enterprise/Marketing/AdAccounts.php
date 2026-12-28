<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Fabric\Contracts\Covered as Read;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The advertising accounts of the companies in view, and how far what each told can be used. */
final readonly class AdAccounts
{
    /** Longer ago a day is not corrected any more, whatever the platform forgot to say of it. */
    private const CORRECTED_FOR = 35;

    /** Where a platform never says which days are final, the last ones are not taken for it. */
    private const SETTLES_IN = 2;

    public function __construct(private SaysHowFarItIsRead $reach, private TellsHowFarASourceGoes $runs, private EntityClock $clock) {}

    /**
     * @param  list<int>  $companies
     * @return array<int, stdClass> by the number of the source: id, company, name, provider, currency, zone, from, to, final (the last day that stands)
     */
    public function of(array $companies): array
    {
        sort($companies);

        return ReadOnce::of('advertising accounts of '.implode(',', $companies), function () use ($companies): array {
            $reach = array_column(array_map(static fn (Reach $one): array => ['source' => $one->source, 'its' => $one], $this->reach->of($companies, 'ad_days')), 'its', 'source');
            $today = BusinessTime::today();
            $open = DB::table('fabric_ad_days')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->where('on_day', '>=', $today->subDays(self::CORRECTED_FOR)->toDateString())
                ->groupBy('connect_source_id')->selectRaw('connect_source_id as source, min(on_day) filter (where is_final = false)::text as since, bool_and(is_final is null) as is_silent')->get()->keyBy('source');

            return DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->whereIn('s.legal_entity_id', $companies)->whereIn('s.id', array_keys($reach))
                ->orderBy('s.name')->orderBy('s.id')->get(['s.id', 's.legal_entity_id as company', 's.name', 'a.provider', 's.currency', 's.zone'])
                ->map(static function (stdClass $one) use ($reach, $open, $today): stdClass {
                    $its = $reach[(int) $one->id];
                    [$one->id, $one->company, $one->currency] = [(int) $one->id, (int) $one->company, $one->currency === null ? null : trim($one->currency)];
                    [$one->from, $one->to] = $its->isNothingYet() ? [null, null] : [$its->from, min($its->to, $today->subDay()->toDateString())];
                    $told = $open[$one->id] ?? null;
                    $one->final = match (true) {
                        $one->to === null => null,
                        $told?->since !== null => min($one->to, CarbonImmutable::parse($told->since)->subDay()->toDateString()),
                        $told?->is_silent === true => min($one->to, $today->subDays(self::SETTLES_IN + 1)->toDateString()),
                        default => $one->to,
                    };

                    return $one;
                })->keyBy('id')->all();
        });
    }

    /**
     * That a day of some of these accounts is not the day of their company, wherever the two are held against each other. A
     * zone by another name with the same hours is no other day.
     *
     * @param  list<int>  $companies
     */
    public function onAnotherClock(array $companies): ?Said
    {
        $accounts = array_filter($this->of($companies), static fn (stdClass $one): bool => trim((string) $one->zone) !== '');
        $its = LegalEntity::query()->with('jurisdiction')->findMany(array_unique(array_column($accounts, 'company')))->mapWithKeys(fn (LegalEntity $one): array => [(int) $one->id => $this->clock->zoneOf($one)['zone']]);
        $hours = static fn (string $zone): array => array_map(static fn (int $month): int => (int) CarbonImmutable::create(BusinessTime::today()->year, $month, 1, 0, 0, 0, $zone)->utcOffset(), [1, 7]);
        $names = array_column(array_filter($accounts, static fn (stdClass $one): bool => isset($its[$one->company]) && $hours($one->zone) !== $hours($its[$one->company])), 'name');

        return $names === [] ? null : Said::of('enterprise_marketing.elsewhere.other_days', ['names' => implode(', ', $names)]);
    }

    /** The key of a thing as the figures are divided by it: the source and what the source calls it. @return array{0: int, 1: string} */
    public static function apart(int|string $key): array
    {
        [$source, $of] = explode(':', (string) $key, 2) + [1 => ''];

        return [(int) $source, $of];
    }

    /**
     * How far the companies' sources carry an answer, dataset by dataset. A company without any is named as missing, for
     * a page about several must not pass over it in silence.
     *
     * @param  list<int>  $companies
     * @return list<Covered>
     */
    public function coverage(array $companies, string ...$datasets): array
    {
        $runs = $this->runs->among($companies);
        $found = [];

        $this->reach->ahead($companies, $datasets);

        foreach ($datasets as $dataset) {
            $read = array_column(array_map(static fn (Read $one): array => ['source' => $one->source, 'its' => $one], array_filter($runs, static fn (Read $one): bool => $one->dataset === $dataset)), 'its', 'source');
            $heard = [];

            foreach ($this->reach->of($companies, $dataset) as $one) {
                $its = $read[$one->source] ?? null;
                $heard[$one->company] = true;
                $state = match (true) {
                    $one->isNothingYet() => Covered::UNAVAILABLE,
                    $its !== null && in_array($its->state, [Read::HOLES, Read::PARTIAL], true) => Covered::PARTIAL,
                    $its !== null && in_array($its->state, [Read::LATE, Read::HALTED], true) => Covered::STALE,
                    default => Covered::COMPLETE,
                };
                $found[] = new Covered($one->company, $dataset, $one->source, Said::of('enterprise_marketing.coverage.told_by', ['what' => ['en' => __('enterprise_marketing.datasets.'.$dataset, [], 'en'), 'ar' => __('enterprise_marketing.datasets.'.$dataset, [], 'ar')], 'source' => $one->name]),
                    $state, $one->isNothingYet() || $one->from < '1980-01-01' ? null : $one->from, $one->isNothingYet() ? null : $one->to, $its?->wholeAt, why: $state === Covered::COMPLETE ? null : Said::of('enterprise_marketing.coverage.'.($one->isNothingYet() ? 'never' : $state)));
            }

            foreach (array_diff($companies, array_keys($heard)) as $silent) {
                $found[] = new Covered($silent, $dataset, null, Said::of('enterprise_marketing.datasets.'.$dataset), Covered::UNAVAILABLE, why: Said::of('enterprise_marketing.coverage.nobody_'.$dataset));
            }
        }

        return $found;
    }
}
