<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Definitions\CashFlowTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\CashFlowStatement;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\SupposedOutflows;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tower\RestsOn;
use App\Domain\Money\Money;
use App\Domain\Support\KeptAnswer;
use App\Http\Controllers\Api\V1\Legal\LegalProductPriorityController;
use App\Models\Company;
use App\Models\LegalAccountingEntry;
use App\Models\OdooConnection;
use App\Models\User;
use App\Providers\Legal\WhatCashRestsOn;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * The statement of cash and the two pages of the legal centre that are kept while nothing behind them changed.
 *
 * Today is 10 December 2026. There is 370 in the bank, and November's invoices and bills, all of them due,
 * bring 630 more: 1,000. November's value added tax comes to 39 and is due on the 28th.
 */
final class KeptCashFlowTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    /** What is copied from Odoo, whose version the copying moves. */
    private const COPIED = [
        'accounting_accounts', 'accounting_entry_lines', 'accounting_entries', 'accounting_reconciliations', 'currencies', 'currency_rates', 'fiscal_positions',
        'inventory_balances', 'inventory_movements', 'invoice_items', 'invoice_taxes', 'invoices', 'journals', 'partners', 'payments', 'product_categories', 'products',
        'purchase_order_items', 'purchase_orders', 'sales_order_items', 'sales_orders', 'shipments', 'taxes', 'units_of_measure',
    ];

    /** Worked out from those: the rates of each day, and the places of `jurisdictions` that may be compared. */
    private const FROM_OTHERS = ['currency_rate_days', 'currency_rate_calendar_state', 'expansion_comparable_jurisdictions'];

    /** What the key names in another way than by the versions of its rows. */
    private const NAMED_OTHERWISE = ['companies', 'legal_entities', 'sync_checkpoints', 'sync_jobs', 'odoo_capabilities', 'odoo_connections'];

    /** Who may see what is in the key by what it comes to, for this reader. */
    private const RIGHTS = [
        'permissions', 'permission_user', 'permission_role', 'roles', 'user_company_access', 'user_company_permissions', 'user_entity_permissions', 'personal_access_tokens',
    ];

    private const PAGE = '/api/v1/analytics/cash-flow?horizon=30&grain=day&basis=confirmed&currency=KWD';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->isTheReturnOfNovember();
        $this->journalEntry($this->company, '2026-12-01', [['1010', '370.000', '0'], ['3000', '0', '370.000']], 'bank');
    }

    /** The duty is the return of that month's value added tax, and a rule says it is due on the 28th. */
    private function isTheReturnOfNovember(): void
    {
        $asking = $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'FX-1', 'frequency' => 'month', 'tax' => TaxType::VAT,
        ], key: 'vat.return', packCode: 'FIX.filing.vat', topic: 'governance_and_filings');

        DB::table('legal_obligations')->where('id', $this->duty->id)->update([
            'determined_rule_version_id' => $asking->id, 'due_rule_version_id' => $asking->id, 'due_on' => '2026-12-28', 'due_timezone' => 'Asia/Kuwait',
        ]);
    }

    /** @return array<string, mixed> */
    private function told(?User $reader = null, ?Company $of = null, string $page = self::PAGE): array
    {
        return $this->callAs($reader ?? $this->owner, 'GET', $page.'&companies='.($of ?? $this->company)->id)->assertOk()->json('data');
    }

    private function plan(string $amount, ?Company $of = null): int
    {
        return (int) DB::table('cash_flow_assumptions')->insertGetId([
            'company_id' => ($of ?? $this->company)->id, 'direction' => 'outflow', 'label' => 'Fixture', 'amount' => $amount, 'currency' => 'KWD',
            'expected_on' => '2026-12-20', 'status' => 'approved', 'created_by' => $this->owner->id, 'decided_by' => $this->owner->id,
            'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Whether the page is worked out anew once this has happened. */
    private function wasWorkedOutAgain(Closure $change, ?User $reader = null, ?Company $of = null): bool
    {
        $before = $this->told($reader, $of)['worked_out_at'];
        $this->travel(1)->minutes();
        $change();

        return $this->told($reader, $of)['worked_out_at'] !== $before;
    }

    #[Test]
    public function the_statement_is_told_again_to_the_letter_and_says_since_when(): void
    {
        $this->plan('25.000');
        $first = $this->told();
        self::assertSame(['1000.000', '936.000'], [$first['closing_cash']['value'], $first['closing_cash_with_assumptions']['value']]);
        self::assertSame('2026-12-10T06:00:00+00:00', CarbonImmutable::parse($first['worked_out_at'])->utc()->toIso8601String());

        $this->travel(5)->minutes();
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        self::assertSame($first, $this->told());
        self::assertSame([], array_values(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'accounting_entry_lines'))), 'the books were read again');

        // Nothing is told for longer than this, whatever says that nothing changed.
        $this->travel(KeptAnswer::SECONDS)->seconds();
        self::assertNotSame($first['worked_out_at'], $this->told()['worked_out_at']);
    }

    #[Test]
    public function what_comes_out_of_what_is_kept_is_what_is_worked_out(): void
    {
        $this->plan('25.000');
        $this->contextFor($this->owner, [(int) $this->company->id]);
        $written = [];
        Event::listen(static function (KeyWritten $kept) use (&$written): void {
            if (str_starts_with($kept->key, 'kept-answer:')) {
                $written[$kept->key] = $kept->value;
            }
        });
        $ask = fn (?SupposedOutflows $supposing = null): CashFlowStatement => app(CashFlowEngine::class)->statement(
            MetricContext::from(app(CompanyContext::class), DateRange::of('2026-12-01', '2026-12-31')), Horizon::of(BusinessTime::today(), 30, 'day'), Stratum::EXPECTED, Scenario::BASE, $supposing,
        );
        $ask();
        $kept = json_decode(json_encode($ask(), JSON_THROW_ON_ERROR), true);

        self::assertCount(1, $written);
        array_walk_recursive($written, static fn (mixed $value) => self::assertTrue($value === null || is_scalar($value)));
        self::assertStringNotContainsString($this->owner->email, json_encode($written, JSON_THROW_ON_ERROR));

        // A scenario with no payment in it has the same statement worked out for this answer alone.
        $new = json_decode(json_encode($ask(new SupposedOutflows(1, 'Fixture', 'fixture', null, [])), JSON_THROW_ON_ERROR), true);
        self::assertNull($new['worked_out_at']);
        self::assertNotNull($kept['worked_out_at']);
        self::assertSame($new['buckets'], $kept['buckets']);
        self::assertSame(array_diff_key($new['inputs'], ['legal_scenario' => 1]), array_diff_key($kept['inputs'], ['legal_scenario' => 1]));
        self::assertCount(1, $written, 'what somebody only tries was kept');
    }

    /** 100 that a scenario would have them pay on the 20th takes the balance with assumptions from 961 to 861, for whoever asked with it. */
    #[Test]
    public function what_somebody_only_tries_is_told_to_nobody_else(): void
    {
        $this->contextFor($this->owner, [(int) $this->company->id]);
        $ask = fn (?SupposedOutflows $supposing): ?string => app(CashFlowEngine::class)->statement(
            MetricContext::from(app(CompanyContext::class), DateRange::of('2026-12-10', '2026-12-10')), Horizon::of(BusinessTime::today(), 30, 'day'), Stratum::CONFIRMED, Scenario::BASE, $supposing,
        )->closingWithAssumptions->money()?->toResponseString();
        $tried = new SupposedOutflows(1, 'Fixture', 'fixture', (int) $this->company->id, [[
            'key' => 'one', 'label' => 'One', 'label_ar' => 'واحد', 'amount' => Metric::ok(Money::of('100', 'KWD')), 'on' => '2026-12-20', 'every' => null, 'why_undated' => null, 'why_undated_ar' => null,
        ]]);

        self::assertSame(['861.000', '961.000', '861.000', '961.000'], [$ask($tried), $ask(null), $ask($tried), $ask(null)]);
    }

    /** Written straight into the tables, as a job, an import or a repair can. */
    #[Test]
    public function whatever_changes_behind_the_statement_has_it_worked_out_again(): void
    {
        $plan = $this->plan('25.000');
        self::assertFalse($this->wasWorkedOutAgain(static fn () => null));

        self::assertTrue($this->wasWorkedOutAgain(static fn () => DB::table('cash_flow_assumptions')->where('id', $plan)->update(['amount' => '30.000'])), 'a plan');
        self::assertSame('931.000', $this->told()['closing_cash_with_assumptions']['value']);
        self::assertTrue($this->wasWorkedOutAgain(fn () => DB::table('legal_costs')->insert([
            'legal_entity_id' => $this->entity->id, 'category' => 'other', 'state' => 'committed', 'amount' => '10.000', 'currency' => 'KWD',
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'due_on' => '2026-12-21', 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ])), 'a legal cost');
        self::assertTrue($this->wasWorkedOutAgain(fn () => DB::table('legal_obligations')->where('id', $this->duty->id)->update(['due_on' => '2026-12-29'])), 'a duty');
        self::assertTrue($this->wasWorkedOutAgain(static fn () => DB::table('legal_rules')->update(['updated_at' => now()])), 'a rule');
        self::assertTrue($this->wasWorkedOutAgain(static fn () => DB::table('app_settings')->insert(['key' => 'fixture.one', 'value' => '1'])), 'a setting');
        self::assertTrue($this->wasWorkedOutAgain(fn () => DB::table('legal_entity_companies')->where('company_id', $this->company->id)->update(['updated_at' => now()])), 'whose books they are');
        self::assertTrue($this->wasWorkedOutAgain(fn () => DB::table('companies')->where('id', $this->company->id)->update(['name' => 'Other'])), 'the company');
        self::assertTrue($this->wasWorkedOutAgain(fn () => KpiCacheVersion::raise((int) $this->company->odoo_connection_id)), 'its books');
        self::assertTrue($this->wasWorkedOutAgain(static fn () => KpiCacheVersion::bump()), 'what is set by hand');
        self::assertTrue($this->wasWorkedOutAgain(static fn () => DB::table('users')->update(['name' => 'Other'])), 'a name');
        self::assertFalse($this->wasWorkedOutAgain(static fn () => DB::table('users')->update(['last_login_at' => now(), 'failed_login_count' => 1])), 'somebody signed in');
    }

    #[Test]
    public function the_next_day_is_another_question(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 23:58:00', 'Asia/Kuwait'));
        $before = $this->told();
        $this->travelTo(CarbonImmutable::parse('2026-12-11 00:01:00', 'Asia/Kuwait'));

        self::assertSame(['2026-12-10', '2026-12-11'], [$before['horizon']['as_of'], $this->told()['horizon']['as_of']]);
    }

    #[Test]
    public function what_one_account_reads_leaves_the_statement_of_another_alone(): void
    {
        $account = OdooConnection::query()->findOrFail($this->company->odoo_connection_id)->replicate()->forceFill(['name' => 'Second']);
        $account->save();
        $theirs = Company::query()->create([
            'odoo_connection_id' => $account->id, 'odoo_id' => 1, 'name' => 'Theirs', 'currency_code' => 'KWD', 'is_active' => true, 'synced_at' => now(),
        ]);
        $reader = $this->userWithEverything([(int) $this->company->id, (int) $theirs->id]);
        $read = fn (Company $which): Closure => static fn () => KpiCacheVersion::raise((int) $which->odoo_connection_id);

        self::assertFalse($this->wasWorkedOutAgain($read($theirs), $reader));
        self::assertTrue($this->wasWorkedOutAgain($read($theirs), $reader, $theirs));
        self::assertFalse($this->wasWorkedOutAgain($read($this->company), $reader, $theirs));
        self::assertFalse($this->wasWorkedOutAgain(fn () => $this->plan('5.000', $theirs), $reader), 'a plan of the other');
    }

    #[Test]
    public function two_readers_never_share_an_answer_and_a_right_taken_away_is_not_outlived_by_it(): void
    {
        $few = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);
        $same = $this->userWithEverything([(int) $this->company->id]);
        $reader = $this->userWithEverything([(int) $this->company->id]);
        $this->told();
        $this->travel(1)->minutes();
        $said = $this->told($few);
        self::assertSame(['not_permitted', null], [$said['opening_cash']['reason'], $said['closing_cash']['value']]);
        self::assertNotSame($this->told()['worked_out_at'], $said['worked_out_at']);

        // The same grants, and still somebody else.
        $this->travel(1)->minutes();
        self::assertNotSame($this->told()['worked_out_at'], $this->told($same)['worked_out_at']);

        self::assertSame('370.000', $this->told($reader)['opening_cash']['value']);
        $reader->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::FINANCE_VIEW_BANK_BALANCES)->value('id'));
        self::assertSame('not_permitted', $this->told($reader)['opening_cash']['reason']);

        // Without the right to the page nothing kept is told at all, and neither is it for a company that is not theirs.
        $reader->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::FINANCE_VIEW)->value('id'));
        $this->callAs($reader, 'GET', self::PAGE.'&companies='.$this->company->id)->assertForbidden();
        $this->owner->companies()->detach($this->company->id);
        $left = $this->callAs($this->owner, 'GET', self::PAGE.'&companies='.$this->company->id)->json('data');
        self::assertSame([null, null], [$left['opening_cash']['value'] ?? null, $left['worked_out_at'] ?? null]);
    }

    #[Test]
    public function the_assistant_is_told_what_the_page_was(): void
    {
        $page = $this->told(page: '/api/v1/analytics/cash-flow?horizon=90&grain=week&basis=expected&currency=KWD');
        $this->travel(2)->minutes();
        app()->forgetScopedInstances();
        // The page and the tool come with other periods, and neither says anything of the statement.
        $this->contextFor($this->owner, [(int) $this->company->id]);
        $tool = app(CashFlowTool::class)->run(['days' => 90], new ToolContext($this->owner, app(CompanyContext::class), currency: 'KWD'));

        self::assertSame($page['closing_cash']['value'], $tool->data['statement']['closing_cash']['value']);
    }

    /** @return array<string, array{0: string}> */
    public static function answers(): array
    {
        return ['the statement' => ['cash'], 'tax and books side by side' => ['taxes'], 'the products to see to first' => ['products']];
    }

    /** A table nobody named is one whose change would be told too late. */
    #[Test]
    #[DataProvider('answers')]
    public function every_table_an_answer_reads_is_named_in_what_it_rests_on(string $which): void
    {
        $this->plan('25.000');
        $this->handedIn($this->approvedFiling())->assertCreated();
        $url = match ($which) {
            'cash' => self::PAGE,
            'taxes' => "/api/v1/legal/entities/{$this->entity->id}/tax-reconciliation?from=2026-11-01&to=2026-11-30",
            default => '/api/v1/legal/product-priorities?limit=5',
        };
        $read = [];
        $asked = false;
        DB::listen(static function ($query) use (&$read, &$asked): void {
            // Everything else that is read while the answer is worked out, and not what only finds out who asks.
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                if (($frame['class'] ?? '') === KeptAnswer::class) {
                    $asked = true;
                    preg_match_all('/(?:from|join)\s+"?([a-z_]+)"?/i', $query->sql, $found);
                    preg_match_all('/([a-z_]+) as \(/i', $query->sql, $within);
                    $read = [...$read, ...array_diff(array_map(strtolower(...), $found[1]), array_map(strtolower(...), $within[1]))];

                    return;
                }
            }
        });
        $this->callAs($this->owner, 'GET', $url.'&companies='.$this->company->id)->assertOk();
        self::assertTrue($asked);

        $besides = match ($which) {
            'cash' => WhatCashRestsOn::BESIDES,
            'products' => LegalProductPriorityController::BESIDES,
            default => [],
        };
        $named = array_map(static fn (string $class): string => (new $class)->getTable(), [
            ...RestsOn::OF_A_COMPANY, ...RestsOn::OF_ITS_BOOKS, ...RestsOn::OF_EVERYBODY, LegalAccountingEntry::class, ...array_merge(...array_values($besides)),
        ]);
        $exists = DB::getSchemaBuilder()->hasTable(...);
        $views = DB::getSchemaBuilder()->hasView(...);
        $tables = array_filter(array_unique($read), static fn (string $table): bool => $exists($table) || $views($table));

        self::assertNotSame([], $tables);
        self::assertSame([], array_values(array_diff($tables, $named, RestsOn::LINKS, self::COPIED, self::FROM_OTHERS, self::NAMED_OTHERWISE, self::RIGHTS)));
    }

    #[Test]
    public function every_list_names_records_that_carry_what_they_are_listed_by(): void
    {
        foreach ([WhatCashRestsOn::BESIDES, LegalProductPriorityController::BESIDES] as $besides) {
            foreach (['of_a_company' => 'legal_entity_id', 'of_its_books' => 'company_id', 'of_everybody' => 'id'] as $list => $column) {
                foreach ($besides[$list] ?? [] as $class) {
                    self::assertTrue(DB::getSchemaBuilder()->hasColumn((new $class)->getTable(), $column), "{$class} has no {$column}");
                }
            }
        }
    }

    #[Test]
    #[DataProvider('answers')]
    public function a_page_of_the_centre_is_kept_for_its_reader_and_no_longer_than_its_rights(string $which): void
    {
        if ($which === 'cash') {
            self::assertNotNull($this->told()['worked_out_at']);

            return;
        }

        $url = $which === 'taxes'
            ? "/api/v1/legal/entities/{$this->entity->id}/tax-reconciliation?from=2026-11-01&to=2026-11-30&companies=".$this->company->id
            : '/api/v1/legal/product-priorities?limit=5&companies='.$this->company->id;
        $ask = fn (?User $reader = null): TestResponse => $this->callAs($reader ?? $this->owner, 'GET', $url);
        $first = $ask()->assertOk()->json();
        $this->travel(1)->minutes();

        self::assertNotNull($first['meta']['worked_out_at']);
        self::assertSame($first, $ask()->assertOk()->json());

        $colleague = $this->userWithEverything([(int) $this->company->id]);
        self::assertNotSame($first['meta']['worked_out_at'], $ask($colleague)->assertOk()->json('meta.worked_out_at'), 'somebody else was told what was kept for the first');

        DB::table('legal_rules')->update(['updated_at' => now()]);
        self::assertNotSame($first['meta']['worked_out_at'], $ask()->assertOk()->json('meta.worked_out_at'));

        $colleague->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::LEGAL_VIEW)->value('id'));
        $ask($colleague)->assertForbidden();
    }

    /**
     * Whoever keeps an answer says what it rests on through the one place that names the reader with their view, or, for
     * a figure of a company, through the scope it was asked over with every right the reader has on record.
     */
    #[Test]
    public function nobody_keeps_an_answer_without_saying_for_whom(): void
    {
        $says = [
            'CashFlowEngine' => ['$this->rests->of($context)'],
            'CompanyFigures' => ['$over->user->authorityOnRecord()', '$over->fingerprint(hash(\'sha256\', implode(\',\', $may)))', '$this->moved->stateOf($companies)'],
            'LawForTheCenter' => ['$this->rests->behind(EntityBooks::verifiedCompanies($company), $reader, entityIds: [(int) $company->id])'],
            'LegalProductPriorityController' => ['$rests->behind('],
            'LegalTaxReconciliationController' => ['$rests->behind('],
            'Views' => ['$this->rests->of($is, $ask)'],
        ];
        $callers = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents((string) $file);

            if (str_contains($source, 'KeptAnswer::of(')) {
                $callers[] = $caller = basename((string) $file, '.php');

                foreach ($says[$caller] ?? [] as $part) {
                    self::assertStringContainsString($part, $source, $caller);
                }
            }
        }

        sort($callers);
        self::assertSame(array_keys($says), $callers);
    }
}
