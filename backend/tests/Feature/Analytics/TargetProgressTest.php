<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\TargetDetector;
use App\Domain\Notifications\NotificationTypes;
use App\Models\SalesTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsABudgetLedger;
use Tests\TestCase;

/**
 * A target is measured by the figure it was set on, in the companies it was set for.
 *
 * The first company invoiced 11,000 in September, the second 50,000.
 */
final class TargetProgressTest extends TestCase
{
    use BuildsABudgetLedger;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBudgetLedger();
        $this->user = $this->userWithEverything([$this->companyId, $this->secondCompanyId]);
        $this->actingAs($this->user);
    }

    #[Test]
    public function targets_set_on_two_different_figures_are_two_answers_and_never_one_sum(): void
    {
        $this->target('gross_profit', '4000.000');
        $this->target('net_invoiced_sales', '10000.000');

        $progress = $this->progress([$this->companyId]);

        self::assertSame(
            ['net_invoiced_sales', '10000.000000', '110.00', '-1000.000000'],
            [$progress['metric_key'], $progress['target']->money()?->toDecimalString(), $progress['percent']->decimal(), $progress['remaining']->money()?->toDecimalString()],
        );
        self::assertSame(['net_invoiced_sales', 'gross_profit'], array_column($progress['by_metric'], 'metric_key'));
        self::assertSame('4000.000000', $progress['by_metric'][1]['target']->money()?->toDecimalString());
    }

    #[Test]
    public function one_companys_target_is_not_reached_by_another_companys_sales(): void
    {
        $this->target('net_invoiced_sales', '20000.000');

        $both = $this->progress([$this->companyId, $this->secondCompanyId]);

        // 11,000 of 20,000, whoever else is in view.
        self::assertSame(['11000.000000', '55.00'], [$both['achieved']->money()?->toDecimalString(), $both['percent']->decimal()]);
        self::assertSame([$this->companyId], array_column($both['companies'], 'id'));
        self::assertSame([$this->secondCompanyId], array_column($both['without_target'], 'id'));
        self::assertNotSame('', $both['without_target'][0]['name']);
    }

    #[Test]
    public function the_targets_of_two_companies_on_one_figure_are_added_and_measured_over_both(): void
    {
        $this->target('net_invoiced_sales', '20000.000');
        $this->target('net_invoiced_sales', '102000.000', $this->secondCompanyId);

        $both = $this->progress([$this->companyId, $this->secondCompanyId]);

        // 61,000 of 122,000.
        self::assertSame(['122000.000000', '50.00', []], [$both['target']->money()?->toDecimalString(), $both['percent']->decimal(), $both['without_target']]);
    }

    #[Test]
    public function the_dashboard_carries_each_figure_a_target_is_set_on(): void
    {
        $this->target('net_invoiced_sales', '10000.000');
        $this->target('gross_profit', '4000.000');

        $target = $this->getJson("/api/v1/dashboard?range=month_to_date&companies[]={$this->companyId}")->assertOk()->json('data.target');

        self::assertSame('110.00', $target['percent']['value']);
        self::assertSame(['net_invoiced_sales', 'gross_profit'], array_column($target['by_metric'], 'metric_key'));
    }

    #[Test]
    public function a_target_that_is_reached_is_announced_by_name_beside_one_that_is_not(): void
    {
        $this->target('net_invoiced_sales', '10000.000');
        // 14 % of it with 17 of 30 days gone.
        $this->target('gross_profit', '78571.000');

        $alerts = array_values(array_filter(
            [...(new TargetDetector(app(TargetMetrics::class)))->detect(new DetectionWindow(
                CarbonImmutable::parse('2026-09-17 08:50', 'UTC'), CarbonImmutable::parse('2026-09-17 09:00', 'UTC'), isFirstRun: false,
            ))],
            fn (Candidate $alert): bool => $alert->onlyForUserId === (int) $this->user->id,
        ));

        self::assertSame(NotificationTypes::TARGET_REACHED, $alerts[0]->type);
        self::assertSame('110% of this month\'s target for net invoiced sales.', $alerts[0]->body);
        self::assertStringContainsString('صافي المبيعات المفوترة', (string) $alerts[0]->bodyAr);
        self::assertCount(count(array_unique(array_map(static fn (Candidate $alert): string => $alert->dedupeKey, $alerts))), $alerts);
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function progress(array $companies): array
    {
        return app(TargetMetrics::class)->progress(
            MetricContext::from($this->contextFor($this->user, $companies), DateRange::of('2026-09-01', '2026-09-30', 'custom'), 'KWD'),
            'month',
        );
    }

    private function target(string $metric, string $amount, ?int $companyId = null): void
    {
        SalesTarget::query()->create([
            'company_id' => $companyId ?? $this->companyId, 'metric' => $metric, 'period_type' => 'month',
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'target_amount' => $amount, 'currency_code' => 'KWD',
        ]);
    }
}
