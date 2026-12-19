<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BudgetDetector;
use App\Domain\Notifications\Detectors\DailySummaryDetector;
use App\Domain\Notifications\Detectors\ExecutiveBriefDetector;
use App\Domain\Notifications\Detectors\TargetDetector;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use ArrayObject;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a scheduled detector may read on a reader's behalf.
 *
 * Four detectors resolved their scope with `CompanyContext::resolve($user)` and no ids, and that
 * call returns EVERY company the person may see without ever asking `mayCombine()`. So a reader
 * holding companies in two Odoo accounts — and no `reports.view_combined` — was served a combined
 * figure spanning both in a push notification they never asked for, and the executive brief then
 * put a real customer's name in it. §58 says never combine companies by default; the interactive
 * path obeys it and these four did not, which is worse than the interactive case rather than
 * equal to it: there is no click to decline a notification.
 *
 * `DeliverScheduledReports::deliver()` is the model and had the fix already — it resolves twice,
 * `CompanyContext::resolve($user, ScopeSelection::resolve($user, null))`, so §7's remembered
 * choice decides and one company is the fallback.
 *
 * The assertions here read the scope the detector actually resolved. Calling a detector directly
 * leaves the scoped `CompanyContext` holding its last answer — `NotificationEngine` resets it at
 * the end of a real run, and these tests are not a real run — so the scope is observable, which
 * is the cause itself rather than a proxy for it. One case goes further and reads the scope that
 * reached a finding, because a context narrowed and then ignored would pass the other four.
 */
final class DetectorCompanyScopeTest extends TestCase
{
    use RefreshDatabase;

    private const MORNING = '2026-07-15 07:25:00';

    private Company $alphaCompany;

    private Company $betaCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::MORNING, 'Asia/Kuwait'));
        $this->seedPermissions();

        [, $alphaFirst] = $this->seedCompanies();

        $beta = OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://second-account.odoo.com',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $this->alphaCompany = $alphaFirst;
        $this->betaCompany = Company::query()->create([
            'odoo_connection_id' => $beta->id,
            'odoo_id' => 1,
            'name' => 'Beta First Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 3,
        ]);
    }

    /**
     * None of the four may reach a combined, two-account scope the reader never asked for.
     *
     * Each is driven on a reader holding one company in each Odoo account and holding no
     * `reports.view_combined`. The honest scope for them is ONE company — §7's fallback — and
     * before this fix every one of these resolved to both.
     */
    #[Test]
    public function no_detector_combines_two_accounts_for_a_reader_who_may_not_combine(): void
    {
        $reader = $this->readerWithoutCombined();

        foreach ($this->detectors() as $name => $detect) {
            iterator_to_array($detect());

            self::assertSame(
                [$this->alphaCompany->id],
                app(CompanyContext::class)->ids(),
                $name.' reached a scope spanning two Odoo accounts for a reader who cannot '
                .'combine companies and asked for nothing.',
            );
            self::assertFalse(
                app(CompanyContext::class)->isCombined(),
                $name.' resolved a combined scope.',
            );
        }

        self::assertFalse($reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED));
    }

    /**
     * The remembered choice is honoured, which is the other half of §7.
     *
     * A reader who HAS chosen both companies, and may combine them, gets both. Narrowing to one
     * regardless would be the opposite failure: a notification about a third of the business
     * presented as the business.
     */
    #[Test]
    public function a_remembered_and_authorised_selection_is_what_the_detector_reads(): void
    {
        $reader = $this->userWith(
            [
                Permissions::DASHBOARD_VIEW,
                Permissions::TARGETS_VIEW,
                Permissions::SALES_VIEW,
                Permissions::FINANCE_VIEW,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [$this->alphaCompany->id, $this->betaCompany->id],
        );

        app(ScopeSelection::class)->remember($reader, [$this->alphaCompany->id, $this->betaCompany->id]);

        foreach ($this->detectors() as $name => $detect) {
            iterator_to_array($detect());

            self::assertEqualsCanonicalizing(
                [$this->alphaCompany->id, $this->betaCompany->id],
                app(CompanyContext::class)->ids(),
                $name.' ignored a selection the reader made and may still see.',
            );
        }
    }

    /**
     * The narrowed scope reaches the findings, not only the context object.
     *
     * The brief is the one that puts a real customer's name in a push notification, so the scope
     * a finding was computed under is the thing that matters. A stub detector records the
     * `MetricContext` it is handed.
     */
    #[Test]
    public function the_brief_assembles_its_findings_under_the_narrowed_scope(): void
    {
        $this->readerWithoutCombined();

        // An ArrayObject rather than a captured local: the detector is constructed once and has
        // to write somewhere the test can read afterwards.
        $seen = new ArrayObject;

        $engine = new InsightEngine([
            new class($seen) implements Detector
            {
                public function __construct(private readonly ArrayObject $seen) {}

                public function key(): string
                {
                    return 'scope_probe';
                }

                public function permission(): ?string
                {
                    return null;
                }

                /** @return list<Insight> */
                public function detect(MetricContext $context, User $user): array
                {
                    $this->seen[] = $context->companyIds;

                    return [new Insight(
                        kind: 'scope_probe',
                        severity: Insight::URGENT,
                        title: ['en' => 'Something happened', 'ar' => 'حدث شيء'],
                        body: ['en' => 'Body', 'ar' => 'النص'],
                        subject: 'scope_probe',
                    )];
                }
            },
        ]);

        iterator_to_array((new ExecutiveBriefDetector($engine))->detect($this->window()));

        self::assertSame(
            [[$this->alphaCompany->id]],
            $seen->getArrayCopy(),
            'The brief computed its findings over both Odoo accounts.',
        );
    }

    /**
     * A reader in two accounts who may not combine them and has chosen nothing.
     *
     * Every permission the four detectors gate on, and deliberately NOT
     * `reports.view_combined`: `userWithEverything` would hand over that one too and the case
     * would prove nothing.
     */
    private function readerWithoutCombined(): User
    {
        return $this->userWith(
            [
                Permissions::DASHBOARD_VIEW,
                Permissions::TARGETS_VIEW,
                Permissions::SALES_VIEW,
                Permissions::FINANCE_VIEW,
            ],
            [$this->alphaCompany->id, $this->betaCompany->id],
        );
    }

    /**
     * The four detectors that resolve a scope of their own, each as a callable.
     *
     * @return array<string, callable(): iterable<mixed>>
     */
    private function detectors(): array
    {
        $window = $this->window();

        return [
            'ExecutiveBriefDetector' => fn (): iterable => app(ExecutiveBriefDetector::class)->detect($window),
            'BudgetDetector' => fn (): iterable => app(BudgetDetector::class)->detect($window),
            'DailySummaryDetector' => fn (): iterable => app(DailySummaryDetector::class)->detect($window),
            'TargetDetector' => fn (): iterable => app(TargetDetector::class)->detect($window),
        ];
    }

    private function window(): DetectionWindow
    {
        $now = CarbonImmutable::now();

        return new DetectionWindow($now->subMinutes(10), $now, isFirstRun: false);
    }
}
