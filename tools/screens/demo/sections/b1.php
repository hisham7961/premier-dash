<?php

declare(strict_types=1);

/*
 * Books with something in them to find, two runs of the checks over them, the years before, and a
 * look at past tax periods.
 *
 * The generated mirror is tidy, so what is wrong here was written on purpose: a loan, money between
 * the business and its owners, a bill entered twice, an entry that does not balance. Every name and
 * amount is invented. One thing is put right between the two runs and two more go wrong, because a
 * page that only ever saw one run cannot show what is new or what is no longer there.
 */

use App\Domain\Business\AccountRoles;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AccountingAccount;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\Company;
use App\Models\LegalRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\MirroredBooks;

return static function (LegalDemoWorld $world): void {
    // Its related parties are written after every section, and the last run is to know of them.
    $world->section('c1');

    // A run asked for here is carried here, and not by a worker that belongs to somebody else.
    $queue = config('queue.default');
    config(['queue.default' => 'sync']);

    $today = CarbonImmutable::now('Asia/Kuwait');
    $on = static fn (int $monthsAgo, int $day): string => $today->startOfMonth()->subMonthsNoOverflow($monthsAgo)->addDays($day - 1)->toDateString();
    $travel = static function (?CarbonImmutable $to): void {
        Carbon::setTestNow($to);
        CarbonImmutable::setTestNow($to);
    };

    /*
     * ── Books that write into the accounts and journals the demo already has ───────────────
     */
    $booksOf = static function (Company $company, int $firstOdooId): array {
        $accounts = DB::table('accounting_accounts')->where('company_id', $company->id)->get()->mapWithKeys(static fn (object $row): array => [
            (string) $row->code => (object) ['id' => (int) $row->id, 'odoo_id' => (int) $row->odoo_id, 'code' => (string) $row->code, 'name' => (string) $row->name, 'type' => (string) $row->account_type],
        ])->all();
        $books = new MirroredBooks($company, $firstOdooId);

        Closure::bind(function () use ($accounts, $company): void {
            $this->accounts = [
                'asset_cash|Fixture bank' => $accounts['1010'],
                'asset_receivable|Fixture customers' => $accounts['1100'],
                'liability_payable|Fixture suppliers' => $accounts['2100'],
                'liability_current|Fixture tax account' => $accounts['2200'],
                'income|Fixture sales' => $accounts['4000'],
                'expense|Fixture running costs' => $accounts['6200'],
            ];
            $this->journals = DB::table('journals')->where('company_id', $company->id)->pluck('odoo_id', 'type')->map(static fn (mixed $id): int => (int) $id)->all();
        }, $books, MirroredBooks::class)();

        return [$books, $accounts];
    };
    $role = static fn (Company $company, object $account, string $role): mixed => AccountRoles::assign(
        $company, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), $role, $world->owner,
    );

    [$first, $second] = Company::query()->orderBy('id')->get()->all();
    [$home, $has] = $booksOf($first, 7_100_000);
    [$gulf, $its] = $booksOf($second, 7_200_000);
    $bank = $has['1010'];

    /*
     * ── The first company ─────────────────────────────────────────────────────────────────
     */
    $equipment = $home->account('asset_fixed', 'Vehicles and warehouse equipment', '1500');
    $deposits = $home->account('liability_current', 'Deposits for annual maintenance contracts not yet performed', '2300');
    $loan = $home->account('liability_non_current', 'Loan from a shareholder', '2500');
    $capital = $home->account('equity', 'Owners\' capital', '3100');
    $dividends = $home->account('equity', 'Dividends declared', '3200');

    $role($first, $deposits, AccountRoles::DEFERRED_REVENUE);
    $role($first, $loan, AccountRoles::LOAN_RECEIVED);
    $role($first, $capital, AccountRoles::OWNER_CAPITAL);
    $role($first, $dividends, AccountRoles::DIVIDENDS);
    $role($first, $has['1200'], AccountRoles::STOCK_VALUATION);

    $home->entry('MISC/A/0001', $on(11, 12), [[$bank, '400000.000', '0'], [$loan, '0', '400000.000']]);
    $home->entry('MISC/A/0002', $on(10, 10), [[$bank, '250000.000', '0'], [$capital, '0', '250000.000']]);
    $home->entry('MISC/A/0003', $on(9, 15), [[$equipment, '84500.000', '0'], [$bank, '0', '84500.000']]);
    $home->entry('MISC/A/0004', $on(8, 29), [[$dividends, '120000.000', '0'], [$bank, '0', '120000.000']]);
    $home->entry('MISC/A/0005', $on(5, 20), [[$capital, '38250.750', '0'], [$bank, '0', '38250.750']]);
    $home->entry('MISC/A/0006', $on(11, 20), [[$bank, '96000.000', '0'], [$deposits, '0', '96000.000']]);

    foreach (range(10, 5) as $place => $monthsAgo) {
        $home->entry('MISC/A/00'.str_pad((string) (8 + $place), 2, '0', STR_PAD_LEFT), $on($monthsAgo, 28), [[$deposits, '8000.000', '0'], [$has['4100'], '0', '8000.000']]);
    }

    $home->entry('MISC/A/0007', $on(2, 5), [[$has['6200'], '4800.500', '0'], [$bank, '0', '4785.500']]);
    $home->entry('INV/A/0099', $on(1, 18), [[$bank, '23500.000', '0'], [$has['4000'], '0', '23500.000']], ['journal' => 'sale']);

    $supplier = $home->partner('Example International Company for Medical Equipment, Laboratory Supplies and After-Sales Services', ['country_code' => 'KW']);
    $customer = $home->partner('عيادة المثال التخصصية لطب الأسنان وزراعتها وتقويمها', ['country_code' => 'KW']);
    $home->bill('BILL/A/0001', $on(1, 6), ['partner' => $supplier, 'ref' => 'S-2026-118', 'untaxed' => '18450.250', 'account' => $has['5000']]);
    $home->bill('BILL/A/0002', $on(1, 9), ['partner' => $supplier, 'ref' => 'S-2026-118', 'untaxed' => '18450.250', 'account' => $has['5000']]);
    $home->creditNote('RINV/A/0001', $on(3, 14), ['partner' => $customer, 'untaxed' => '1275.000']);
    $home->payment('PAY/A/0001', $on(2, 21), '6200.000');
    $gloves = 'Examination gloves, powder free, box of 100';
    $home->order('S/A/0001', $on(2, 14), [
        ['ordered' => '40', 'moved' => '25', 'invoiced' => '40', 'subtotal' => '7600.000', 'product' => $home->product($gloves)],
    ], ['partner' => $customer, 'invoice_status' => 'invoiced', 'delivery_status' => 'partial']);
    DB::table('sales_order_items')->where('name', 'Fixture product')->update(['name' => $gloves]);
    $corrected = $home->invoice('INV/A/0001', $on(4, 11), ['partner' => $customer, 'untaxed' => '9300.000', 'amount_total' => '9390.000']);

    /*
     * ── The second company: another currency, another account ─────────────────────────────
     */
    $partners = $gulf->account('liability_current', 'Current account of a partner', '2400');
    $role($second, $partners, AccountRoles::OWNER_CURRENT_ACCOUNT);
    $gulf->entry('MISC/B/0001', $on(6, 8), [[$its['1010'], '735000.00', '0'], [$partners, '0', '735000.00']]);
    $gulf->entry('MISC/B/0002', $on(3, 17), [[$partners, '210500.25', '0'], [$its['1010'], '0', '210500.25']]);

    /*
     * ── Two invented rules about costs, and nobody has recorded what the second one asks about ──
     */
    foreach (['6200' => ExpenseCategory::RENT, '6300' => ExpenseCategory::SELLING_AND_MARKETING] as $code => $category) {
        ExpenseClassification::assign($second, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($its[$code]->id), $category);
    }

    $costs = [
        'cost.rent' => ['rent', 'Rent of business premises (example)', 'إيجار مقار العمل (مثال)', [
            'evidence' => 'The lease, and proof that the rent was paid', 'evidence_ar' => 'عقد الإيجار وما يثبت سداد الإيجار',
            'restriction' => 'Premises the business uses itself', 'restriction_ar' => 'المقار التي تستعملها المنشأة نفسها',
        ], []],
        'cost.marketing' => ['selling_and_marketing', 'Advertising by larger employers (example)', 'إعلانات المنشآت الأكثر موظفين (مثال)', [
            'evidence' => 'The agency\'s invoice and a copy of the advertisement', 'evidence_ar' => 'فاتورة الوكالة ونسخة من الإعلان',
        ], [
            'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]],
            'inputs' => ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        ]],
    ];

    foreach ($costs as $key => [$cost, $title, $titleAr, $says, $when]) {
        Closure::bind(fn () => $this->approvedRule($this->dubai, RuleOutcome::DEDUCTIBLE_COST, ['tax' => 'corporate_income', 'scope' => $cost, ...$says], ...[
            'key' => $key, 'packCode' => 'AE-DU.costs', 'topic' => 'corporate_tax', 'publish' => $key === array_key_last($costs), ...$when,
        ]), $world, LegalDemoWorld::class)();
        LegalRule::query()->where('key', $key)->update(['title' => $title, 'title_ar' => $titleAr]);
    }

    // What the record writer calls things when a test does not say.
    DB::table('invoice_items')->where('name', 'Fixture product')->update(['name' => 'Service agreement']);

    /*
     * ── Two mornings ──────────────────────────────────────────────────────────────────────
     */
    $sweeps = app(BooksSweep::class);
    $run = static function (Company $company) use ($sweeps): BooksAuditSweep {
        for ($sweep = $sweeps->openRecent((int) $company->id); $sweep->isOpen();) {
            $sweep = $sweeps->advance($sweep, 50);
        }

        return $sweep;
    };

    $yesterday = $today->subDay()->setTime(5, 10);
    $travel($yesterday);
    $run($first);
    $run($second);

    $trading = '/legal/entities/'.$world->entities['trading']->id;
    $emirates = '/legal/entities/'.$world->entities['emirates']->id;
    $found = static fn (string $reference, string $check): int => (int) BooksAuditFinding::query()->withoutGlobalScopes()
        ->where('reference', $reference)->where('check_key', $check)->value('id');
    $write = static fn (string $path, array $body = [], ?User $as = null, string $method = 'POST'): array => $world->call($as ?? $world->owner, $method, $path, $body)['data'] ?? [];

    $travel($yesterday->setTime(10, 25));
    $write($trading.'/books-audit/sweeps', ['company_id' => $first->id, 'span' => 'history']);
    $write($emirates.'/books-audit/sweeps', ['company_id' => $second->id, 'span' => 'history']);
    $write($trading.'/books-audit/findings/'.$found('INV/A/0099', 'unusual_entries').'/explanation', [
        'explanation' => 'Cash sales of the exhibition stand, entered as one line because the till was not connected.',
    ], method: 'PUT');
    $write($trading.'/books-audit/findings/'.$found('BILL/A/0002', 'possible_duplicates').'/remediation-requests', [
        'note' => 'Ask the supplier whether S-2026-118 was sent twice. If it was, cancel the second bill in Odoo.',
        'assign_to' => $world->second()->id,
        'target_on' => $today->addDays(9)->toDateString(),
    ]);
    // Up to the last quarter that is over. The rules of this world begin with the year, so the quarters
    // before it are among those that could not be compared.
    $quarters = ['frequency' => 'quarter', 'from' => $today->subYear()->startOfYear()->toDateString(), 'to' => $today->startOfQuarter()->subDay()->toDateString()];
    $write($trading.'/audit-runs', $quarters);
    $write($emirates.'/audit-runs', $quarters);

    // Put right overnight, and two things that were not there the day before.
    DB::table('invoices')->where('id', $corrected->id)->update(['amount_total' => '9300.000']);
    $home->entry('MISC/A/0014', $on(0, 17), [[$has['6400'], '2140.000', '0'], [$bank, '0', '2104.000']]);
    $home->bill('BILL/A/0003', $on(0, 18), ['partner' => $supplier, 'ref' => 'S-2026-131', 'untaxed' => '7315.000', 'account' => $has['5000']]);
    $home->bill('BILL/A/0004', $on(0, 19), ['partner' => $supplier, 'ref' => 'S-2026-131', 'untaxed' => '7315.000', 'account' => $has['5000']]);
    DB::table('invoice_items')->where('name', 'Fixture product')->update(['name' => 'Service agreement']);

    $travel(null);
    config(['queue.default' => $queue]);

    $world->afterwards[] = static function () use ($travel, $today, $run, $first, $second, $queue): void {
        config(['queue.default' => 'sync']);
        $travel($today->setTime(5, 10));
        $run($first);
        $run($second);
        $travel(null);
        config(['queue.default' => $queue]);
    };
};
