<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Monitoring\Watch\AuditWatcher;
use App\Domain\Legal\Monitoring\Watch\BorderWatcher;
use App\Domain\Legal\Monitoring\Watch\DutyWatcher;
use App\Domain\Legal\Monitoring\Watch\FilingWatcher;
use App\Domain\Legal\Monitoring\Watch\InvoiceWatcher;
use App\Domain\Legal\Monitoring\Watch\LawWatcher;
use App\Domain\Legal\Monitoring\Watch\LimitWatcher;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\PaperWatcher;
use App\Domain\Legal\Monitoring\Watch\ReadsTheBooks;
use App\Domain\Legal\Monitoring\Watch\RenewalWatcher;
use App\Domain\Legal\Monitoring\Watch\RiskWatcher;
use App\Domain\Legal\Monitoring\Watch\SalesWatcher;
use App\Domain\Legal\Monitoring\Watch\SettlementWatcher;
use App\Domain\Legal\Monitoring\Watch\WatchedCompanies;
use App\Domain\Legal\Monitoring\Watch\Watchers;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\LegalNotices;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\WatchLegalEntity;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringFinding;
use App\Models\LegalMonitoringRun;
use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use App\Providers\Legal\BooksForMonitoring;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What the platform looks at without being asked: each subject at its own rhythm, one entity at a
 * time, telling what it found apart from what it could not look at.
 */
final class LegalMonitoringTest extends TestCase
{
    use BuildsAnApprovedRule;
    use BuildsASale;
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Jurisdiction $place;

    private Company $ours;

    private Company $theirs;

    private LegalEntity $entity;

    private LegalEntity $neighbour;

    protected function setUp(): void
    {
        parent::setUp();
        // A Sunday, the second day of the owner's week.
        $this->travelTo('2026-12-20 09:00:00');
        $this->seedPermissions();
        [, $this->ours, $this->theirs] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
        ]);
        $at = ['jurisdiction_id' => $this->place->id, 'functional_currency' => 'KWD', 'country_code' => 'KW'];
        $this->entity = $this->legalEntity($this->ours, $at + ['name' => 'Fixture Trading Co']);
        $this->neighbour = $this->legalEntity($this->theirs, $at + ['name' => 'Fixture Neighbour Co']);
    }

    /** @param  list<int>|null  $companiesWhenSet */
    private function look(string $cadence, ?LegalEntity $entity = null, ?array $companiesWhenSet = null, ?string $setAt = null): void
    {
        // The queue runs as nobody.
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);

        app()->call([new WatchLegalEntity(
            (int) ($entity ?? $this->entity)->id, $cadence, $setAt ?? CarbonImmutable::now()->toIso8601String(), $companiesWhenSet ?? [],
        ), 'handle']);
    }

    private function lastLook(string $subject, ?LegalEntity $entity = null): LegalMonitoringRun
    {
        return LegalMonitoringRun::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', ($entity ?? $this->entity)->id)->where('subject', $subject)
            ->orderByDesc('id')->firstOrFail();
    }

    /** @return array<string, array{company: ?int, all: int, new: int}> what the last look at a subject saw, by its code */
    private function seen(string $subject, ?LegalEntity $entity = null): array
    {
        return LegalMonitoringFinding::query()->withoutLegalEntityScope()
            ->where('legal_monitoring_run_id', $this->lastLook($subject, $entity)->id)->orderBy('id')->get()
            ->mapWithKeys(static fn (LegalMonitoringFinding $f): array => [$f->code => ['company' => $f->company_id, 'all' => $f->how_many, 'new' => $f->how_many_new]])
            ->all();
    }

    /** @return list<string> */
    private function notLooked(string $subject): array
    {
        return array_column($this->lastLook($subject)->not_looked, 'why');
    }

    private function readFromOdoo(string ...$steps): void
    {
        foreach ($steps as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->ours->odoo_connection_id, 'model' => 'fixture', 'step_key' => $step,
                'backfill_complete' => true, 'interval_seconds' => 900, 'last_success_at' => now(),
            ]);
        }
    }

    /** @param  array<string, mixed>  $with */
    private function order(Company $company, string $on, string $amount, array $with = []): SalesOrder
    {
        $id = $this->anOdooId();

        return SalesOrder::query()->withoutGlobalScopes()->create($with + [
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $company->id,
            'name' => 'SO-'.$id, 'state' => 'sale', 'invoice_status' => 'invoiced', 'date_order' => $on.' 09:00:00',
            'currency_code' => $company->currency_code, 'company_currency_code' => $company->currency_code,
            'amount_untaxed' => $amount, 'amount_total' => $amount,
        ]);
    }

    private function limit(string $amount, string $key = 'vat.registration', string $from = '2026-01-01', bool $publish = true): void
    {
        $this->approvedRule(
            $this->place, RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => $amount, 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER],
            key: $key, packCode: 'KW.vat', effectiveFrom: $from, publish: $publish,
        );
    }

    /** Another company of the same entity, in the same Odoo account. */
    private function secondCompany(): Company
    {
        $company = Company::query()->create([
            'odoo_connection_id' => $this->ours->odoo_connection_id, 'odoo_id' => 3, 'name' => 'Fixture Branch Company',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'is_selected' => true, 'sequence' => 3,
        ]);
        $this->linkCompany($this->entity, $company);

        return $company;
    }

    private function reader(LegalEntity $entity, string ...$also): User
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW, ...$also], [(int) $this->ours->id]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $entity->id]);

        return $reader;
    }

    // ── what is looked at, and how often ──────────────────────────────────────────────────────

    #[Test]
    public function what_ships_is_the_owners_five_groups_and_every_subject_has_one_watcher(): void
    {
        $by = [];

        foreach (MonitoringSubjects::DEFAULTS as $subject => $cadence) {
            $by[$cadence][] = $subject;
        }

        self::assertSame([
            'daily' => ['regulatory_changes', 'sales', 'tax_thresholds', 'critical_risks'],
            'weekly' => ['transactions', 'missing_invoices', 'missing_documents'],
            'monthly' => ['reconciliations', 'obligations', 'financial_readiness'],
            'quarterly' => ['risk', 'tax', 'international_transactions'],
            'annual' => ['filings', 'renewals', 'annual_audit'],
        ], $by);
        self::assertSame(MonitoringSubjects::all(), app(Watchers::class)->subjects());
    }

    #[Test]
    public function each_rhythm_is_one_named_entry_that_only_queues(): void
    {
        Queue::fake();
        $this->legalEntity(null, ['name' => 'Fixture Planned Co', 'kind' => LegalEntity::KIND_PLANNED]);
        $entries = collect(app(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'premier:watch-legal-entities'));

        self::assertCount(5, $entries);

        foreach (Recurrence::ALL as $cadence) {
            $one = $entries->filter(static fn ($event): bool => str_contains((string) $event->command, '--cadence='.$cadence));
            self::assertCount(1, $one, $cadence);
        }

        // The owner's week opens on a Saturday, so its look is offered from that day and not from Monday.
        self::assertSame('50 5 * * 6,0,1', $entries->first(static fn ($event): bool => str_contains((string) $event->command, 'weekly'))->expression);

        $this->artisan('premier:watch-legal-entities --cadence=daily')->assertSuccessful();
        Queue::assertPushed(WatchLegalEntity::class, 2);
        self::assertSame(0, LegalMonitoringRun::query()->withoutLegalEntityScope()->count());

        $this->artisan('premier:watch-legal-entities --cadence=fortnightly')->assertFailed();
    }

    #[Test]
    public function a_subject_moved_to_another_rhythm_is_looked_at_by_that_one_from_its_next_run(): void
    {
        $this->look(Recurrence::WEEKLY);
        self::assertSame(1, LegalMonitoringRun::query()->withoutLegalEntityScope()->where('subject', MonitoringSubjects::MISSING_INVOICES)->count());

        MonitoringSubjects::change(MonitoringSubjects::MISSING_INVOICES, Recurrence::DAILY, null);
        $this->look(Recurrence::DAILY);
        $this->travelTo('2026-12-27 09:00:00');
        $this->look(Recurrence::WEEKLY);

        self::assertSame(['week-2026-12-19', '2026-12-20'], LegalMonitoringRun::query()->withoutLegalEntityScope()
            ->where('subject', MonitoringSubjects::MISSING_INVOICES)->orderBy('id')->pluck('slot')->all());
        self::assertSame(2, LegalMonitoringRun::query()->withoutLegalEntityScope()
            ->where('subject', MonitoringSubjects::MISSING_DOCUMENTS)->count());
    }

    // ── each group finds what it is for ───────────────────────────────────────────────────────

    #[Test]
    public function the_daily_look_finds_a_rule_that_came_into_force_and_a_limit_that_was_passed_once_each(): void
    {
        $this->readFromOdoo('invoices', 'invoice_items', 'invoice_taxes');
        $this->limit('100000', from: '2026-12-20', publish: true);
        $this->look(Recurrence::DAILY, setAt: '2026-12-19T09:00:00+03:00');
        self::assertSame(1, $this->seen(MonitoringSubjects::REGULATORY_CHANGES)[LawWatcher::IN_FORCE]['all'] ?? 0);
        $ours = (int) $this->ours->id;
        self::assertSame([[MonitoringSubjects::REGULATORY_CHANGES, $ours]], $this->toTell());

        $this->travelTo('2026-12-21 09:00:00');
        $sold = fn (string $amount) => $this->aSale((int) $this->ours->odoo_connection_id, (int) $this->ours->id, 'out_invoice', $amount, '0', date: '2026-12-20');
        $sold('85000.000');
        $this->look(Recurrence::DAILY);

        self::assertSame([LimitWatcher::NEAR => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::TAX_THRESHOLDS));
        // The rule was news yesterday and is not news today.
        self::assertSame([], $this->seen(MonitoringSubjects::REGULATORY_CHANGES));

        $this->travelTo('2026-12-22 09:00:00');
        $sold('15000.000');
        $this->look(Recurrence::DAILY);
        self::assertSame([LimitWatcher::PASSED => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::TAX_THRESHOLDS));
        self::assertSame([[MonitoringSubjects::TAX_THRESHOLDS, $ours]], $this->toTell());

        // Still over the limit tomorrow, which is found again and is nothing new.
        $this->travelTo('2026-12-23 09:00:00');
        $this->look(Recurrence::DAILY);
        self::assertSame([LimitWatcher::PASSED => ['company' => null, 'all' => 1, 'new' => 0]], $this->seen(MonitoringSubjects::TAX_THRESHOLDS));
        self::assertSame([], $this->toTell());

        // And the entity beside it, under the same law with no sales, has passed nothing.
        $this->look(Recurrence::DAILY, $this->neighbour);
        self::assertArrayNotHasKey(LimitWatcher::PASSED, $this->seen(MonitoringSubjects::TAX_THRESHOLDS, $this->neighbour));
    }

    #[Test]
    public function sales_that_moved_a_great_deal_are_told_apart_from_sales_nobody_could_read(): void
    {
        $this->look(Recurrence::DAILY);
        self::assertSame([], $this->seen(MonitoringSubjects::SALES));
        self::assertSame(['orders_were_never_read'], $this->notLooked(MonitoringSubjects::SALES));

        $this->readFromOdoo('sales_orders');
        $this->order($this->ours, '2026-11-10', '1000.000');
        $this->order($this->ours, '2026-12-10', '1240.000');
        $this->travelTo('2026-12-21 09:00:00');
        $this->look(Recurrence::DAILY);
        self::assertSame([], $this->seen(MonitoringSubjects::SALES), 'a movement under the distance chosen is no finding');
        self::assertSame([], $this->notLooked(MonitoringSubjects::SALES));

        $this->order($this->ours, '2026-12-11', '10.000');
        $this->travelTo('2026-12-22 09:00:00');
        $this->look(Recurrence::DAILY);
        self::assertSame([SalesWatcher::ROSE => ['company' => (int) $this->ours->id, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::SALES));
    }

    #[Test]
    public function the_weekly_look_finds_an_invoice_and_a_paper_that_are_missing_and_whose_they_are(): void
    {
        $this->readFromOdoo('sales_orders', 'purchase_orders');
        $this->order($this->ours, '2026-12-01', '100.000', ['invoice_status' => 'to invoice']);
        // Too recent to be missing, already invoiced, a subscription, and somebody else's.
        $this->order($this->ours, '2026-12-18', '100.000', ['invoice_status' => 'to invoice']);
        $this->order($this->ours, '2026-12-01', '100.000');
        $this->order($this->ours, '2026-12-01', '100.000', ['invoice_status' => 'to invoice', 'is_subscription' => true]);
        $this->order($this->theirs, '2026-12-01', '100.000', ['invoice_status' => 'to invoice']);
        PurchaseOrder::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->ours->odoo_connection_id, 'odoo_id' => $this->anOdooId(), 'company_id' => $this->ours->id,
            'name' => 'PO-1', 'state' => 'purchase', 'invoice_status' => 'to invoice', 'receipt_status' => 'pending',
            'date_order' => '2026-12-01 09:00:00', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
        ]);
        $this->paper($this->entity, '2026-12-01');
        $this->paper($this->entity, '2027-12-01');

        $this->look(Recurrence::WEEKLY);

        self::assertSame([InvoiceWatcher::NOT_INVOICED => ['company' => (int) $this->ours->id, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::MISSING_INVOICES));
        self::assertSame([PaperWatcher::RAN_OUT => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::MISSING_DOCUMENTS));
        // The week that closed, by the week the owner keeps.
        self::assertSame('week-2026-12-19', $this->lastLook(MonitoringSubjects::MISSING_INVOICES)->slot);
        self::assertSame([(int) $this->ours->id], $this->lastLook(MonitoringSubjects::MISSING_INVOICES)->company_ids);
        $this->assertToldOnceEach([[MonitoringSubjects::MISSING_DOCUMENTS, (int) $this->ours->id], [MonitoringSubjects::MISSING_INVOICES, (int) $this->ours->id]]);

        $this->look(Recurrence::WEEKLY, $this->neighbour);
        $this->assertToldOnceEach([[MonitoringSubjects::MISSING_INVOICES, (int) $this->theirs->id]], $this->neighbour);
        self::assertNotContains(MonitoringSubjects::MISSING_DOCUMENTS, array_column($this->toTell($this->neighbour), 0));
        self::assertSame([InvoiceWatcher::NOT_INVOICED => ['company' => (int) $this->theirs->id, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::MISSING_INVOICES, $this->neighbour));
        self::assertSame([], $this->seen(MonitoringSubjects::MISSING_DOCUMENTS, $this->neighbour));
    }

    #[Test]
    public function the_monthly_look_finds_a_period_not_reconciled_and_a_duty_left_open_and_nothing_where_all_is_done(): void
    {
        $this->accountingPeriod($this->ours, '2026-11-01', '2026-11-30');
        $this->duty($this->entity, $this->place, null, null, ['period_start' => '2026-11-01', 'period_end' => '2026-11-30']);
        $this->duty($this->entity, $this->place, null, null, ['period_start' => '2026-12-01', 'period_end' => '2026-12-31']);
        $this->accountingPeriod($this->theirs, '2026-11-01', '2026-11-30', ['status' => 'approved']);

        $this->look(Recurrence::MONTHLY);
        $this->look(Recurrence::MONTHLY, $this->neighbour);

        self::assertSame(1, $this->seen(MonitoringSubjects::RECONCILIATIONS)[SettlementWatcher::NOT_RECONCILED]['all'] ?? 0);
        self::assertSame((int) $this->ours->id, $this->seen(MonitoringSubjects::RECONCILIATIONS)[SettlementWatcher::NOT_RECONCILED]['company']);
        self::assertSame([DutyWatcher::STILL_PENDING => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::OBLIGATIONS));
        $this->assertToldOnceEach([[MonitoringSubjects::RECONCILIATIONS, (int) $this->ours->id], [MonitoringSubjects::OBLIGATIONS, (int) $this->ours->id]]);
        self::assertSame([], $this->toTell($this->neighbour));

        foreach ([MonitoringSubjects::RECONCILIATIONS, MonitoringSubjects::OBLIGATIONS, MonitoringSubjects::FINANCIAL_READINESS] as $subject) {
            self::assertSame([], $this->seen($subject, $this->neighbour), $subject);
            self::assertSame(LegalMonitoringRun::FINISHED, $this->lastLook($subject, $this->neighbour)->state);
        }
    }

    #[Test]
    public function the_quarterly_look_finds_an_open_risk_and_dealings_across_a_border_once_a_quarter(): void
    {
        $this->readFromOdoo('invoices', 'partners');
        $this->risk($this->entity, null);
        $connection = (int) $this->ours->odoo_connection_id;
        $abroad = $this->aCustomer($connection, (int) $this->ours->id, 'SA');
        $home = $this->aCustomer($connection, (int) $this->ours->id, 'KW');
        $this->aSale($connection, (int) $this->ours->id, 'out_invoice', '100.000', '0', date: '2026-08-10', on: ['customer' => $abroad]);
        $this->aSale($connection, (int) $this->ours->id, 'out_invoice', '100.000', '0', date: '2026-08-10', on: ['customer' => $home]);

        $this->look(Recurrence::QUARTERLY);

        self::assertSame([RiskWatcher::OPEN => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::RISK));
        self::assertSame([BorderWatcher::ACROSS => ['company' => (int) $this->ours->id, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::INTERNATIONAL_TRANSACTIONS));
        self::assertSame([], $this->lastLook(MonitoringSubjects::INTERNATIONAL_TRANSACTIONS)->not_looked);
        $this->assertToldOnceEach([[MonitoringSubjects::INTERNATIONAL_TRANSACTIONS, (int) $this->ours->id], [MonitoringSubjects::RISK, (int) $this->ours->id]]);

        $runs = LegalMonitoringRun::query()->withoutLegalEntityScope()->count();
        $this->travelTo('2026-12-23 09:00:00');
        $this->look(Recurrence::QUARTERLY);
        self::assertSame($runs, LegalMonitoringRun::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function the_annual_look_finds_a_renewal_and_a_filing_and_writes_nothing_twice_in_a_year(): void
    {
        $this->registration($this->entity, '2027-03-01');
        $this->registration($this->entity, '2029-03-01');
        $dated = $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_months' => 4], key: 'vat.due', packCode: 'KW.vat');
        $this->duty($this->entity, $this->place, $dated, '2027-04-30', ['recurrence' => 'annual', 'period_key' => '2026']);
        LegalAuditRun::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->neighbour->id, 'state' => 'open', 'scope_from' => '2025-01-01', 'scope_to' => '2025-12-31',
            'requested_to' => '2025-12-31', 'period_frequency' => 'month', 'opened_at' => now(),
        ]);

        $this->look(Recurrence::ANNUAL);
        $this->look(Recurrence::ANNUAL, $this->neighbour);

        self::assertSame([RenewalWatcher::AHEAD => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::RENEWALS));
        self::assertSame([FilingWatcher::AHEAD => ['company' => null, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::FILINGS));
        self::assertArrayHasKey(AuditWatcher::NOT_AUDITED, $this->seen(MonitoringSubjects::ANNUAL_AUDIT));
        self::assertArrayHasKey(AuditWatcher::UNFINISHED, $this->seen(MonitoringSubjects::ANNUAL_AUDIT, $this->neighbour));
        $this->assertToldOnceEach([
            [MonitoringSubjects::ANNUAL_AUDIT, (int) $this->ours->id],
            [MonitoringSubjects::FILINGS, (int) $this->ours->id],
            [MonitoringSubjects::RENEWALS, (int) $this->ours->id],
        ]);

        $rows = LegalMonitoringFinding::query()->withoutLegalEntityScope()->count();
        $this->look(Recurrence::ANNUAL);
        $this->look(Recurrence::ANNUAL, $this->neighbour);
        self::assertSame($rows, LegalMonitoringFinding::query()->withoutLegalEntityScope()->count());

        // The same matter is told once in the year, however often the scheduler offers the turn.
        $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->ours->id]);
        $this->artisan('notifications:evaluate --type=legal_monitoring')->assertSuccessful();
        $written = Notification::query()->count();
        self::assertSame(3, $written);
        $this->travelTo('2026-12-23 09:00:00');
        $this->look(Recurrence::ANNUAL);
        $this->artisan('notifications:evaluate --type=legal_monitoring')->assertSuccessful();
        self::assertSame($written, Notification::query()->count());
    }

    /**
     * Which notices the looks taken today lead to: one for each subject and each company it was found in.
     *
     * @return list<array{0: string, 1: int|null}>
     */
    private function toTell(?LegalEntity $entity = null): array
    {
        $now = CarbonImmutable::now();
        $told = [];

        foreach ([NotificationTypes::LEGAL_MONITORING, NotificationTypes::LEGAL_REGULATION_CHANGED] as $type) {
            foreach (app(LegalNotices::class)->candidates($type, new DetectionWindow($now->subDay(), $now)) as $candidate) {
                if ($candidate->legalEntityId === (int) ($entity ?? $this->entity)->id && $candidate->occurredAt?->isSameDay($now)) {
                    $told[] = [$candidate->data['subject'], $candidate->companyId];
                }
            }
        }

        sort($told);

        return $told;
    }

    /** @param  list<array{0: string, 1: int}>  $expected  subject and company */
    private function assertToldOnceEach(array $expected, ?LegalEntity $entity = null): void
    {
        $told = array_map(static fn (array $one): string => implode(' ', $one), $this->toTell($entity));

        self::assertSame(array_values(array_unique($told)), $told, 'one subject of one company is one notice');

        foreach ($expected as $one) {
            self::assertContains(implode(' ', $one), $told);
        }
    }

    // ── whose books it may open ───────────────────────────────────────────────────────────────

    #[Test]
    public function a_company_taken_away_between_setting_the_look_and_taking_it_is_left_out_and_named(): void
    {
        $this->readFromOdoo('sales_orders', 'purchase_orders');
        $second = $this->secondCompany();
        $this->order($this->ours, '2026-12-01', '100.000', ['invoice_status' => 'to invoice']);
        $this->order($second, '2026-12-01', '100.000', ['invoice_status' => 'to invoice']);
        $whenSet = [(int) $this->ours->id, (int) $second->id];
        $this->unlinkCompany($this->entity, $second);

        $this->look(Recurrence::WEEKLY, companiesWhenSet: $whenSet);
        $run = $this->lastLook(MonitoringSubjects::MISSING_INVOICES);

        self::assertSame([(int) $this->ours->id], $run->company_ids);
        self::assertSame([['company_id' => (int) $second->id, 'why' => WatchedCompanies::LINK_WITHDRAWN]], array_map(
            static fn (array $left): array => ['company_id' => $left['company_id'], 'why' => $left['why']], $run->left_out,
        ));
        self::assertSame([InvoiceWatcher::NOT_INVOICED => ['company' => (int) $this->ours->id, 'all' => 1, 'new' => 1]], $this->seen(MonitoringSubjects::MISSING_INVOICES));

        // One company switched off in Odoo, one the owner does not follow here, one whose account is gone.
        foreach ([
            [['is_active' => false], WatchedCompanies::NOT_ACTIVE],
            [['is_active' => true, 'is_selected' => false], WatchedCompanies::NOT_FOLLOWED],
        ] as [$state, $why]) {
            $this->ours->forceFill($state)->save();
            self::assertSame([['company_id' => (int) $this->ours->id, 'why' => $why]], WatchedCompanies::of($this->entity)['left_out']);
        }

        $this->ours->forceFill(['is_selected' => true])->save();
        DB::table('odoo_connections')->update(['is_active' => false]);
        self::assertSame(WatchedCompanies::DISCONNECTED, WatchedCompanies::of($this->entity)['left_out'][0]['why']);
    }

    #[Test]
    public function a_look_opens_only_the_books_it_was_held_to(): void
    {
        $this->readFromOdoo('sales_orders');
        $this->order($this->theirs, '2026-11-10', '1000.000');
        $this->order($this->theirs, '2026-12-10', '9000.000');
        $books = app(ReadsTheBooks::class);

        // Nobody held it to anything, and then held to one company and asked about another.
        self::assertSame('the_books_could_not_be_read', $books->salesMovement((int) $this->theirs->id, '2026-11-20', '2026-12-19')['why']);
        app(CompanyContext::class)->runOver([(int) $this->ours->id], function () use ($books): void {
            self::assertNull($books->salesMovement((int) $this->theirs->id, '2026-11-20', '2026-12-19')['percent']);
            self::assertSame(['the_books_could_not_be_read'], $books->ledger((int) $this->theirs->id, '2026-11-01', '2026-11-30')['not_run']);
        });

        $scope = app(LegalEntityContext::class);
        $scope->resolve(null);
        $scope->runOnly((int) $this->entity->id, function (): void {
            self::assertSame([(int) $this->entity->id], LegalEntity::query()->pluck('id')->all());
        });
        self::assertSame([], $scope->ids());
        self::assertSame(0, LegalEntity::query()->count());
    }

    // ── a look that did not finish ────────────────────────────────────────────────────────────

    #[Test]
    public function one_subject_that_cannot_be_looked_at_neither_stops_the_others_nor_passes_for_quiet(): void
    {
        $this->app->bind(ReadsTheBooks::class, static fn (): ReadsTheBooks => new class implements ReadsTheBooks
        {
            public function salesMovement(int $companyId, string $from, string $to): array
            {
                throw new RuntimeException('the database went away');
            }

            public function ledger(int $companyId, string $from, string $to): array
            {
                return ['found' => [], 'not_run' => []];
            }
        });

        $told = null;

        try {
            $this->look(Recurrence::DAILY);
        } catch (RuntimeException $e) {
            $told = $e->getMessage();
        }

        self::assertSame('the database went away', $told, 'the queue was not told, so it would never try again');

        self::assertSame(LegalMonitoringRun::FAILED, $this->lastLook(MonitoringSubjects::SALES)->state);
        self::assertSame('it_did_not_finish', $this->lastLook(MonitoringSubjects::SALES)->why);
        self::assertSame(LegalMonitoringRun::FINISHED, $this->lastLook(MonitoringSubjects::CRITICAL_RISKS)->state);

        // The second try takes up only what failed.
        $others = $this->lastLook(MonitoringSubjects::CRITICAL_RISKS)->finished_at;
        $this->app->bind(ReadsTheBooks::class, static fn () => app(BooksForMonitoring::class));
        $this->travelTo('2026-12-20 09:15:00');
        $this->look(Recurrence::DAILY);
        self::assertSame(LegalMonitoringRun::FINISHED, $this->lastLook(MonitoringSubjects::SALES)->state);
        self::assertEquals($others, $this->lastLook(MonitoringSubjects::CRITICAL_RISKS)->finished_at);
        self::assertSame(1, LegalMonitoringRun::query()->withoutLegalEntityScope()->where('subject', MonitoringSubjects::SALES)->count());
    }

    #[Test]
    public function a_worker_that_was_killed_leaves_a_look_that_says_it_did_not_finish(): void
    {
        $slot = '2026-12-20';
        $job = new WatchLegalEntity((int) $this->entity->id, Recurrence::DAILY, CarbonImmutable::now()->toIso8601String());

        foreach ([$this->entity, $this->neighbour] as $entity) {
            LegalMonitoringRun::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'subject' => MonitoringSubjects::SALES, 'slot' => $slot,
                'cause' => LegalMonitoringRun::BY_SCHEDULE, 'state' => LegalMonitoringRun::RUNNING, 'started_at' => now(),
            ]);
        }

        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);
        $job->failed(null);

        self::assertSame(LegalMonitoringRun::FAILED, $this->lastLook(MonitoringSubjects::SALES)->state);
        self::assertSame(LegalMonitoringRun::RUNNING, $this->lastLook(MonitoringSubjects::SALES, $this->neighbour)->state);
    }

    #[Test]
    public function what_an_unread_company_hid_is_not_called_new_when_it_can_be_read_again(): void
    {
        $this->readFromOdoo('sales_orders');
        $this->order($this->ours, '2026-11-10', '100.000');
        $this->order($this->ours, '2026-12-10', '900.000');
        $this->look(Recurrence::DAILY);
        self::assertSame(1, $this->seen(MonitoringSubjects::SALES)[SalesWatcher::ROSE]['new']);

        // A day on which the orders could not be read proves nothing either way.
        SyncCheckpoint::query()->delete();
        $this->travelTo('2026-12-21 09:00:00');
        $this->look(Recurrence::DAILY);
        self::assertSame([], $this->seen(MonitoringSubjects::SALES));

        $this->readFromOdoo('sales_orders');
        $this->travelTo('2026-12-22 09:00:00');
        $this->look(Recurrence::DAILY);
        self::assertSame(['company' => (int) $this->ours->id, 'all' => 1, 'new' => 0], $this->seen(MonitoringSubjects::SALES)[SalesWatcher::ROSE]);
    }

    // ── what a reader is shown of it ──────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_sees_what_a_look_found_only_where_they_may_and_is_told_how_much_is_withheld(): void
    {
        $second = $this->secondCompany();
        $this->readFromOdoo('sales_orders', 'purchase_orders');
        $this->order($this->ours, '2026-12-01', '100.000', ['invoice_status' => 'to invoice']);
        $this->order($second, '2026-12-01', '100.000', ['invoice_status' => 'to invoice']);
        $this->look(Recurrence::WEEKLY);

        $address = '/api/v1/legal/monitoring/runs?subject=missing_invoices&entities='.$this->entity->id;
        $of = fn (User $reader): array => $this->actingAs($reader)->getJson($address)->assertOk()->json('data.0');

        // Both companies' orders, to somebody who reaches one of them and may read sales.
        $some = $of($this->reader($this->entity, Permissions::SALES_VIEW));
        self::assertSame([['id' => (int) $this->ours->id, 'name' => 'First Company']], array_column($some['findings'], 'company'));
        self::assertSame(1, $some['findings_withheld']);
        self::assertSame(2, $some['companies_read_count']);
        self::assertSame(['First Company'], array_column($some['companies_read'], 'name'));
        self::assertStringNotContainsString($second->name, (string) json_encode($some));

        // The same person without sales reads that there is something, and not what.
        $none = $of($this->reader($this->entity));
        self::assertSame([], $none['findings']);
        self::assertSame(2, $none['findings_withheld']);

        // And nobody else's entity is there at all.
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW], [(int) $this->theirs->id]);
        $this->actingAs($elsewhere)->getJson($address)->assertOk()->assertJsonCount(0, 'data');
    }

    /** Which limit was passed says what the companies sold between them, so it costs all of them. */
    #[Test]
    public function what_all_the_companies_come_to_together_is_read_by_whoever_holds_them_all(): void
    {
        $second = $this->secondCompany();
        $this->readFromOdoo('invoices', 'invoice_items', 'invoice_taxes');
        $this->limit('100000');

        foreach ([[$this->ours, '85000.000'], [$second, '15000.000']] as [$company, $amount]) {
            $this->aSale((int) $company->odoo_connection_id, (int) $company->id, 'out_invoice', $amount, '0', date: '2026-12-10');
        }

        $this->look(Recurrence::DAILY);
        $address = '/api/v1/legal/monitoring/runs?subject=tax_thresholds&entities='.$this->entity->id;
        $of = fn (User $reader): array => $this->actingAs($reader)->getJson($address)->assertOk()->json('data.0');

        $one = $of($this->reader($this->entity, Permissions::FINANCE_VIEW));
        self::assertSame([[], 1], [$one['findings'], $one['findings_withheld']]);

        $both = $this->reader($this->entity, Permissions::FINANCE_VIEW);
        $both->companies()->attach($second->id);
        $whole = $of($both);
        self::assertSame([[LimitWatcher::PASSED], 0], [array_column(array_column($whole['findings'], 'what'), 'code'), $whole['findings_withheld']]);

        // The owner holds a company they have taken out of view as much as any other.
        $second->forceFill(['is_selected' => false])->save();
        self::assertCount(1, $of($this->userWith([], [], isOwner: true))['findings']);
        self::assertCount(0, $of(User::query()->findOrFail($both->id))['findings']);
    }

    #[Test]
    public function the_list_of_subjects_says_how_often_when_next_and_what_the_last_look_could_not_see(): void
    {
        $this->look(Recurrence::DAILY);
        $reader = $this->reader($this->entity, Permissions::SALES_VIEW);
        $answer = $this->actingAs($reader)->getJson("/api/v1/legal/monitoring/subjects?entity={$this->entity->id}&entities={$this->entity->id}")->assertOk();
        $rows = collect($answer->json('data'))->keyBy('subject.code');

        self::assertCount(16, $rows);
        self::assertSame('daily', $rows['sales']['cadence']['code']);
        self::assertSame('2026-12-21', $rows['sales']['next_on']);
        self::assertSame('orders_were_never_read', $rows['sales']['last']['not_looked'][0]['why']['code']);
        self::assertSame('First Company', $rows['sales']['last']['not_looked'][0]['company']['name']);

        // Never looked at: no last look, and the day on which it will be.
        self::assertNull($rows['transactions']['last']);
        self::assertSame('2026-12-21', $rows['transactions']['next_on'], 'the week is still being offered');
        self::assertSame('2027-01-01', $rows['tax']['next_on']);
        self::assertFalse($answer->json('meta.may_change'));

        $this->actingAs($reader)->getJson("/api/v1/legal/monitoring/subjects?entity={$this->neighbour->id}")->assertNotFound();

        $planned = $this->legalEntity(null, ['kind' => LegalEntity::KIND_PLANNED]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $planned->id]);
        $this->actingAs($reader)->getJson("/api/v1/legal/monitoring/subjects?entity={$planned->id}&entities={$planned->id}")->assertOk()
            ->assertJsonPath('meta.is_watched', false)->assertJsonPath('data.0.next_on', null);
    }
}
