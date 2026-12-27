<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Domain\Analytics\KpiCacheVersion;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The mirror checks, remembered — V3 §48.
 *
 * WHY
 * ---
 * The same argument as `InsightCache`, for the same measurements. On the §48 benchmark — 7.87
 * million mirror rows, four companies across two Odoo accounts — a full report costs about four
 * seconds and ninety-seven queries, and it is read by two callers: the Data Quality Center screen
 * and `data_quality`, the AI tool over this same class. Nothing in it changes between two
 * requests a second apart, so it is done once.
 *
 * Four of those seconds were two hundred and eighty-eight queries until this cycle, and that part
 * was removed rather than cached: `MissingCurrencyRates` asked once per currency-month whether a
 * rate existed and now asks once. What is left is every measured condition over a whole
 * mirror, which is simply work.
 *
 * THE KEY
 * -------
 *   - the version of these accounts, which moves when a reading changed a record or the owner a
 *     setting, so a report never outlives the rows it describes, and which rows of kept findings it
 *     was put together from, so that a new turn is seen at once;
 *   - this class's shape version, for the reason the constant below gives;
 *   - the companies and connections in scope, spelled out rather than described, because two
 *     scopes that describe alike must still not share an answer;
 *   - the reader's permissions, because a check behind one is reported as not permitted rather
 *     than run, and that is part of the answer; and whether they may have amounts of tax here,
 *     because a file asks for more than a page does and is no place for what was read on one;
 *   - which checks were asked for, because a narrowed report says it looked at a subset and must
 *     never be served to a reader who asked for all of them;
 *   - for a reader of the legal records, which of them are in view and the last thing recorded about
 *     them or decided on a rule, because no sync cycle moves when a person writes one down.
 *
 * WHAT IS STORED
 * --------------
 * Plain arrays. `config('cache.serializable_classes')` is `false` — the framework refuses to
 * unserialize a class out of the cache so that a leaked `APP_KEY` cannot be turned into a gadget
 * chain — so the findings travel through `Finding::toCacheArray()` and come back through
 * `fromCacheArray()`. An object in the slot would return as `__PHP_Incomplete_Class`, read as a
 * miss, and leave the sweep running on every request while looking cached.
 */
final class QualityCache
{
    /**
     * Bump when `Finding`'s cached shape or the report's own structure changes.
     *
     * Nothing else in the key moves for a release: a field added to `Finding`, or a key added to
     * the report beside `counts` and `methodology`, is invisible to the settings version. A
     * release that adds one and forgets this serves last minute's report without it.
     */
    public const SHAPE = 4;

    /**
     * The four lists of findings a report carries, by the key the report puts them under.
     *
     * Not `Finding::STATES`: the report pluralises three of the four ('warnings', 'unknowns'), so
     * the state constants are the wrong names to look them up by. Spelled out here, and
     * `QualityCacheTest::the_cache_covers_every_list_the_report_returns()` checks this list
     * against a real report so a fifth list cannot be added above and silently left uncached.
     */
    private const LISTS = ['confirmed', 'warnings', 'unknowns', 'healthy'];

    public function __construct(private readonly KeptFindings $kept) {}

    /**
     * Read the report, or run it.
     *
     * @param  list<string>|null  $only
     * @param  callable(): array<string, mixed>  $build
     * @return array<string, mixed>
     */
    public function remember(QualityScope $scope, ?array $only, callable $build): array
    {
        $key = $this->key($scope, $only);
        $cached = Cache::get($key);

        if ($this->isUsable($cached)) {
            /** @var array<string, mixed> $cached */
            return $this->rebuild($cached);
        }

        return $this->compute($key, $build);
    }

    /**
     * As long as an answer about figures is kept, and no longer.
     *
     * What reads whole tables is kept in the database until a record changes ({@see KeptFindings}). What is
     * left here says how the readings themselves are going: whether a step is late, was cut off or left
     * records out. A reading that brings nothing changes that and moves no number, so only the time does.
     */
    private function ttl(): int
    {
        $intervals = (array) config('odoo.intervals', []);

        return max(15, (int) ($intervals['sale.order'] ?? 60));
    }

    /** @param list<string>|null $only */
    private function key(QualityScope $scope, ?array $only): string
    {
        // The grant as stored, deliberately, and not `grantedPermissionKeys()`: this is a cache
        // key, not a gate. The stored set determines the effective one, so two readers who
        // share it share every answer, and a narrower key never shares a bucket with a wider.
        $permissions = $scope->user->authorityOnRecord();
        sort($permissions);

        $companies = $scope->companyIds;
        sort($companies);

        $connections = array_keys($scope->companiesByConnection);
        sort($connections);

        $checks = $only === null ? ['*'] : $only;
        sort($checks);

        return 'quality:v'.KpiCacheVersion::of($connections)
            .':w'.$this->kept->stamp($scope)
            .':s'.self::SHAPE
            .':c'.implode('.', $companies)
            .':n'.implode('.', $connections)
            .':k'.substr(hash('sha256', implode(',', $checks)), 0, 12)
            .':p'.substr(hash('sha256', implode(',', $permissions)), 0, 12)
            .':t'.($scope->user->mayReadFiguresOf(TaxAgreement::PERMISSION) ? 1 : 0)
            .($scope->user->hasPermission(LegalReadiness::PERMISSION) ? ':l'.app(LegalReadiness::class)->fingerprint() : '')
            .($scope->user->hasPermission(SourceReadiness::PERMISSION) ? ':s'.app(SourceReadiness::class)->fingerprint() : '');
    }

    /**
     * Whether what came back out is what went in.
     *
     * The floor under `SHAPE`: a release that changed the report and forgot the constant, or a
     * payload a past release stored as objects, counts as a miss rather than reaching a client.
     */
    private function isUsable(mixed $cached): bool
    {
        if (! is_array($cached) || ! isset($cached['scope'], $cached['counts'], $cached['severities'], $cached['methodology'])) {
            return false;
        }

        foreach (self::LISTS as $list) {
            if (! isset($cached[$list]) || ! is_array($cached[$list])) {
                return false;
            }

            foreach ($cached[$list] as $row) {
                if (! is_array($row) || ! isset($row['check'], $row['state'], $row['severity'], $row['title'], $row['detail'])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Findings back out of plain data.
     *
     * @param  array<string, mixed>  $cached
     * @return array<string, mixed>
     */
    private function rebuild(array $cached): array
    {
        foreach (self::LISTS as $list) {
            $cached[$list] = array_map(
                static fn (array $row): Finding => Finding::fromCacheArray($row),
                array_values((array) $cached[$list]),
            );
        }

        return $cached;
    }

    /**
     * Findings into plain data.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function flatten(array $report): array
    {
        foreach (self::LISTS as $list) {
            $report[$list] = array_map(
                static fn (Finding $finding): array => $finding->toCacheArray(),
                (array) ($report[$list] ?? []),
            );
        }

        return $report;
    }

    /**
     * Run the sweep once, however many requests arrive while it is running.
     *
     * The Data Quality Center is a page an administrator opens when something looks wrong, which
     * is exactly the moment several people open it at once. Without the lock each of them runs
     * every check over the whole mirror.
     *
     * A request never waits indefinitely and never fails because of the lock: if the builder ahead
     * of it takes too long, this request runs the sweep itself.
     *
     * @param  callable(): array<string, mixed>  $build
     * @return array<string, mixed>
     */
    private function compute(string $key, callable $build): array
    {
        $ttl = $this->ttl();
        $store = Cache::getStore();

        if (! $store instanceof LockProvider) {
            $report = $build();
            Cache::put($key, $this->flatten($report), $ttl);

            return $report;
        }

        $lock = Cache::lock($key.':build', (int) config('premier.quality_build_lock_seconds', 60));

        try {
            $lock->block((int) config('premier.quality_build_wait_seconds', 8));
        } catch (LockTimeoutException) {
            $cached = Cache::get($key);

            return $this->isUsable($cached) ? $this->rebuild($cached) : $build();
        }

        try {
            $cached = Cache::get($key);

            if ($this->isUsable($cached)) {
                return $this->rebuild($cached);
            }

            $report = $build();
            Cache::put($key, $this->flatten($report), $ttl);

            return $report;
        } finally {
            $lock->release();
        }
    }
}
