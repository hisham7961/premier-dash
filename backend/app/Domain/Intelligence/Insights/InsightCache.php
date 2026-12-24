<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\User;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The detector sweep, remembered — V3 §48.
 *
 * WHY
 * ---
 * `InsightEngine` runs seventeen detectors in sequence, and each one asks the database its own
 * questions. Measured on the §48 benchmark — 7.87 million mirror rows, four companies across two
 * Odoo accounts — the sweep takes about sixteen seconds and 170 queries cold. §50 of the V2 brief
 * asks the dashboard for a p95 under 500 ms, and the insights panel is on the dashboard.
 *
 * Three of those seconds were waste and were removed rather than cached: the cash-shortage
 * detector was recomputing a per-row residual (see `AccountingEntryLine::reconciledUpToSql()`)
 * and the data-quality sweep was asking once per currency-month whether a rate existed. What is
 * left is not waste. Seventeen checks over a business's whole history is simply work, and the
 * honest answer to work that does not change between two requests a second apart is to do it
 * once.
 *
 * WHERE IT SITS, AND WHY THAT MOVED
 * ---------------------------------
 * `InsightEngine::detect()` calls this, so **every** caller is covered. It first sat in
 * `InsightController`, which covered the Insights screen and left `business_insights` — the AI
 * tool over the same engine — paying the full sweep on every question. The §48 AI-tool pass
 * measured that directly: 15.9 seconds a call, against 6 ms for the screen's panel. A cache that
 * covers one of two callers of one engine is in the wrong place, so it moved down to the engine.
 *
 * WHAT IS CACHED, AND WHAT IS NOT
 * -------------------------------
 * The engine's own outcome: the findings, which carry both languages, and the reasons a check
 * could not run beside them. NOT a presentation of them, so one sweep serves the Arabic screen,
 * the English screen and the assistant alike. NOT the decisions filed against the findings
 * either: an owner who dismisses a card expects it gone on the next refresh, and a cached
 * response that remembered the dismissal state would hold the card there for the rest of the TTL
 * — a minute of a screen ignoring what it was just told. `InsightController` reads the decisions
 * live, every request, and merges them into the presented rows.
 *
 * **As plain arrays, never as objects.** `config('cache.serializable_classes')` is `false`, which
 * is Laravel's default and a control worth keeping: the framework will not unserialize a class
 * out of the cache, so a leaked `APP_KEY` cannot be turned into a gadget chain through it. A
 * payload of objects comes back as `__PHP_Incomplete_Class` and is read as a miss — silently, and
 * the sweep runs on every request while looking cached. So `Insight::toCacheArray()` and
 * `fromCacheArray()` carry the findings across, and `InsightCacheTest` asserts the stored payload
 * survives a JSON round trip unchanged, which no object does.
 *
 * THE KEY
 * -------
 * Everything that decided the answer:
 *
 *   - the settings version, which moves when the owner changes a target or a stock rule and when
 *     a sync cycle lands, so no finding outlives the rows behind it;
 *   - the metric registry's fingerprint, which moves when a release changes what a metric means;
 *   - this class's own shape version, because what is cached is a graph of value objects and a
 *     release that adds a field to `Insight` must not serve last minute's findings without it;
 *   - the context fingerprint — company scope, date range, reporting currency, tax basis;
 *   - the reader's permissions, so two people with different access are never served each
 *     other's answer, and losing an access stops reaching what it used to open.
 *
 * Language is deliberately **not** in the key. It was, while this cached presented rows; it has
 * no business here, and a key that carried it would run the sweep twice for a bilingual owner.
 *
 * `Tests\Feature\Intelligence\InsightCacheTest` moves each of those one at a time and requires
 * the key to move with it.
 */
final class InsightCache
{
    /**
     * Bump when the cached shape of `Insight` or `Unavailable` changes.
     *
     * Not derived from anything: there is nothing to derive it from. A field added to either
     * class is invisible to every other version marker in the key — so a release that adds one
     * and forgets this constant serves findings missing it until the TTL runs out. Minutes, not
     * hours, but long enough for a screen to meet a field it was told would be there.
     *
     * `InsightCacheTest::the_shape_version_tracks_the_cached_classes()` holds a hash of both
     * classes' constructor parameters against this number, so forgetting fails a test rather than
     * reaching a reader.
     */
    public const SHAPE = 3;

    /**
     * Read the sweep, or run it.
     *
     * @param  callable(): array{insights: list<Insight>, ran: list<string>, withheld: list<string>, unavailable: array<string, Unavailable>}  $build
     * @return array{insights: list<Insight>, ran: list<string>, withheld: list<string>, unavailable: array<string, Unavailable>}
     */
    public function remember(MetricContext $context, User $user, callable $build): array
    {
        $key = $this->key($context, $user);
        $cached = Cache::get($key);

        if ($this->isUsable($cached)) {
            /** @var array{insights: list<array<string, mixed>>, ran: list<string>, withheld: list<string>, unavailable: array<string, array<string, mixed>>} $cached */
            return $this->rebuild($cached);
        }

        return $this->compute($key, $build);
    }

    /**
     * Whether what came back out is what went in.
     *
     * `SHAPE` in the key stops an older release's findings being served, but only for a release
     * that remembered to bump it. This is the floor under that: a payload that is not the shape
     * this class stores is treated as a miss and rebuilt, rather than handed to a presenter that
     * will fatal on a missing key.
     *
     * An object in the slot fails here too, and deliberately. The framework hands back
     * `__PHP_Incomplete_Class` for anything a past release stored as an object, and an incomplete
     * class answers `isset()` on nothing.
     */
    private function isUsable(mixed $cached): bool
    {
        if (! is_array($cached) || ! isset($cached['insights'], $cached['ran'], $cached['withheld'], $cached['unavailable'])) {
            return false;
        }

        if (! is_array($cached['insights']) || ! is_array($cached['unavailable'])) {
            return false;
        }

        foreach ($cached['insights'] as $row) {
            if (! is_array($row) || ! isset($row['kind'], $row['severity'], $row['title'], $row['body'])) {
                return false;
            }
        }

        foreach ($cached['unavailable'] as $row) {
            if (! is_array($row) || ! isset($row['reason'], $row['said'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Findings back out of plain data.
     *
     * @param  array{insights: list<array<string, mixed>>, ran: list<string>, withheld: list<string>, unavailable: array<string, array<string, mixed>>}  $cached
     * @return array{insights: list<Insight>, ran: list<string>, withheld: list<string>, unavailable: array<string, Unavailable>}
     */
    private function rebuild(array $cached): array
    {
        return [
            'insights' => array_map(
                static fn (array $row): Insight => Insight::fromCacheArray($row),
                array_values($cached['insights']),
            ),
            'ran' => array_values((array) $cached['ran']),
            'withheld' => array_values((array) $cached['withheld']),
            'unavailable' => array_map(
                static fn (array $row): Unavailable => Unavailable::fromCacheArray($row),
                $cached['unavailable'],
            ),
        ];
    }

    /**
     * Findings into plain data.
     *
     * @param  array{insights: list<Insight>, ran: list<string>, withheld: list<string>, unavailable: array<string, Unavailable>}  $outcome
     * @return array{insights: list<array<string, mixed>>, ran: list<string>, withheld: list<string>, unavailable: array<string, array<string, mixed>>}
     */
    private function flatten(array $outcome): array
    {
        return [
            'insights' => array_map(
                static fn (Insight $insight): array => $insight->toCacheArray(),
                $outcome['insights'],
            ),
            'ran' => $outcome['ran'],
            'withheld' => $outcome['withheld'],
            'unavailable' => array_map(
                static fn (Unavailable $why): array => $why->toCacheArray(),
                $outcome['unavailable'],
            ),
        ];
    }

    /**
     * The TTL, tied to the fastest sync interval exactly as the KPI cache's is.
     *
     * A detector reads the same mirror the figures do, so a finding and the figure it quotes
     * should not go stale at different moments: an owner who sees "revenue is down 12%" beside a
     * dashboard already showing this morning's recovery stops believing both.
     */
    private function ttl(): int
    {
        $intervals = (array) config('odoo.intervals', []);

        return max(15, (int) ($intervals['sale.order'] ?? 60));
    }

    private function key(MetricContext $context, User $user): string
    {
        // The grant as stored, deliberately, and not `grantedPermissionKeys()`: this is a cache
        // key, not a gate. The stored set determines the effective one, so two readers who
        // share it share every answer, and a narrower key never shares a bucket with a wider.
        $permissions = $user->authorityOnRecord();
        sort($permissions);

        return 'insights:v'.KpiCacheVersion::ofCompanies($context->companyIds)
            .':m'.MetricRegistry::version()
            .':s'.self::SHAPE
            .':'.$context->fingerprint(substr(hash('sha256', implode(',', $permissions)), 0, 12));
    }

    /**
     * Run the sweep once, however many requests arrive while it is running.
     *
     * Every client polls on the same interval and every entry expires on the same TTL, so expiry
     * arrives for all of them at once. Without the lock, each request that misses runs all
     * seventeen detectors, and a sweep that costs sixteen seconds cold is paid once per
     * concurrent reader rather than once — which is the shape of a dashboard that falls over at
     * nine in the morning rather than one that is merely slow.
     *
     * A request never waits indefinitely and never fails because of the lock. If the builder
     * ahead of it takes too long, this request runs the sweep itself: duplicated work is the
     * thing being avoided, not a correctness requirement.
     *
     * @param  callable(): array{insights: list<Insight>, ran: list<string>, withheld: list<string>, unavailable: array<string, Unavailable>}  $build
     * @return array{insights: list<Insight>, ran: list<string>, withheld: list<string>, unavailable: array<string, Unavailable>}
     */
    private function compute(string $key, callable $build): array
    {
        $ttl = $this->ttl();
        $store = Cache::getStore();

        if (! $store instanceof LockProvider) {
            $payload = $build();
            Cache::put($key, $this->flatten($payload), $ttl);

            return $payload;
        }

        // Longer than the slowest sweep takes, so a holder that is still working is not
        // overtaken; a holder that died releases it this long afterwards at worst.
        $lock = Cache::lock($key.':build', (int) config('premier.insight_build_lock_seconds', 60));

        try {
            $lock->block((int) config('premier.insight_build_wait_seconds', 8));
        } catch (LockTimeoutException) {
            $cached = Cache::get($key);

            return $this->isUsable($cached) ? $this->rebuild($cached) : $build();
        }

        try {
            // The holder waited for has filled the cache by now; this is the point of waiting.
            $cached = Cache::get($key);

            if ($this->isUsable($cached)) {
                return $this->rebuild($cached);
            }

            $payload = $build();
            Cache::put($key, $this->flatten($payload), $ttl);

            return $payload;
        } finally {
            $lock->release();
        }
    }
}
