<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\InventoryThreshold;
use App\Models\ReportExport;
use App\Models\SalesTarget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The trail tells of a company to whoever holds it, and of several to whoever holds them all. And what
 * is asked about a record of another company is answered like one that never was.
 */
final class TrailReadersTest extends TestCase
{
    use RefreshDatabase;

    private Company $mine;

    private Company $alsoMine;

    private Company $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->mine, $this->alsoMine, , $this->theirs] = $this->seedTwoConnections();
    }

    #[Test]
    public function a_file_of_one_company_is_told_to_whoever_holds_that_company(): void
    {
        $colleague = $this->userWith([Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS, Permissions::DASHBOARD_VIEW], [$this->theirs->id]);
        $this->actingAs($colleague)->postJson('/api/v1/exports', ['report' => 'sales_orders', 'format' => 'csv', 'mode' => 'sync', 'from' => '2026-01-01', 'to' => '2026-01-31'])->assertSuccessful();

        self::assertSame($this->theirs->id, AuditLog::query()->where('action', 'export.created')->sole()->company_id);
        self::assertSame([], $this->told($this->mine));
        self::assertSame(['export.created'], $this->told($this->theirs));
    }

    #[Test]
    public function a_file_of_several_is_told_to_whoever_holds_all_of_them_and_to_the_owner(): void
    {
        $file = $this->fileOf([$this->mine->id, $this->theirs->id]);

        foreach (['export.held', 'export.cancelled', 'export.failed', 'export.downloaded'] as $act) {
            app(AuditLogger::class)->log($act, $file, context: ['report' => 'sales_orders']);
        }

        self::assertSame([$this->mine->id, $this->theirs->id], AuditLog::query()->where('action', 'export.held')->sole()->context['companies']);
        self::assertSame([], $this->told($this->mine));
        self::assertSame([], $this->told($this->theirs));
        self::assertCount(4, $this->told($this->mine, $this->theirs));
        self::assertCount(4, $this->tell($this->userWith([], [], true), 'export.'));
    }

    /** They were written before an entry said whose figures it is about. Nothing on record is rewritten. */
    #[Test]
    public function an_older_entry_is_judged_by_the_file_it_is_about_and_by_what_it_says_itself(): void
    {
        $file = $this->fileOf([$this->mine->id, $this->theirs->id]);
        $this->older('export.held', ReportExport::class, $file->id, ['report' => 'sales_orders']);
        $this->older('export.created', ReportExport::class, $file->id + 500, ['filters' => ['companies' => [$this->theirs->id], 'from' => '2026-01-01']]);
        $this->older('export.created', ReportExport::class, $file->id + 501, ['filters' => ['companies' => [$this->mine->id], 'legal_entity_id' => null]]);

        self::assertSame(['export.created'], $this->told($this->mine));
        self::assertCount(3, $this->told($this->mine, $this->theirs));
    }

    /** Somebody let into the company and not into the legal entity the file is about. */
    #[Test]
    public function a_file_about_a_legal_entity_takes_that_entity_as_well(): void
    {
        $this->older('export.created', ReportExport::class, 700, ['filters' => ['companies' => [$this->mine->id], 'legal_entity_ids' => [987654]]]);

        self::assertSame([], $this->told($this->mine));
    }

    #[Test]
    public function a_rule_of_stock_is_filed_under_its_company_and_an_older_entry_about_one_is_judged_by_the_rule(): void
    {
        $colleague = $this->userWith([Permissions::ADMIN_VIEW, Permissions::INVENTORY_MANAGE_THRESHOLDS, Permissions::INVENTORY_VIEW], [$this->theirs->id]);
        $this->actingAs($colleague)->postJson('/api/v1/admin/thresholds', ['company_id' => $this->theirs->id, 'low_stock_qty' => 5, 'expiry_warning_days' => 30])->assertCreated();
        $rule = InventoryThreshold::query()->sole();
        $this->older('admin.threshold_created', InventoryThreshold::class, $rule->id, ['scope' => 'company']);

        self::assertSame([], $this->told($this->mine, for: 'admin.threshold_created'));
        self::assertCount(2, $this->told($this->theirs, for: 'admin.threshold_created'));
    }

    #[Test]
    public function an_act_on_an_account_is_told_to_everybody_without_the_numbers_of_companies_they_do_not_hold(): void
    {
        $this->older('admin.company_access_changed', User::class, 1, ['before' => [$this->mine->id], 'after' => [$this->mine->id, $this->theirs->id]]);

        $entry = $this->tell($this->reader($this->mine), 'admin.company_access_changed')[0];
        self::assertSame([[$this->mine->id], [$this->mine->id], 1], [$entry['context']['before'], $entry['context']['after'], $entry['context']['other_companies']]);

        $whole = $this->tell($this->reader($this->mine, $this->theirs), 'admin.company_access_changed')[0];
        self::assertSame([$this->mine->id, $this->theirs->id], $whole['context']['after']);
        self::assertArrayNotHasKey('other_companies', $whole['context']);
    }

    #[Test]
    public function another_companys_goal_answers_like_a_goal_nobody_has(): void
    {
        $goal = new SalesTarget;
        $goal->forceFill([
            'company_id' => $this->theirs->id, 'metric' => 'revenue', 'period_type' => 'month', 'period_start' => '2026-01-01',
            'period_end' => '2026-01-31', 'target_amount' => '10', 'currency_code' => 'KWD',
        ])->save();
        $reader = $this->userWith([Permissions::TARGETS_VIEW, Permissions::TARGETS_MANAGE, Permissions::SALES_VIEW], [$this->mine->id]);

        foreach ([$goal->id, $goal->id + 1000] as $number) {
            $this->actingAs($reader)->patchJson('/api/v1/targets/'.$number, ['target_amount' => 'no number'])->assertNotFound();
            $this->actingAs($reader)->deleteJson('/api/v1/targets/'.$number)->assertNotFound();
        }

        self::assertNotNull($goal->fresh());
    }

    /** @return list<string> the acts told to somebody who reads the trail and holds these companies */
    private function told(Company $first, ?Company $second = null, string $for = 'export.'): array
    {
        return array_column($this->tell($second === null ? $this->reader($first) : $this->reader($first, $second), $for), 'action');
    }

    /** @return list<array<string, mixed>> */
    private function tell(User $reader, string $acts): array
    {
        $answer = $this->actingAs($reader)->getJson('/api/v1/admin/audit-log?action='.$acts)->assertOk();
        // That a kind of act was recorded is an answer of its own.
        $kinds = array_values(array_filter($answer->json('meta.actions'), static fn (string $one): bool => str_starts_with($one, $acts)));
        self::assertEqualsCanonicalizing(array_values(array_unique(array_column($answer->json('data'), 'action'))), $kinds);

        return $answer->json('data');
    }

    private function reader(Company ...$companies): User
    {
        return $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG], array_map(static fn (Company $one): int => (int) $one->id, $companies));
    }

    /** @param  list<int>  $companies */
    private function fileOf(array $companies): ReportExport
    {
        return ReportExport::query()->create([
            'user_id' => $this->userWith([], $companies)->id, 'report_key' => 'sales_orders', 'format' => 'csv', 'filters' => ['companies' => $companies],
            'status' => ReportExport::COMPLETED, 'download_token' => str_repeat('a', 64),
        ]);
    }

    /** @param  array<string, mixed>  $context */
    private function older(string $action, string $about, int $number, array $context): void
    {
        AuditLog::query()->create(['actor_type' => 'user', 'action' => $action, 'subject_type' => $about, 'subject_id' => (string) $number, 'context' => $context]);
    }
}
