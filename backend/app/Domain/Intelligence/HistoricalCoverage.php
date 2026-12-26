<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;

/**
 * How far back the mirror actually reaches, and how fresh it is.
 *
 * A dashboard that will happily draw a five-year trend over eight months of imported data is
 * lying by omission: the line does not start low because the business was small, it starts at the
 * edge of what was synchronised. This is what lets every long-range answer say where its history
 * really begins, and what makes "all available history" a claim the product can substantiate
 * rather than a figure of speech.
 */
final class HistoricalCoverage
{
    /**
     * @return array{
     *     sources: array<string, array{earliest: ?string, latest: ?string, records: int, days: ?int}>,
     *     earliest: ?string,
     *     latest: ?string,
     *     freshness: array<string, array{last_success: ?string, backfill_complete: bool, backfill_oldest: ?string}>
     * }
     */
    public static function for(MetricContext $context): array
    {
        $sources = [];
        $earliest = null;
        $latest = null;

        // The question here is precisely what dates exist, so the range filter comes off. Everything
        // else about the scope — which companies, which states, which document types — stays exactly
        // as the engine applies it, so coverage describes the same records the figures are drawn from.
        $wide = $context->withRange(DateRange::of('1970-01-01', '2100-01-01', 'all_time'));

        foreach ($context->hasEntities() ? FactSource::all() : FactSource::ofTheMirror() as $source) {
            if (FactSource::isSnapshot($source)) {
                continue;
            }

            $bounds = self::bounds($source, $wide);
            $sources[$source] = $bounds;

            if ($bounds['earliest'] !== null && ($earliest === null || $bounds['earliest'] < $earliest)) {
                $earliest = $bounds['earliest'];
            }

            if ($bounds['latest'] !== null && ($latest === null || $bounds['latest'] > $latest)) {
                $latest = $bounds['latest'];
            }
        }

        return [
            'sources' => $sources,
            'earliest' => $earliest,
            'latest' => $latest,
            'freshness' => self::freshness($context),
        ];
    }

    /**
     * The widest range the data can honestly support, for the "all available history" preset.
     *
     * Falls back to the last year when nothing has been synchronised, because an empty
     * workspace with a sensible date range is less confusing than one with no range at all.
     *
     * @param  array<string, mixed>|null  $coverage  the result of `for()`, when the caller already has it
     */
    public static function fullRange(MetricContext $context, ?array $coverage = null): DateRange
    {
        // The caller usually has the coverage already; recomputing it would scan the ledger twice.
        $coverage ??= self::for($context);

        if ($coverage['earliest'] === null) {
            return DateRange::preset('last_365_days');
        }

        return DateRange::of(
            CarbonImmutable::parse($coverage['earliest']),
            CarbonImmutable::parse($coverage['latest'] ?? $coverage['earliest']),
            'all_time',
        );
    }

    /**
     * The earliest date the mirror can honestly answer for, across a set of fact sources.
     *
     * Returns null when nothing recorded says there is a limit, and a date when something does:
     * a period strictly before it was never read, so it has no figure.
     *
     * The evidence is the backfill checkpoint and nothing else. A step that reports
     * `backfill_complete` has walked back as far as Odoo goes and can answer for any period. A
     * step still walking records how far it has got in `backfill_oldest_date`, and that is the
     * limit. A step with no checkpoint, or one that has never succeeded, is NOT given an
     * invented limit here: rows in the mirror are proof of a synchronisation whether or not a
     * checkpoint survived to describe it — the rule `NeverSyncedTest` already holds the engine
     * to — and a mirror nobody has ever read is reported through `freshness.state`, which every
     * analytics response carries. Guessing a horizon from an absence would be the same error in
     * the opposite direction.
     *
     * The strictest limit wins. A figure that joins invoices to their lines is only as deep as
     * the shallower of the two steps, and a figure spanning two companies only as deep as the
     * company whose backfill has got least far: the bucket is one row, and it is complete only
     * if everything feeding it was read.
     *
     * @param  list<string>  $sources
     */
    public static function importedFrom(array $sources, MetricContext $context): ?CarbonImmutable
    {
        if (! $context->hasCompanies() || $sources === []) {
            return null;
        }

        $steps = [];

        foreach ($sources as $source) {
            foreach (FactSource::syncSteps($source) as $step) {
                $steps[$step] = true;
            }
        }

        return self::readBackTo(array_keys($steps), $context->companyIds);
    }

    /**
     * The same limit for named synchronisation steps, with no reader in the question.
     *
     * A checkpoint with no company covers every company on ITS connection, so the companies'
     * own connections bound the search: another Odoo account still being read says nothing about
     * how far this one has been.
     *
     * @param  list<string>  $steps
     * @param  list<int>  $companyIds
     */
    public static function readBackTo(array $steps, array $companyIds): ?CarbonImmutable
    {
        if ($steps === [] || $companyIds === []) {
            return null;
        }

        $rows = SyncCheckpoint::query()
            ->whereIn('step_key', $steps)
            ->where('backfill_complete', false)
            ->whereNotNull('backfill_oldest_date')
            ->whereIn('odoo_connection_id', Company::query()
                ->whereIn('id', $companyIds)
                ->select('odoo_connection_id'))
            ->where(static fn ($q) => $q
                ->whereNull('company_id')
                ->orWhereIn('company_id', $companyIds))
            ->pluck('backfill_oldest_date');

        $limit = null;

        foreach ($rows as $date) {
            /*
             * Read in the business timezone, as `DateRange` reads every other calendar date.
             *
             * The application timezone is UTC, so parsing '2026-06-01' without saying otherwise
             * gives midnight UTC — 03:00 in Kuwait — and the bucket cursor this is compared
             * against runs in business time. Three hours is enough to put the first bucket of
             * the imported history on the wrong side of the boundary, so the month the backfill
             * actually reached was reported as a month nobody had read.
             */
            $candidate = CarbonImmutable::parse(
                substr((string) $date, 0, 10),
                BusinessTime::zone(),
            )->startOfDay();

            if ($limit === null || $candidate->greaterThan($limit)) {
                $limit = $candidate;
            }
        }

        return $limit;
    }

    /** @return array{earliest: ?string, latest: ?string, records: int, days: ?int} */
    private static function bounds(string $source, MetricContext $context): array
    {
        if (FactSource::isTold($source) ? ! $context->hasEntities() : ! $context->hasCompanies()) {
            return ['earliest' => null, 'latest' => null, 'records' => 0, 'days' => null];
        }

        $date = FactSource::dateExpression($source);

        $row = FactSource::query($source, $context)
            ->selectRaw("min({$date}) as earliest, max({$date}) as latest, count(*) as records")
            ->first();

        $earliest = $row?->earliest === null ? null : CarbonImmutable::parse((string) $row->earliest)->toDateString();
        $latest = $row?->latest === null ? null : CarbonImmutable::parse((string) $row->latest)->toDateString();

        return [
            'earliest' => $earliest,
            'latest' => $latest,
            'records' => (int) ($row?->records ?? 0),
            'days' => $earliest === null || $latest === null
                ? null
                : (int) CarbonImmutable::parse($earliest)->diffInDays(CarbonImmutable::parse($latest)) + 1,
        ];
    }

    /**
     * When each model was last synchronised and how far back its backfill has reached.
     *
     * Freshness and coverage are different questions and both matter: data can be an hour old and
     * still only go back eight months, and a figure that depends on either should be able to say so.
     *
     * Every Odoo account of these companies is asked by itself, and the one read longest ago answers.
     * A model read an hour ago in one says nothing about another, and one that never read it leaves
     * nothing to state. An account that does not offer the model is not asked about it.
     *
     * @return array<string, array{last_success: ?string, backfill_complete: bool, backfill_oldest: ?string}>
     */
    private static function freshness(MetricContext $context): array
    {
        if (! $context->hasCompanies()) {
            return [];
        }

        $accounts = OdooConnection::query()
            ->whereIn('id', Company::query()->whereIn('id', $context->companyIds)->select('odoo_connection_id'))
            ->get()
            ->keyBy('id');

        $read = SyncCheckpoint::query()
            ->whereIn('odoo_connection_id', $accounts->keys())
            ->where(static fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $context->companyIds))
            ->select('model', 'odoo_connection_id')
            ->selectRaw('max(last_success_at) as read_at, bool_and(backfill_complete) as is_whole')
            ->selectRaw('coalesce(max(backfill_oldest_date) filter (where not backfill_complete), min(backfill_oldest_date)) as reached')
            ->groupBy('model', 'odoo_connection_id')
            ->toBase()
            ->get()
            ->groupBy('model');

        $freshness = [];

        foreach ($read as $model => $rows) {
            $unread = $accounts->except($rows->pluck('odoo_connection_id')->all())
                ->contains(static fn (OdooConnection $account): bool => ! in_array($model, Freshness::modelsNotOffered($account), true));
            $short = $rows->where('is_whole', false);
            $since = $unread ? null : $rows->min('read_at');
            $reached = $unread ? null : ($short->isEmpty() ? $rows : $short)->max('reached');

            $freshness[(string) $model] = [
                'last_success' => $since === null || $rows->contains('read_at', null)
                    ? null
                    : CarbonImmutable::parse((string) $since)->toIso8601String(),
                'backfill_complete' => ! $unread && $short->isEmpty(),
                'backfill_oldest' => $reached === null ? null : CarbonImmutable::parse((string) $reached)->toDateString(),
            ];
        }

        return $freshness;
    }
}
