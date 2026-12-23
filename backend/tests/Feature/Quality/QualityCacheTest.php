<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCache;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * What a cached data-quality report is addressed by.
 *
 * The same argument as `InsightCacheTest`: a report names companies, names connections, and
 * reports a check behind a permission as not permitted rather than running it — so a key that
 * misses any of those either serves a stale report or shows one reader another's mirror. Each
 * test moves exactly one thing and requires the key to move with it.
 *
 * Two properties beyond the key are held here. That the stored payload holds no objects, because
 * `config('cache.serializable_classes')` is `false` and a payload of objects would read as a
 * permanent miss while looking cached. And that every list the report returns is one the cache
 * knows how to carry, so a fifth list cannot be added to `QualityCenter` and silently left as
 * plain arrays on the way back out.
 */
final class QualityCacheTest extends TestCase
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
        $narrow = $this->userWith([Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first]);
        $wide = $this->userWithEverything([$this->first]);

        self::assertNotSame(
            $this->keyFor(QualityScope::of($narrow, [$this->first])),
            $this->keyFor(QualityScope::of($wide, [$this->first])),
        );
    }

    /**
     * An amount of tax on the page takes no permission to leave in a file, and one in a file does. A report
     * kept for the page and served for the file would carry it out.
     */
    #[Test]
    public function a_file_without_tax_does_not_share_a_key_with_the_page_that_has_it(): void
    {
        $sees = [Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE];
        $same = function (array $permissions): bool {
            $scope = QualityScope::of($this->userWith($permissions, [$this->first]), [$this->first]);

            return $this->keyFor($scope) === app(AuthorityInView::class)->forAFile(fn (): string => $this->keyFor($scope));
        };

        self::assertFalse($same($sees));
        self::assertTrue($same([...$sees, Permissions::REPORTS_EXPORT, Permissions::TAX_EXPORT]));
        // Whoever sees none on the page has the same report in both.
        self::assertTrue($same([Permissions::ADMIN_VIEW_SYNC_HEALTH]));
    }

    #[Test]
    public function a_different_company_scope_does_not_share_a_key(): void
    {
        $user = $this->userWithEverything([$this->first, $this->second]);

        self::assertNotSame(
            $this->keyFor(QualityScope::of($user, [$this->first])),
            $this->keyFor(QualityScope::of($user, [$this->first, $this->second])),
        );
    }

    #[Test]
    public function the_same_companies_in_another_order_share_a_key(): void
    {
        // The scope is a set. Two requests that resolved the same companies in a different order
        // are the same question, and running twenty-four checks twice for them would be waste.
        $user = $this->userWithEverything([$this->first, $this->second]);

        self::assertSame(
            $this->keyFor(QualityScope::of($user, [$this->first, $this->second])),
            $this->keyFor(QualityScope::of($user, [$this->second, $this->first])),
        );
    }

    #[Test]
    public function a_narrowed_report_does_not_share_a_key_with_a_full_one(): void
    {
        // A narrowed report says in its methodology that it looked at a subset. Serving it to a
        // reader who asked for all twenty-four would be a claim about checks nobody ran.
        $user = $this->userWithEverything([$this->first]);
        $scope = QualityScope::of($user, [$this->first]);

        self::assertNotSame(
            $this->keyFor($scope),
            $this->keyFor($scope, ['missing_currency_rates']),
        );
        self::assertNotSame(
            $this->keyFor($scope, ['missing_currency_rates']),
            $this->keyFor($scope, ['missing_product_costs']),
        );
    }

    #[Test]
    public function a_settings_change_or_a_finished_sync_moves_the_key(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $scope = QualityScope::of($user, [$this->first]);

        $before = $this->keyFor($scope);
        KpiCacheVersion::bump();

        self::assertNotSame($before, $this->keyFor($scope));
    }

    #[Test]
    public function a_second_read_of_the_same_question_does_not_run_the_checks_again(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $scope = QualityScope::of($user, [$this->first]);
        $cache = app(QualityCache::class);

        $runs = 0;
        $build = function () use (&$runs): array {
            $runs++;

            return $this->aReport();
        };

        $cache->remember($scope, null, $build);
        $read = $cache->remember($scope, null, $build);

        self::assertSame(1, $runs, 'the second read should have been served from the cache');
        self::assertInstanceOf(Finding::class, $read['confirmed'][0]);
        self::assertSame('missing_currency_rates', $read['confirmed'][0]->check);
    }

    #[Test]
    public function the_stored_payload_is_plain_data(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $scope = QualityScope::of($user, [$this->first]);

        app(QualityCache::class)->remember($scope, null, fn (): array => $this->aReport());

        $stored = Cache::get($this->keyFor($scope));

        self::assertIsArray($stored);

        $objects = [];
        array_walk_recursive($stored, static function (mixed $leaf) use (&$objects): void {
            if (is_object($leaf) || is_resource($leaf)) {
                $objects[] = get_debug_type($leaf);
            }
        });

        self::assertSame([], $objects, 'the cached payload must hold no objects');
    }

    #[Test]
    public function a_payload_of_the_wrong_shape_is_rebuilt_rather_than_served(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $scope = QualityScope::of($user, [$this->first]);

        Cache::put($this->keyFor($scope), [
            'scope' => [],
            'counts' => [],
            'severities' => [],
            'methodology' => [],
            'confirmed' => [['check' => 'missing_currency_rates']],
            'warnings' => [],
            'unknowns' => [],
            'healthy' => [],
        ], 60);

        $runs = 0;
        $read = app(QualityCache::class)->remember($scope, null, function () use (&$runs): array {
            $runs++;

            return $this->aReport();
        });

        self::assertSame(1, $runs, 'a finding missing its state and title must not be served');
        self::assertInstanceOf(Finding::class, $read['confirmed'][0]);
    }

    #[Test]
    public function the_cache_covers_every_list_the_report_returns(): void
    {
        // A real report, so this fails when `QualityCenter` grows a fifth list of findings and
        // `QualityCache::LISTS` is not told about it — which would leave that list as plain
        // arrays on the way out of the cache and as objects on the way in, from one request to
        // the next.
        $user = $this->userWithEverything([$this->first]);
        $report = (new QualityCenter)->report(QualityScope::of($user, [$this->first]));

        $lists = [];

        foreach ($report as $name => $value) {
            if (is_array($value) && array_is_list($value) && ($value === [] || $value[0] instanceof Finding)) {
                $lists[] = $name;
            }
        }

        $known = (new ReflectionClass(QualityCache::class))->getConstant('LISTS');

        self::assertSame(
            $known,
            $lists,
            'QualityCenter returns a list of findings that QualityCache::LISTS does not name.',
        );
    }

    #[Test]
    public function every_field_of_a_finding_survives_the_cache(): void
    {
        $finding = new Finding(
            check: 'missing_currency_rates',
            state: Finding::CONFIRMED,
            severity: Finding::HIGH,
            title: ['en' => 'title-en', 'ar' => 'title-ar'],
            detail: ['en' => 'detail-en', 'ar' => 'detail-ar'],
            dataset: 'exchange rates',
            evidence: ['months' => ['2026-01'], 'documents' => 12],
            affectedMetrics: ['revenue', 'collections'],
            remediation: ['en' => 'fix-en', 'ar' => 'fix-ar'],
            retryAvailable: true,
            retryAction: 'api.v1.admin.sync.run',
            connectionId: 3,
            connection: 'Main',
            companyId: $this->first,
            company: 'First',
            lastVerifiedAt: '2026-12-18 09:00',
        );

        $back = Finding::fromCacheArray(json_decode((string) json_encode($finding->toCacheArray()), true));

        foreach ((new ReflectionClass(Finding::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();

            self::assertSame(
                $finding->{$name},
                $back->{$name},
                $name.' did not survive the cache. Add it to Finding::toCacheArray() and fromCacheArray().',
            );
        }
    }

    /** A report shaped like a real one, with one finding in it. */
    private function aReport(): array
    {
        return [
            'scope' => ['companies' => [$this->first]],
            'counts' => ['confirmed' => 1, 'warnings' => 0, 'unknowns' => 0, 'healthy' => 0],
            'severities' => [Finding::HIGH => 1],
            'confirmed' => [new Finding(
                check: 'missing_currency_rates',
                state: Finding::CONFIRMED,
                severity: Finding::HIGH,
                title: ['en' => 'Missing currency rates', 'ar' => 'أسعار صرف ناقصة'],
                detail: ['en' => 'One month has no rate.', 'ar' => 'شهر واحد بلا سعر.'],
                dataset: 'exchange rates',
            )],
            'warnings' => [],
            'unknowns' => [],
            'healthy' => [],
            'methodology' => ['ran' => 1],
        ];
    }

    /** @param list<string>|null $only */
    private function keyFor(QualityScope $scope, ?array $only = null): string
    {
        $method = new ReflectionMethod(QualityCache::class, 'key');

        return $method->invoke(app(QualityCache::class), $scope, $only);
    }
}
