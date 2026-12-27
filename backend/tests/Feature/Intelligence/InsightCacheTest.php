<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightCache;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * What a cached insight sweep is addressed by.
 *
 * The same argument as `KpiCacheKeyTest`, for the same reason: a finding quotes money, names
 * companies and is shown or withheld by permission, so a key that misses any of those either
 * serves a stale figure or shows one reader another's business. This suite enumerates rather
 * than samples, and each test changes exactly one thing and requires the key to move.
 *
 * One thing this cache has that the KPI cache does not, and it is tested here: what is stored is
 * the engine's own findings, before presentation, so a single sweep serves the Arabic screen, the
 * English screen and the assistant. Language is therefore deliberately absent from the key, and
 * `the_two_languages_share_one_sweep` holds it absent.
 *
 * Also held here: that the shape version moves when the stored classes do. The cache stores value
 * objects, and the only thing standing between a release that adds a field to `Insight` and a
 * screen meeting a finding without it is a developer remembering to bump a constant. A test is a
 * better guard than a memory.
 */
final class InsightCacheTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;
    }

    #[Test]
    public function two_readers_with_different_permissions_do_not_share_a_key(): void
    {
        $narrow = $this->userWith([Permissions::SALES_VIEW], [$this->first]);
        $wide = $this->userWith([Permissions::SALES_VIEW, Permissions::FINANCE_VIEW], [$this->first]);

        self::assertNotSame(
            $this->keyFor($this->contextWith($narrow, [$this->first]), $narrow),
            $this->keyFor($this->contextWith($wide, [$this->first]), $wide),
        );
    }

    #[Test]
    public function a_different_company_scope_does_not_share_a_key(): void
    {
        $user = $this->userWithEverything([$this->first, $this->second]);

        self::assertNotSame(
            $this->keyFor($this->contextWith($user, [$this->first]), $user),
            $this->keyFor($this->contextWith($user, [$this->first, $this->second]), $user),
        );
    }

    #[Test]
    public function a_different_period_does_not_share_a_key(): void
    {
        $user = $this->userWithEverything([$this->first]);

        self::assertNotSame(
            $this->keyFor($this->contextWith($user, [$this->first]), $user),
            $this->keyFor($this->contextWith($user, [$this->first], range: 'other'), $user),
        );
    }

    #[Test]
    public function a_different_reporting_currency_does_not_share_a_key(): void
    {
        $user = $this->userWithEverything([$this->first]);

        self::assertNotSame(
            $this->keyFor($this->contextWith($user, [$this->first]), $user),
            $this->keyFor($this->contextWith($user, [$this->first], currency: 'AED'), $user),
        );
    }

    #[Test]
    public function the_two_languages_share_one_sweep(): void
    {
        // The opposite of what this asserted while the cache held presented sentences. A finding
        // carries both languages, the presenter picks one, and a key that separated them would run
        // seventeen detectors twice for an owner who switches language — which is this owner.
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);
        $cache = app(InsightCache::class);

        $runs = 0;
        $build = function () use (&$runs): array {
            $runs++;

            return $this->oneOfEverything();
        };

        $english = $cache->remember($context, $user, $build);
        $arabic = $cache->remember($context, $user, $build);

        self::assertSame(1, $runs, 'one sweep must serve both languages');
        self::assertSame(
            $english['insights'][0]->title['ar'],
            $arabic['insights'][0]->title['ar'],
        );
        self::assertNotSame('', $arabic['insights'][0]->title['ar']);
    }

    #[Test]
    public function a_settings_change_or_a_finished_sync_moves_the_key(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);

        $before = $this->keyFor($context, $user);
        KpiCacheVersion::bump();

        self::assertNotSame($before, $this->keyFor($context, $user));
    }

    #[Test]
    public function a_second_read_of_the_same_question_does_not_run_the_sweep_again(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);
        $cache = app(InsightCache::class);

        $runs = 0;
        $build = function () use (&$runs): array {
            $runs++;

            return $this->oneOfEverything();
        };

        $cache->remember($context, $user, $build);
        $cache->remember($context, $user, $build);

        self::assertSame(1, $runs, 'the second read should have been served from the cache');
    }

    #[Test]
    public function a_reader_with_different_permissions_runs_the_sweep_for_themselves(): void
    {
        $narrow = $this->userWith([Permissions::SALES_VIEW], [$this->first]);
        $wide = $this->userWithEverything([$this->first]);
        $cache = app(InsightCache::class);

        $runs = 0;
        $build = function () use (&$runs): array {
            $runs++;

            return $this->oneOfEverything();
        };

        $cache->remember($this->contextWith($narrow, [$this->first]), $narrow, $build);
        $cache->remember($this->contextWith($wide, [$this->first]), $wide, $build);

        self::assertSame(2, $runs, 'one reader must never be served the other reader\'s sweep');
    }

    #[Test]
    public function an_empty_sweep_is_remembered_rather_than_run_again(): void
    {
        // `Cache::get()` returns null both for "absent" and for a stored null, so a sweep that
        // found nothing has to be recognisable as a hit. It is, by the four keys the outcome
        // always carries — a quiet business is the common case and re-running seventeen detectors
        // for it would make the cache useless exactly when it is needed most.
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);
        $cache = app(InsightCache::class);

        $runs = 0;
        $build = function () use (&$runs): array {
            $runs++;

            return ['insights' => [], 'ran' => [], 'withheld' => [], 'unavailable' => []];
        };

        $cache->remember($context, $user, $build);
        $cache->remember($context, $user, $build);

        self::assertSame(1, $runs);
    }

    #[Test]
    public function the_findings_come_back_out_as_findings(): void
    {
        // What is stored is a graph of value objects, so what comes back has to still be one. A
        // payload of plain arrays would reach `InsightPresenter::present()`, which reads
        // properties, and fatal there rather than here.
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);
        $cache = app(InsightCache::class);

        $cache->remember($context, $user, fn (): array => $this->oneOfEverything());
        $read = $cache->remember($context, $user, static function (): array {
            self::fail('the second read should not have run the sweep');
        });

        self::assertInstanceOf(Insight::class, $read['insights'][0]);
        self::assertSame('revenue_shift', $read['insights'][0]->kind);
        self::assertSame(Insight::DOWN, $read['insights'][0]->direction);
        self::assertSame(12.0, $read['insights'][0]->weight);
        self::assertInstanceOf(Unavailable::class, $read['unavailable']['stale_data']);
        self::assertSame(['margin_compression'], $read['withheld']);
    }

    #[Test]
    public function a_payload_of_the_wrong_shape_is_rebuilt_rather_than_served(): void
    {
        // `SHAPE` in the key stops an older release's findings being served, but only for a
        // release that remembered to bump it. This is the floor under that: anything in the slot
        // that is not what this class stores counts as a miss, rather than reaching a presenter
        // that reads keys off it.
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);
        $cache = app(InsightCache::class);

        Cache::put($this->keyFor($context, $user), [
            'insights' => [['kind' => 'revenue_shift']],
            'ran' => ['revenue_shift'],
            'withheld' => [],
            'unavailable' => [],
        ], 60);

        $runs = 0;
        $read = $cache->remember($context, $user, function () use (&$runs): array {
            $runs++;

            return $this->oneOfEverything();
        });

        self::assertSame(1, $runs, 'a finding missing its severity, title and body must not be served');
        self::assertInstanceOf(Insight::class, $read['insights'][0]);
    }

    #[Test]
    public function the_stored_payload_is_plain_data(): void
    {
        // `config('cache.serializable_classes')` is false: the framework refuses to unserialize a
        // class out of the cache, so a leaked APP_KEY cannot be turned into a gadget chain through
        // it. A payload of objects therefore comes back as `__PHP_Incomplete_Class`, reads as a
        // miss, and the sweep runs on every request while appearing to be cached. This is the
        // test that catches that, and it is why findings travel as arrays.
        $user = $this->userWithEverything([$this->first]);
        $context = $this->contextWith($user, [$this->first]);
        $cache = app(InsightCache::class);

        $cache->remember($context, $user, fn (): array => $this->oneOfEverything());

        $stored = Cache::get($this->keyFor($context, $user));

        self::assertIsArray($stored);

        $objects = [];
        array_walk_recursive($stored, static function (mixed $leaf) use (&$objects): void {
            if (is_object($leaf) || is_resource($leaf)) {
                $objects[] = get_debug_type($leaf);
            }
        });

        self::assertSame([], $objects, 'the cached payload must hold no objects');
        self::assertNotFalse(json_encode($stored), 'the cached payload must be plain enough to encode');
    }

    #[Test]
    public function every_field_of_a_finding_survives_the_cache(): void
    {
        // Reflected rather than listed, so a field added to either class fails here instead of
        // going missing in Redis. Each parameter is given a value nothing else would produce, and
        // the round trip has to bring that value back.
        $insight = new Insight(
            kind: 'revenue_shift',
            severity: Insight::URGENT,
            title: ['en' => 'title-en', 'ar' => 'title-ar'],
            body: ['en' => 'body-en', 'ar' => 'body-ar'],
            figures: ['change_percent' => '-12.5', 'customer_id' => 7],
            where: ['route' => 'sales', 'query' => ['customer' => 7]],
            method: ['en' => 'method-en', 'ar' => 'method-ar'],
            direction: Insight::DOWN,
            companyIds: [$this->first, $this->second],
            weight: 12.5,
            subject: 'customer:7',
            period: ['start' => '2026-01-01', 'end' => '2026-01-31'],
            action: ['en' => 'action-en', 'ar' => 'action-ar'],
            report: ['id' => 'sales_by_customer', 'query' => ['limit' => 5]],
            limitations: [['en' => 'limit-en', 'ar' => 'limit-ar']],
            named: ['Invented customer'],
            happened: [['id' => 'payout:7', 'on' => '2026-01-12']],
        );

        $back = Insight::fromCacheArray(json_decode((string) json_encode($insight->toCacheArray()), true));

        foreach ((new ReflectionClass(Insight::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();

            self::assertSame(
                $insight->{$name},
                $back->{$name},
                $name.' did not survive the cache. Add it to Insight::toCacheArray() and fromCacheArray().',
            );
        }

        $why = new Unavailable(Unavailable::TOO_LITTLE_HISTORY, ['en' => 'said-en', 'ar' => 'said-ar'], needs: 12, has: 3);
        $whyBack = Unavailable::fromCacheArray(json_decode((string) json_encode($why->toCacheArray()), true));

        foreach ((new ReflectionClass(Unavailable::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();

            self::assertSame($insight->{$name} ?? $why->{$name}, $whyBack->{$name}, $name.' did not survive the cache.');
        }
    }

    #[Test]
    public function the_shape_version_tracks_the_cached_classes(): void
    {
        // Bump `InsightCache::SHAPE` and then the hash below, in that order, and read the comment
        // on the constant before deciding the change is harmless. A field added to either class
        // is invisible to every other version marker in the key.
        $shape = static function (string $class): string {
            $parameters = (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];

            return implode(',', array_map(
                static fn (\ReflectionParameter $p): string => $p->getName().':'.((string) $p->getType()),
                $parameters,
            ));
        };

        $fingerprint = substr(hash('sha256', $shape(Insight::class).'|'.$shape(Unavailable::class)), 0, 16);

        self::assertSame(
            'ee8ca76c622d967f',
            $fingerprint,
            'Insight or Unavailable changed shape. Bump InsightCache::SHAPE, then this hash.',
        );
        self::assertSame(4, InsightCache::SHAPE);
    }

    /** @param list<int> $companyIds */
    private function contextWith(
        User $user,
        array $companyIds,
        string $range = 'default',
        string $currency = 'KWD',
    ): MetricContext {
        return MetricContext::from(
            $this->contextFor($user, $companyIds),
            $range === 'other'
                ? DateRange::of('2026-01-01', '2026-01-31')
                : DateRange::of('2026-06-01', '2026-06-30'),
            $currency,
            false,
        );
    }

    private function keyFor(MetricContext $context, User $user): string
    {
        $method = new ReflectionMethod(InsightCache::class, 'key');

        return $method->invoke(app(InsightCache::class), $context, $user);
    }

    /** A sweep that found one of each thing the cache has to store. */
    private function oneOfEverything(): array
    {
        return [
            'insights' => [new Insight(
                kind: 'revenue_shift',
                severity: Insight::NOTABLE,
                title: ['en' => 'Revenue is down', 'ar' => 'الإيراد منخفض'],
                body: ['en' => 'Down 12% on last month.', 'ar' => 'انخفاض ١٢٪ عن الشهر الماضي.'],
                figures: ['change_percent' => '-12.0'],
                direction: Insight::DOWN,
                companyIds: [$this->first],
                weight: 12.0,
            )],
            'ran' => ['revenue_shift'],
            'withheld' => ['margin_compression'],
            'unavailable' => ['stale_data' => new Unavailable(
                Unavailable::METRIC_UNAVAILABLE,
                ['en' => 'Not checked.', 'ar' => 'لم يُفحص.'],
            )],
        ];
    }
}
