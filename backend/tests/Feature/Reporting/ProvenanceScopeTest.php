<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Reporting\ReportMeta;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Whose mirror the provenance line is describing, and which of its steps.
 *
 * The one sentence that tells an owner whether to trust a delivered file is "the data behind this
 * was last pulled from Odoo at …", and it used to be read as the NEWEST step of EVERY account. Two
 * things are wrong with that and both err towards over-trust:
 *
 *  - with one account healthy and a second a month behind — the ordinary state when an account is
 *    added, or when one connection's sync breaks — a file holding only the second account's
 *    figures claimed to be minutes old;
 *  - and within one account, the newest step rather than the oldest, which overstates it again: a
 *    figure built from sales and invoices is only as current as whichever of the two last
 *    succeeded.
 */
final class ProvenanceScopeTest extends TestCase
{
    use RefreshDatabase;

    private int $alphaCompany;

    private int $betaCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alphaCompany = $alphaFirst->id;
        $this->betaCompany = $betaFirst->id;

        // Alpha synced a minute ago. Beta is a month behind, and its own two steps disagree.
        $this->checkpoint($alpha->id, $alphaFirst->id, 'sales_orders', '2026-12-19 07:09:00');
        $this->checkpoint($beta->id, $betaFirst->id, 'sales_orders', '2026-11-19 06:00:00');
        $this->checkpoint($beta->id, $betaFirst->id, 'invoices', '2026-11-04 05:00:00');
    }

    #[Test]
    public function a_beta_scoped_export_reports_betas_own_timestamp(): void
    {
        $meta = ReportMeta::build(['companies' => [$this->betaCompany], 'from' => '2026-11-01', 'to' => '2026-11-30'], 'en');

        // Beta's own oldest step, in business time: 2026-11-04 05:00 UTC is 08:00 in Kuwait.
        // Alpha's 2026-12-19 07:09 describes an account holding none of this file's rows.
        self::assertSame('2026-11-04 08:00', $meta['synced']);
    }

    #[Test]
    public function provenance_reports_the_oldest_step_of_the_account_and_not_the_newest(): void
    {
        // Within beta alone: two steps, a fortnight apart. The figures in a file are only as
        // current as whichever of the steps behind them last succeeded.
        $asOf = app(ProvenanceLine::class)->dataAsOf([$this->betaCompany]);

        self::assertNotNull($asOf);
        self::assertSame('2026-11-04T05:00:00+00:00', $asOf->utc()->toIso8601String());
    }

    #[Test]
    public function a_file_covering_both_accounts_is_as_old_as_the_older_of_them(): void
    {
        $meta = ReportMeta::build(['companies' => [$this->alphaCompany, $this->betaCompany]], 'en');

        self::assertSame('2026-11-04 08:00', $meta['synced']);
    }

    #[Test]
    public function an_account_that_has_never_synced_has_no_date_to_state(): void
    {
        SyncCheckpoint::query()->delete();

        $meta = ReportMeta::build(['companies' => [$this->betaCompany]], 'en');

        // Missing data is never a zero and never today's date: the block omits the line.
        self::assertNull($meta['synced']);
        self::assertNull(app(ProvenanceLine::class)->statedAt([$this->betaCompany]));
    }

    private function checkpoint(int $connectionId, int $companyId, string $step, string $at): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connectionId,
            'company_id' => $companyId,
            'step_key' => $step,
            'model' => $step,
            'last_success_at' => CarbonImmutable::parse($at),
        ]);
    }
}
