<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\AccountRoles;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\DeductionRule;
use App\Domain\Intelligence\Audit\DeductionRules;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/**
 * Every check, asked the same two questions: does it find the thing in the company that has it, and
 * does it say one word about it to a company that does not.
 *
 * `$sister` shares the Odoo account, so a query that forgets the company fails here. `$other` has
 * the same Odoo ids in a second account, so a join that forgets the account fails here.
 */
final class EveryCheckIsolationTest extends AuditTestCase
{
    /** These cannot find anything: what they would read is not mirrored, and they say so. */
    private const NEVER_FIND = ['bank_statement_agreement', 'evidence_coverage'];

    /** Asks about two companies at once, so it has tests of its own. */
    private const ABOUT_TWO = ['intercompany_mirrors'];

    protected function setUp(): void
    {
        parent::setUp();
        SubscriptionSources::forget();

        $this->app->instance(DeductionRules::class, new class implements DeductionRules
        {
            public function inForce(int $companyId, string $on): array
            {
                return [new DeductionRule(77, [ExpenseCategory::RENT], ['en' => 'Invented requirement.', 'ar' => 'شرط مُختلَق.'])];
            }
        });
    }

    /** @return array<string, array{0: string}> */
    public static function everyCheckThatCanFind(): array
    {
        return array_map(static fn (string $key): array => [$key], array_combine(array_keys(self::defects()), array_keys(self::defects())));
    }

    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function a_defect_is_found_where_it_is_and_nowhere_else(string $key): void
    {
        $this->prepareFor($key);
        $before = $this->examine($key, to: '2026-07-31');
        self::assertNotSame(CheckResult::FOUND, $before->status, 'An empty company has nothing wrong with it.');

        $this->defectsElsewhere($key);

        self::assertSame(CheckResult::FOUND, $this->examine($key, [$this->sister], to: '2026-07-31')->status, 'In the company beside it.');
        self::assertSame(CheckResult::FOUND, $this->examine($key, [$this->other], to: '2026-07-31')->status, 'In the other account.');
        self::assertEquals($before, $this->examine($key, to: '2026-07-31'), 'And the first company is told nothing.');
    }

    /** Its own finding, the same to the last figure whatever the two beside it hold. */
    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function a_finding_does_not_change_with_what_other_companies_hold(string $key): void
    {
        $this->prepareFor($key);
        self::defects()[$key]($this->books);
        $alone = $this->examine($key, to: '2026-07-31', limit: 50);
        self::assertSame(CheckResult::FOUND, $alone->status);
        self::assertSame([(int) $this->home->id], array_values(array_unique(array_column($alone->evidence, 'company_id'))));

        $this->defectsElsewhere($key);

        self::assertEquals($alone, $this->examine($key, to: '2026-07-31', limit: 50));
    }

    /** A company nothing has ever been recorded for does not borrow the answer of a full one. */
    #[Test]
    #[DataProvider('everyCheckThatCanFind')]
    public function what_was_recorded_for_another_company_is_no_answer_for_this_one(string $key): void
    {
        $this->prepareFor($key);
        $empty = (new Company)->forceFill([
            'odoo_connection_id' => $this->home->odoo_connection_id, 'odoo_id' => 77, 'name' => 'Fixture Empty',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 9,
        ]);
        $empty->save();
        $before = $this->examine($key, [$empty], to: '2026-07-31');

        self::defects()[$key]($this->books);

        self::assertSame(CheckResult::NOT_CHECKED, $before->status, 'Nothing was looked at: '.self::written($before->jsonSerialize()));
        self::assertEquals($before, $this->examine($key, [$empty], to: '2026-07-31'));
    }

    #[Test]
    public function no_check_is_missing_from_this_test(): void
    {
        $keys = array_map(static fn ($check): string => $check->key(), app(BooksAudit::class)->checks());

        self::assertEqualsCanonicalizing($keys, [...array_keys(self::defects()), ...self::NEVER_FIND, ...self::ABOUT_TWO]);
    }

    /** The run a close is held against does not read a company that was only named beside it. */
    #[Test]
    public function a_company_named_beside_the_scope_is_not_itself_examined(): void
    {
        self::defects()['entries_balance']((new MirroredBooks($this->sister, 50000))->readEverything());
        $this->books->invoice('INV/1', '2026-03-10');

        $scope = new AuditScope([(int) $this->home->id], DateRange::of('2026-01-01', '2026-07-31'), besideIds: [(int) $this->sister->id]);
        $report = app(BooksAudit::class)->runForTheBooks($scope);

        self::assertSame([(int) $this->home->id], $report['companies']);
        self::assertContains('entries_balance', array_column($report['findings'], 'check'), 'Something was examined.');
        self::assertStringNotContainsString('OFF/1', self::written($report));
    }

    /**
     * One way to be wrong for each check, in the company the books belong to.
     *
     * @return array<string, Closure(MirroredBooks): mixed>
     */
    private static function defects(): array
    {
        $bank = static fn (MirroredBooks $books): object => $books->account('asset_cash', 'Fixture bank');
        $accrual = static fn (MirroredBooks $books): object => $books->account('liability_current', 'Fixture accrual');
        $named = static function (MirroredBooks $books, object $account, string $role): object {
            AccountRoles::assign($books->company, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), $role);

            return $account;
        };

        return [
            'entries_balance' => static fn (MirroredBooks $books) => $books->entry('OFF/1', '2026-03-10', [[$bank($books), '10.000', '0'], [$accrual($books), '0', '9.000']]),
            'reconciliation_consistency' => static fn (MirroredBooks $books) => $books->entry('REC/1', '2026-03-10', [
                [$books->account('asset_receivable', 'Fixture customers'), '10.000', '0', ['reconciled' => true, 'amount_residual' => '4.000']], [$accrual($books), '0', '10.000'],
            ]),
            'invoice_tax_agreement' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['tax' => '5.000', 'amount_tax' => '9.000']),
            'tax_settings_agreement' => static function (MirroredBooks $books): void {
                $books->invoice('INV/1', '2026-03-10', ['tax' => '5.000']);
                CompanyTaxSetting::query()->withoutGlobalScopes()->updateOrCreate(['company_id' => $books->company->id], ['registration_state' => CompanyTaxSetting::NOT_REGISTERED]);
            },
            'exchange_rates_present' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['currency_code' => 'EUR', 'rate' => '0.3']),
            'posting_dates' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-07-30'),
            'unposted_documents' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['state' => 'draft']),
            'document_totals_agreement' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['amount_total' => '170.000']),
            'payment_status_agreement' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']),
            'credit_note_origins' => static fn (MirroredBooks $books) => $books->creditNote('RINV/1', '2026-03-10'),
            'document_references' => static fn (MirroredBooks $books) => $books->bill('BILL/1', '2026-03-10', ['ref' => null]),
            'document_numbering' => static function (MirroredBooks $books): void {
                foreach (['00001', '00002', '00005'] as $number) {
                    $books->invoice('INV/2026/'.$number, '2026-03-10');
                }
            },
            'possible_duplicates' => static function (MirroredBooks $books): void {
                $supplier = $books->partner('Fixture Supplier');
                $books->bill('BILL/1', '2026-03-10', ['partner' => $supplier, 'ref' => 'S-1']);
                $books->bill('BILL/2', '2026-03-11', ['partner' => $supplier, 'ref' => 'S-1']);
            },
            'unmatched_payments' => static fn (MirroredBooks $books) => $books->payment('PAY/1', '2026-03-10', '10.000'),
            'unreconciled_items' => static function (MirroredBooks $books) use ($bank): void {
                $clearing = $books->account('asset_current', 'Fixture outstanding receipts');
                DB::table('accounting_accounts')->where('id', $clearing->id)->update(['reconcile' => true]);
                $books->entry('BNK/1', '2026-03-10', [[$clearing, '10.000', '0', ['amount_residual' => '10.000']], [$bank($books), '0', '10.000']], ['journal' => 'bank']);
            },
            'invoiced_beyond_ordered' => static fn (MirroredBooks $books) => $books->order('SO/1', '2026-03-10', [['ordered' => '1', 'moved' => '2', 'invoiced' => '2']]),
            'delivered_not_invoiced' => static fn (MirroredBooks $books) => $books->order('SO/1', '2026-03-10', [['ordered' => '2', 'moved' => '2']], ['invoice_status' => 'to invoice', 'delivery_status' => 'full']),
            'purchase_agreement' => static fn (MirroredBooks $books) => $books->purchase('PO/1', '2026-03-10', [['ordered' => '1', 'moved' => '2', 'invoiced' => '2']]),
            'received_not_billed' => static fn (MirroredBooks $books) => $books->purchase('PO/1', '2026-03-10', [['ordered' => '2', 'moved' => '2']], ['invoice_status' => 'to invoice', 'receipt_status' => 'full']),
            'unclassified_expenses' => static fn (MirroredBooks $books) => $books->bill('BILL/1', '2026-03-10'),
            'ledger_revenue_agreement' => static function (MirroredBooks $books) use ($bank): void {
                $books->invoice('INV/1', '2026-03-10');
                $books->entry('MISC/1', '2026-03-10', [[$bank($books), '70.000', '0'], [$books->account('income', 'Fixture sales'), '0', '70.000']]);
            },
            'period_cutoff' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-31', ['date' => '2026-04-01']),
            'unusual_entries' => static fn (MirroredBooks $books) => $books->entry('SAL/1', '2026-03-10', [[$bank($books), '70.000', '0'], [$books->account('income', 'Fixture sales'), '0', '70.000']], ['journal' => 'sale']),
            'unusual_account_totals' => static function (MirroredBooks $books) use ($bank): void {
                foreach (range(1, 13) as $back) {
                    $amount = $back === 3 ? '900.000' : (string) (100 + $back % 3);
                    $books->entry('T/'.$back, CarbonImmutable::parse('2026-07-10')->subMonthsNoOverflow($back)->toDateString(), [
                        [$books->account('expense', 'Fixture travel'), $amount, '0'], [$bank($books), '0', $amount],
                    ]);
                }
            },
            'owner_movements' => static fn (MirroredBooks $books) => $books->entry('CAP/1', '2026-03-10', [
                [$bank($books), '1000.000', '0'], [$named($books, $books->account('equity', 'Fixture capital'), AccountRoles::OWNER_CAPITAL), '0', '1000.000'],
            ]),
            'loans_and_distributions' => static fn (MirroredBooks $books) => $books->entry('LOAN/1', '2026-03-10', [
                [$bank($books), '1000.000', '0'], [$named($books, $books->account('liability_non_current', 'Fixture loan'), AccountRoles::LOAN_RECEIVED), '0', '1000.000'],
            ]),
            'deferred_revenue' => static fn (MirroredBooks $books) => $books->entry('DEF/1', '2026-01-10', [
                [$bank($books), '900.000', '0'], [$named($books, $books->account('liability_current', 'Fixture deferred'), AccountRoles::DEFERRED_REVENUE), '0', '900.000'],
            ]),
            'fixed_assets' => static fn (MirroredBooks $books) => $books->entry('AST/1', '2026-03-10', [[$books->account('asset_fixed', 'Fixture machines'), '800.000', '0'], [$bank($books), '0', '800.000']]),
            'stock_against_books' => static function (MirroredBooks $books) use ($named, $accrual): void {
                $books->stock('10', '400.000');
                $books->entry('STK/1', '2026-03-10', [[$named($books, $books->account('asset_current', 'Fixture stock'), AccountRoles::STOCK_VALUATION), '500.000', '0'], [$accrual($books), '0', '500.000']]);
            },
            'tax_collected_and_paid' => static function (MirroredBooks $books): void {
                $books->invoice('INV/1', '2026-03-10', ['tax' => '5.000']);
                $books->bill('BILL/1', '2026-03-10', ['account' => $books->account('liability_current', 'Fixture tax account')]);
            },
            'deduction_candidates' => static function (MirroredBooks $books): void {
                $rent = $books->account('expense', 'Fixture rent');
                ExpenseClassification::assign($books->company, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($rent->id), ExpenseCategory::RENT);
                $books->bill('BILL/1', '2026-03-10', ['account' => $rent]);
            },
            'cross_border_treatment' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', [
                'partner' => $books->partner('Fixture Omani', ['country_code' => 'OM']), 'tax' => '5.000',
                'tax_odoo_id' => $books->tax('Fixture home 5', (string) $books->company->country_code),
            ]),
            'foreign_exchange' => static function (MirroredBooks $books): void {
                $books->rate('USD', '2026-03-01', '4.00');
                $books->invoice('INV/1', '2026-03-10', ['currency_code' => 'USD', 'rate' => '0.35']);
            },
            'related_party_transactions' => static fn (MirroredBooks $books) => $books->invoice('INV/1', '2026-03-10', ['partner' => $books->partner('Fixture Holding', ['odoo_id' => 4444 + ($books->company->sequence === 1 ? 0 : 1)])]),
            'subscription_revenue' => static fn (MirroredBooks $books) => $books->subscription('SUB/1', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000']]),
        ];
    }

    /** The same thing wrong in the company beside this one, and in the one with the same Odoo ids. */
    private function defectsElsewhere(string $key): void
    {
        self::defects()[$key]((new MirroredBooks($this->sister, 50000))->readEverything());
        self::defects()[$key]((new MirroredBooks($this->other))->readEverything());
    }

    /** What is true of a whole Odoo account, or of the register, before any company has a record. */
    private function prepareFor(string $key): void
    {
        if ($key === 'subscription_revenue') {
            $this->books->watched('2026-01-01', '2026-07-31');
            (new MirroredBooks($this->other))->watched('2026-01-01', '2026-07-31');
            SubscriptionSources::forget();
        }

        if ($key === 'related_party_transactions') {
            $this->app->instance(RelatedParties::class, new class implements RelatedParties
            {
                public function of(int $companyId, string $from, string $to): ?array
                {
                    return [new RelatedParty([4444, 4445], 'Fixture sister company', '2026-01-01', null)];
                }
            });
        }
    }
}
