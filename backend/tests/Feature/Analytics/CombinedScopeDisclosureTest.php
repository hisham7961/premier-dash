<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\DateRange;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A combined reading says that it is not a consolidation — CFO/money-agg.
 *
 * `docs/v3/DATA_ISOLATION_ARCHITECTURE.md:191-194` states, under "Not guaranteed", that
 * "Combined figures are management aggregation. No intercompany elimination is implemented,
 * and nothing in the product calls a combined figure a consolidated financial statement."
 * That is true, and it appeared on no screen and in no payload — so an owner who selects all
 * their companies and reads receivables grossed up by a transfer between two of them had been
 * told, in a document they have never opened.
 *
 * The key is on the reading, not on the figure: which figures an elimination would move
 * depends on how the owner's chart of accounts types its intercompany control account, and the
 * thing we can state without qualification is that no elimination was performed.
 */
final class CombinedScopeDisclosureTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_combined_finance_payload_says_intercompany_is_not_eliminated(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $second = Company::query()->where('odoo_id', 2)->firstOrFail();

        $meta = app(KpiService::class)->meta($this->metricsFor([$first->id, $second->id]));

        self::assertArrayHasKey('intercompany_not_eliminated', $meta);
        self::assertTrue($meta['intercompany_not_eliminated']);
    }

    #[Test]
    public function one_companys_own_reading_carries_no_such_caveat(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $meta = app(KpiService::class)->meta($this->metricsFor([$first->id]));

        // A single company's books need no elimination, so the key is false rather than absent:
        // a client that renders it conditionally must be able to tell "not applicable" from
        // "this payload predates the disclosure".
        self::assertArrayHasKey('intercompany_not_eliminated', $meta);
        self::assertFalse($meta['intercompany_not_eliminated']);
    }

    /** @param  list<int>  $companyIds */
    private function metricsFor(array $companyIds): MetricContext
    {
        $user = $this->userWithEverything($companyIds);
        $this->actingAs($user);

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, $companyIds),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }
}
