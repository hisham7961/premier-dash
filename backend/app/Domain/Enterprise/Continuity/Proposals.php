<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Reconcile\OneAtATime;
use App\Models\ConnectSource;
use App\Models\EnterpriseDependency;
use App\Models\EnterpriseEssential;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * What the center knows already of what a company hangs on, put to a person as a question: its sources, the carriers and
 * suppliers of its figures, the services that are watched. What somebody dropped is not asked about again, and what
 * somebody said of a thing is not written over; only a share that came from figures is brought up to date.
 */
final readonly class Proposals
{
    /** A supplier with less than this of the purchases, in percent, is not asked about. Whoever thinks otherwise writes it down. */
    public const LEAST_OF_THE_PURCHASES = 5;

    private const WATCHED_LATELY = 90;

    public function __construct(private HowMuch $howMuch, private EntityClock $clock) {}

    /** @return int how many things are new */
    public function look(LegalEntity $company): int
    {
        $today = $this->clock->today($company);
        [$shares, $complete] = $this->howMuch->read($company, $today);
        $found = [...$this->sources($company, $shares), ...self::fromFigures($shares), ...self::watched((int) $company->id, $today->subDays(self::WATCHED_LATELY)->toDateString())];

        return DB::transaction(function () use ($company, $found, $today, $shares, $complete): int {
            OneAtATime::in((int) $company->id);
            $new = 0;
            $work = [];

            foreach ($found as $one) {
                $thing = $this->keep($company, $one, HowMuch::span($today));
                $new += (int) $thing->wasRecentlyCreated;

                if ($thing->wasRecentlyCreated && $one['needed_by'] !== null) {
                    $by = $work[$one['needed_by']] ??= $this->work($company, $one['needed_by']);
                    EnterpriseDependency::query()->firstOrCreate(
                        ['legal_entity_id' => $company->id, 'essential_id' => $by->id, 'on_essential_id' => $thing->id, 'how' => EnterpriseDependency::NEEDS], ['state' => EnterpriseEssential::PROPOSED, 'told_by' => 'center'],
                    );
                }
            }

            self::bringUpToDate($company, $shares, $complete, HowMuch::span($today));

            return $new;
        });
    }

    /**
     * What went by those that were not found this time, whether they are proposed or not: nothing, where every part of the whole is
     * known, and otherwise nobody knows. A share of an earlier look is never left standing beside those of today.
     *
     * @param  array<string, array{amount: mixed, share: string, is_estimated: bool, name: string}>  $shares
     * @param  array<string, bool>  $complete  the wholes of which every part is known, and whether each is estimated
     * @param  array{from: string, to: string}  $days
     */
    private static function bringUpToDate(LegalEntity $company, array $shares, array $complete, array $days): void
    {
        foreach (EnterpriseEssential::query()->where('legal_entity_id', $company->id)->where('share_basis', EnterpriseEssential::FIGURE)->lockForUpdate()->get() as $one) {
            $now = $shares[HowMuch::keyOf($one)] ?? null;
            $one->forceFill($now !== null || isset($complete[$one->share_of])
                ? ['share' => $now['share'] ?? '0', 'is_share_estimated' => $now['is_estimated'] ?? $complete[$one->share_of], 'share_from' => $days['from'], 'share_to' => $days['to']]
                : ['share_of' => null, 'share' => null, 'share_basis' => null, 'is_share_estimated' => false, 'share_from' => null, 'share_to' => null])->save();
        }
    }

    /**
     * @param  array<string, array{amount: mixed, share: string, is_estimated: bool, name: string}>  $shares
     * @return list<array{kind: string, key: string, name: string, source: ?int, needed_by: ?string, share_of: ?string, share: ?string, is_estimated: bool}>
     */
    private function sources(LegalEntity $company, array $shares): array
    {
        return ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->whereIn('kind', array_keys(UsualWork::OF_A_SOURCE))->orderBy('id')->get()
            ->map(static function (ConnectSource $one) use ($shares): array {
                [$kind, $work] = UsualWork::OF_A_SOURCE[$one->kind];
                $of = ['store' => 'sales', 'payer' => 'payments'][$kind] ?? null;
                $share = $of === null ? null : $shares[$of.':'.$one->id] ?? null;

                return ['kind' => $kind, 'key' => 'source:'.$one->id, 'name' => (string) ($one->name ?? $one->key), 'source' => (int) $one->id, 'needed_by' => $work, 'share_of' => $share === null ? null : $of, 'share' => $share['share'] ?? null, 'is_estimated' => $share['is_estimated'] ?? false];
            })->all();
    }

    /**
     * @param  array<string, array{amount: mixed, share: string, is_estimated: bool, name: string}>  $shares
     * @return list<array{kind: string, key: string, name: string, source: ?int, needed_by: ?string, share_of: ?string, share: ?string, is_estimated: bool}>
     */
    private static function fromFigures(array $shares): array
    {
        $found = [];

        foreach ($shares as $key => $one) {
            [$of, $number] = explode(':', $key, 2);

            if ($of === 'parcels' || ($of === 'purchases' && bccomp($one['share'], (string) self::LEAST_OF_THE_PURCHASES, 3) >= 0)) {
                $found[] = [
                    'kind' => $of === 'parcels' ? 'carrier' : 'supplier', 'key' => mb_substr(($of === 'parcels' ? 'carrier:' : 'supplier:').$number, 0, 220), 'name' => $one['name'], 'source' => null,
                    'needed_by' => $of === 'parcels' ? UsualWork::DELIVERING : UsualWork::BUYING, 'share_of' => $of, 'share' => $one['share'], 'is_estimated' => $one['is_estimated'],
                ];
            }
        }

        return $found;
    }

    /**
     * What is watched, by its own name. Which work needs it nobody told, so nothing is proposed about that.
     *
     * @return list<array{kind: string, key: string, name: string, source: ?int, needed_by: ?string, share_of: ?string, share: ?string, is_estimated: bool}>
     */
    private static function watched(int $company, string $since): array
    {
        return DB::table('fabric_service_checks')->where('legal_entity_id', $company)->whereNull('gone_at')->where('on_day', '>=', $since)
            ->groupBy('connect_source_id', 'service_key')->orderBy('connect_source_id')->orderBy('service_key')->limit(200)->get(['connect_source_id', 'service_key', DB::raw('max(name) as name')])
            ->map(static fn (object $one): array => ['kind' => 'service', 'key' => Outages::keyOf((int) $one->connect_source_id, $one->service_key), 'name' => (string) ($one->name ?? $one->service_key), 'source' => (int) $one->connect_source_id, 'needed_by' => null, 'share_of' => null, 'share' => null, 'is_estimated' => false])->all();
    }

    /**
     * @param  array{kind: string, key: string, name: string, source: ?int, needed_by: ?string, share_of: ?string, share: ?string, is_estimated: bool}  $one
     * @param  array{from: string, to: string}  $days
     */
    private function keep(LegalEntity $company, array $one, array $days): EnterpriseEssential
    {
        $share = $one['share'] === null ? [] : ['share_of' => $one['share_of'], 'share' => $one['share'], 'share_basis' => EnterpriseEssential::FIGURE, 'is_share_estimated' => $one['is_estimated'], 'share_from' => $days['from'], 'share_to' => $days['to']];
        $thing = EnterpriseEssential::query()->firstOrCreate(['legal_entity_id' => $company->id, 'kind' => $one['kind'], 'key' => $one['key']], [
            'name' => mb_substr($one['name'], 0, 200), 'connect_source_id' => $one['source'], 'state' => EnterpriseEssential::PROPOSED, 'told_by' => 'center', ...$share,
        ]);

        if (! $thing->wasRecentlyCreated && $share !== [] && $thing->share_basis !== EnterpriseEssential::SAID) {
            $thing->forceFill($share)->save();
        }

        return $thing;
    }

    private function work(LegalEntity $company, string $work): EnterpriseEssential
    {
        return EnterpriseEssential::query()->firstOrCreate(
            ['legal_entity_id' => $company->id, 'kind' => EnterpriseEssential::PROCESS, 'key' => 'work:'.$work], ['name' => $work, 'state' => EnterpriseEssential::PROPOSED, 'told_by' => 'center'],
        );
    }
}
