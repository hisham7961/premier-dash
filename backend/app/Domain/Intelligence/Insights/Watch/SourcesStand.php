<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Intelligence\FactSource;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether what a detector is about to compare was read well enough to be compared.
 *
 * A step that has not been read for hours holds fewer orders than were taken, so sales look as if they had
 * come down. That is asked here once for all sources of a look, before any detector speaks.
 */
final class SourcesStand
{
    /** As many failures in a row are a source that is down, and no slip of the network. */
    private const FAILS_FOR_GOOD = 3;

    /**
     * @param  list<string>  $sources
     * @param  list<int>  $companyIds
     * @return array<string, SourceStanding>
     */
    public function of(array $sources, array $companyIds): array
    {
        $sources = array_values(array_unique($sources));

        if ($companyIds === [] || $sources === []) {
            return [];
        }

        $accounts = Company::query()->withoutGlobalScopes()->whereKey($companyIds)->pluck('odoo_connection_id', 'id');
        $read = SyncCheckpoint::query()
            ->whereIn('odoo_connection_id', $accounts->unique()->values())
            ->whereIn('step_key', array_unique(array_merge(...array_map(FactSource::syncSteps(...), $sources))))
            ->where(static fn ($rows) => $rows->whereNull('company_id')->orWhereIn('company_id', $companyIds))
            ->get()->groupBy('step_key');
        $arriving = array_intersect($companyIds, FirstReading::companiesOnTheirWay()) !== [];

        return array_combine($sources, array_map(
            fn (string $source): SourceStanding => self::one($source, $read, $accounts->unique()->count(), $arriving), $sources,
        ));
    }

    /** @param  Collection<array-key, Collection<int, SyncCheckpoint>>  $read */
    private static function one(string $source, Collection $read, int $accounts, bool $arriving): SourceStanding
    {
        $states = [];
        $last = [];
        $back = [];

        foreach (FactSource::syncSteps($source) as $step) {
            $of = $read->get($step) ?? new Collection;

            // Every account has to have read it: one that did not leaves its part of the business out.
            if ($of->whereNotNull('last_success_at')->pluck('odoo_connection_id')->unique()->count() < $accounts) {
                $states[] = SourceStanding::NEVER;

                continue;
            }

            foreach ($of as $one) {
                $states[] = match (true) {
                    (int) $one->consecutive_failures >= self::FAILS_FOR_GOOD => SourceStanding::FAILED,
                    $one->isStale() => SourceStanding::STALE,
                    default => SourceStanding::READ,
                };
                $last[] = $one->last_success_at;
                $back[] = $one->backfill_complete ? null : $one->backfill_oldest_date;
            }
        }

        $state = array_values(array_intersect([SourceStanding::NEVER, SourceStanding::FAILED, SourceStanding::STALE, SourceStanding::READ], $states))[0] ?? SourceStanding::NEVER;
        $last = array_filter($last);
        $back = array_filter($back);

        return new SourceStanding(
            $source,
            $arriving && $state !== SourceStanding::FAILED ? SourceStanding::ARRIVING : $state,
            $last === [] ? null : CarbonImmutable::parse(min($last)),
            $back === [] ? null : CarbonImmutable::parse(max($back))->toDateString(),
        );
    }
}
