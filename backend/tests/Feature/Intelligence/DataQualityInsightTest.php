<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\DataQualityIssues;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Quality\Finding;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §30's confirmed findings, carried to the screen where the figures they spoil are read.
 *
 * The Data Quality Center is a page somebody has to open. This card is the half of §30 that goes
 * looking for the reader instead — *"The AI must consume relevant data quality warnings"* — and the
 * three things worth proving about it are that it carries only what is **confirmed**, that its
 * severity follows the worst finding rather than the count, and that it never reaches a reader who
 * could not open the page it points at.
 */
final class DataQualityInsightTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first, $this->second] = $this->seedCompanies();
    }

    // ---------------------------------------------------------------- the card

    #[Test]
    public function a_confirmed_finding_becomes_one_card_that_names_what_it_spoils(): void
    {
        $this->anInvoiceWhoseTaxIsNotMirrored($this->first->id);

        $insight = $this->only($this->detect($this->owner()));

        self::assertSame('data_quality_issues', $insight->kind);
        self::assertSame(Insight::NOTABLE, $insight->severity);
        self::assertSame(Finding::MEDIUM, $insight->figures['worst_severity']);
        self::assertGreaterThanOrEqual(1, $insight->figures['confirmed_findings']);
        self::assertContains('tax_collected', $insight->figures['affected_figures']);

        // The card's only action is the page, and the route is the page a reader can open.
        self::assertSame('/admin/data-quality', $insight->where['route']);
        self::assertNotSame('', $insight->action['ar']);
    }

    #[Test]
    public function the_card_is_urgent_when_the_worst_finding_is(): void
    {
        // A subscription source the connection can see and cannot read: §17 says the figures are
        // withheld rather than guessed, and §30 calls that a confirmed, high finding.
        DB::table('odoo_connections')->where('id', $this->connection->id)->update([
            'subscription_state' => 'not_readable',
            'subscription_probed_at' => now(),
        ]);

        $insight = $this->only($this->detect($this->owner()));

        self::assertSame(Insight::URGENT, $insight->severity);
        self::assertSame(Finding::HIGH, $insight->figures['worst_severity']);
    }

    #[Test]
    public function a_mirror_with_nothing_confirmed_produces_no_card_at_all(): void
    {
        self::assertSame([], $this->detect($this->owner()));
    }

    #[Test]
    public function the_card_says_how_many_conditions_could_not_be_evaluated(): void
    {
        $this->anInvoiceWhoseTaxIsNotMirrored($this->first->id);

        $insight = $this->only($this->detect($this->owner()));

        // Unknowns are not a decoration. A card that counted only what it found would read as a
        // statement that nothing else is wrong, which is the one thing it must not say.
        self::assertGreaterThanOrEqual(1, $insight->figures['unknown_conditions']);
        self::assertStringContainsString(
            (string) $insight->figures['unknown_conditions'],
            $insight->limitations[1]['en'],
        );
        self::assertStringContainsString('مجهولة', $insight->limitations[1]['ar']);
    }

    // ---------------------------------------------------------------- the boundary

    #[Test]
    public function a_company_outside_the_scope_raises_nothing(): void
    {
        $this->anInvoiceWhoseTaxIsNotMirrored($this->second->id);

        $user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::FINANCE_VIEW],
            [$this->first->id],
        );

        self::assertSame([], $this->detect($user, [$this->first->id]));
    }

    #[Test]
    public function the_engine_withholds_the_card_from_a_reader_who_cannot_open_the_page(): void
    {
        $this->anInvoiceWhoseTaxIsNotMirrored($this->first->id);

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first->id]);
        $found = app(InsightEngine::class)->detect($this->context($reader), $reader);

        self::assertContains('data_quality_issues', $found['withheld']);
        self::assertNotContains('data_quality_issues', array_map(
            static fn (Insight $i): string => $i->kind,
            $found['insights'],
        ));

        // And nothing about the finding reached them by the back door of a figure name.
        self::assertStringNotContainsString('affected_figures', json_encode(array_map(
            static fn (Insight $i): array => $i->jsonSerialize(),
            $found['insights'],
        )));
    }

    #[Test]
    public function the_permission_is_the_one_the_page_itself_asks_for(): void
    {
        self::assertSame(Permissions::ADMIN_VIEW_SYNC_HEALTH, (new DataQualityIssues)->permission());
    }

    // ---------------------------------------------------------------- fixtures

    /** @return list<Insight> */
    private function detect(User $user, ?array $companyIds = null): array
    {
        $found = app(DataQualityIssues::class)->detect($this->context($user, $companyIds), $user);

        self::assertIsArray($found, 'The detector reported unavailable.');

        return $found;
    }

    private function context(User $user, ?array $companyIds = null): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, $companyIds),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    private function owner(): User
    {
        return $this->userWithEverything([$this->first->id, $this->second->id]);
    }

    /** @param  list<Insight>  $found */
    private function only(array $found): Insight
    {
        self::assertCount(1, $found, 'Expected exactly one data quality card.');

        return $found[0];
    }

    /** A posted invoice carrying tax that the mirror holds no tax line for. */
    private function anInvoiceWhoseTaxIsNotMirrored(int $companyId): void
    {
        DB::table('invoices')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId,
            'name' => 'INV-'.random_int(1000, 9999),
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '5.000',
            'amount_total' => '105.000',
            'amount_residual' => '105.000',
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
