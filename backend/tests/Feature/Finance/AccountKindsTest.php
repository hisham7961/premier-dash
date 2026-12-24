<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Business\ExpenseKinds\KindsApplied;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Sync\PostSyncPasses;
use App\Jobs\ApplyExpenseKinds;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\ExpenseKindClassification;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PostsExpensesOfUnknownKind;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * An expense whose kind Odoo does not say is of the kind two people agree on, for the days they say, and
 * of no kind before that. What Odoo says stands over it.
 */
final class AccountKindsTest extends TestCase
{
    use PostsExpensesOfUnknownKind;
    use RefreshDatabase;
    use SignsInAfresh;

    private const URL = '/api/v1/finance/account-kinds';

    private const SEES = [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES];

    private OdooConnection $connection;

    private Company $company;

    private Company $other;

    private AccountingAccount $services;

    private User $says;

    private User $agrees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [$this->connection, $this->company, $this->other] = $this->seedCompanies();
        $this->services = $this->account($this->company, 1, 'Services', null);
        $this->posting($this->company, $this->account($this->company, 2, 'Rent', 'expense'), '2026-06-05', '700.000');
        $this->posting($this->company, $this->services, '2026-05-10', '100.000');
        $this->posting($this->company, $this->services, '2026-06-10', '200.000');
        $this->says = $this->userWith([...self::SEES, Permissions::FINANCE_CLASSIFY_ACCOUNTS], [$this->company->id]);
        $this->agrees = $this->userWith([...self::SEES, Permissions::FINANCE_APPROVE_CLASSIFICATION], [$this->company->id]);
    }

    #[Test]
    public function the_accounts_without_a_kind_are_listed_with_what_stands_on_them(): void
    {
        $data = $this->callAs($this->says, 'GET', self::URL)->assertOk()->json('data');

        self::assertSame([['KWD', 2, 1, 0, '300.000', '0.000', '1000.000', '30.0']], array_map(static fn (array $one): array => [
            $one['currency'], $one['postings'], $one['accounts'], $one['without_an_account'],
            $one['unknown']['amount'], $one['classified_here']['amount'], $one['all']['amount'], $one['share_percent'],
        ], $data['companies'][0]['expenses']));
        self::assertTrue($data['companies'][0]['may_propose']);
        self::assertSame([[$this->services->id, '300.000', '2026-05-10', '2026-06-10', []]], array_map(
            static fn (array $one): array => [$one['account_id'], $one['unknown_amount']['amount'], $one['first_on'], $one['last_on'], $one['said']], $data['accounts'],
        ));
        self::assertSame(['expense', 'expense_other', 'expense_depreciation', 'expense_direct_cost', 'not_known'], array_column($data['kinds'], 'code'));
    }

    #[Test]
    public function a_kind_counts_once_somebody_else_has_approved_it_and_on_the_days_it_says(): void
    {
        $said = $this->propose(['valid_from' => '2026-06-01'])->assertCreated()->json('data');

        self::assertSame(['proposed', false, true], [$said['state']['code'], $said['waiting']['may_decide'], $said['waiting']['is_mine']]);
        self::assertSame([null, null], $this->kinds());

        $before = KpiCacheVersion::current();
        $this->approve($said)->assertOk();

        // Odoo's own column stays as Odoo left it.
        self::assertSame([null, 'expense_depreciation'], $this->kinds());
        self::assertSame(2, AccountingEntryLine::query()->withoutGlobalScopes()->whereNull('account_type')->count());
        self::assertNotSame($before, KpiCacheVersion::current());

        $row = ExpenseKindClassification::query()->withoutGlobalScopes()->findOrFail($said['id']);
        self::assertSame(['approved', $this->says->id, $this->agrees->id], [$row->state, $row->proposed_by, $row->decided_by]);
        self::assertNotNull($row->applied_at);

        $data = $this->callAs($this->says, 'GET', self::URL)->json('data');
        self::assertSame(['100.000', '200.000'], [$data['companies'][0]['expenses'][0]['unknown']['amount'], $data['companies'][0]['expenses'][0]['classified_here']['amount']]);
        self::assertSame([$this->says->name, $this->agrees->name, true], [
            $data['accounts'][0]['said'][0]['proposed_by'], $data['accounts'][0]['said'][0]['decided_by'], $data['accounts'][0]['said'][0]['is_applied'],
        ]);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.approval.granted')->where('company_id', $this->company->id)->count());
    }

    #[Test]
    public function nobody_approves_what_they_proposed_whatever_they_hold(): void
    {
        $both = $this->userWith([...self::SEES, Permissions::FINANCE_CLASSIFY_ACCOUNTS, Permissions::FINANCE_APPROVE_CLASSIFICATION], [$this->company->id]);
        $said = $this->propose(by: $both)->assertCreated()->json('data');

        $this->approve($said, $both)->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person']);
        // Whoever only proposes may not approve at all.
        $this->approve($said, $this->says)->assertForbidden();
        self::assertSame([null, null], $this->kinds());
    }

    #[Test]
    public function an_approval_asks_for_the_password_again(): void
    {
        $said = $this->propose()->json('data');

        $this->callAs($this->agrees, 'POST', $this->at($said, 'approval'), ['seen_digest' => $said['waiting']['payload_digest']], freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame([null, null], $this->kinds());
    }

    #[Test]
    public function an_approval_is_of_what_was_on_the_screen(): void
    {
        $said = $this->propose()->json('data');

        $this->callAs($this->agrees, 'POST', $this->at($said, 'approval'), ['seen_digest' => str_repeat('a', 64)])
            ->assertUnprocessable()->assertJsonPath('problems', ['digest_mismatch']);

        DB::table('expense_kind_classifications')->update(['kind' => 'expense_other']);
        $this->approve($said)->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_asked']);
    }

    #[Test]
    public function what_is_refused_or_taken_back_counts_for_nothing_and_is_kept(): void
    {
        $said = $this->propose()->json('data');
        $this->callAs($this->agrees, 'POST', $this->at($said, 'refusal'), ['seen_digest' => $said['waiting']['payload_digest'], 'note' => 'Look again'])->assertOk();

        $again = $this->propose()->assertCreated()->json('data');
        $this->propose()->assertUnprocessable()->assertJsonPath('problems', ['a_change_is_already_waiting']);
        $this->callAs($this->says, 'POST', $this->at($again, 'withdrawal'))->assertOk();

        self::assertSame(['refused', 'withdrawn'], ExpenseKindClassification::query()->withoutGlobalScopes()->orderBy('id')->pluck('state')->all());
        self::assertSame([null, null], $this->kinds());
    }

    #[Test]
    public function a_later_kind_takes_its_own_days_and_leaves_the_others_as_they_were(): void
    {
        $this->posting($this->company, $this->services, '2026-07-01', '40.000');
        $first = $this->propose(['kind' => 'expense', 'valid_from' => '2026-05-01'])->json('data');
        $this->approve($first)->assertOk();
        $second = $this->propose(['kind' => 'expense_direct_cost', 'valid_from' => '2026-06-01', 'valid_to' => '2026-06-30'])->json('data');
        $this->approve($second)->assertOk();

        self::assertSame(['expense', 'expense_direct_cost', 'expense'], $this->kinds());
        self::assertSame([
            [$first['id'], 'replaced', 'expense', '2026-05-01', null, null],
            [$second['id'], 'approved', 'expense_direct_cost', '2026-06-01', '2026-06-30', null],
            [$second['id'] + 1, 'approved', 'expense', '2026-05-01', '2026-05-31', $first['id']],
            [$second['id'] + 2, 'approved', 'expense', '2026-07-01', null, $first['id']],
        ], ExpenseKindClassification::query()->withoutGlobalScopes()->orderBy('id')->get()->map(static fn ($one): array => [
            $one->id, $one->state, $one->kind, $one->valid_from->toDateString(), $one->valid_to?->toDateString(), $one->carried_from_id,
        ])->all());
        self::assertSame($second['id'], ExpenseKindClassification::query()->withoutGlobalScopes()->find($first['id'])->replaced_by_id);
    }

    #[Test]
    public function an_approved_kind_is_taken_back_the_way_it_was_given_and_closed_days_keep_it(): void
    {
        // Nothing stands yet, so there is nothing to take back.
        $this->propose(['kind' => 'not_known'])->assertUnprocessable()->assertJsonPath('problems', ['no_kind_stands_on_these_days']);
        self::assertFalse($this->callAs($this->says, 'GET', self::URL)->json('data.accounts.0.has_a_kind'));

        $this->approve($this->propose(['valid_from' => '2026-05-01'])->assertCreated()->json('data'))->assertOk();
        self::assertSame(['expense_depreciation', 'expense_depreciation'], $this->kinds());
        self::assertTrue($this->callAs($this->says, 'GET', self::URL)->json('data.accounts.0.has_a_kind'));
        ClosingPeriod::query()->create([
            'company_id' => $this->company->id, 'scope' => 'month', 'label' => '2026-05', 'period_start' => '2026-05-01', 'period_end' => '2026-05-31',
            'status' => ClosingLifecycle::APPROVED, 'opened_at' => now(),
        ]);

        $this->propose(['kind' => 'not_known', 'valid_from' => '2026-05-01'])->assertUnprocessable()->assertJsonPath('problems', ['some_of_these_days_are_closed']);
        $back = $this->propose(['kind' => 'not_known', 'valid_from' => '2026-06-01', 'reason' => 'They were rents after all'])->assertCreated()->json('data');
        self::assertSame(['expense_depreciation', 'expense_depreciation'], $this->kinds(), 'It stands until somebody else has agreed.');
        $this->approve($back, $this->says)->assertForbidden();
        $this->approve($back)->assertOk();

        self::assertSame(['expense_depreciation', null], $this->kinds());
        $data = $this->callAs($this->says, 'GET', self::URL)->json('data');
        self::assertSame('200.000', $data['companies'][0]['expenses'][0]['unknown']['amount']);
        self::assertSame([['Not known', '2026-06-01', null], ['Depreciation', '2026-05-01', '2026-05-31']], collect($data['accounts'][0]['said'])->where('state.code', 'approved')
            ->sortByDesc('valid_from')->map(static fn (array $one): array => [$one['kind']['en'], $one['valid_from'], $one['valid_to']])->values()->all());
        self::assertSame(2, AuditLog::query()->where('action', 'legal.approval.granted')->where('company_id', $this->company->id)->count());

        // And another kind can be said of the same days afterwards.
        $this->approve($this->propose(['kind' => 'expense', 'valid_from' => '2026-06-01'])->assertCreated()->json('data'))->assertOk();
        self::assertSame(['expense_depreciation', 'expense'], $this->kinds());
    }

    #[Test]
    public function one_account_is_never_of_two_kinds_on_one_day(): void
    {
        $row = ['company_id' => $this->company->id, 'accounting_account_id' => $this->services->id, 'reason' => 'x', 'state' => 'approved'];
        DB::table('expense_kind_classifications')->insert([...$row, 'kind' => 'expense', 'valid_from' => '2026-01-01', 'valid_to' => '2026-03-31']);

        $this->expectException(QueryException::class);
        DB::table('expense_kind_classifications')->insert([...$row, 'kind' => 'expense_other', 'valid_from' => '2026-03-31', 'valid_to' => null]);
    }

    #[Test]
    public function no_day_of_a_closed_period_is_said_anything_of_before_it_is_reopened(): void
    {
        $said = $this->propose(['valid_from' => '2026-05-01'])->assertCreated()->json('data');
        $closed = ClosingPeriod::query()->create([
            'company_id' => $this->company->id, 'scope' => 'month', 'label' => '2026-05', 'period_start' => '2026-05-01', 'period_end' => '2026-05-31',
            'status' => ClosingLifecycle::APPROVED, 'opened_at' => now(),
        ]);

        // Closed between the proposal and the answer.
        $this->approve($said)->assertUnprocessable()->assertJsonPath('problems', ['some_of_these_days_are_closed']);
        $this->callAs($this->says, 'POST', $this->at($said, 'withdrawal'))->assertOk();

        $this->propose(['valid_from' => '2026-05-31'])->assertUnprocessable()->assertJsonPath('problems', ['some_of_these_days_are_closed']);
        $this->propose(['valid_from' => '2026-01-01'])->assertUnprocessable();
        $data = $this->callAs($this->says, 'GET', self::URL)->json('data');
        self::assertSame([['from' => '2026-05-01', 'to' => '2026-05-31']], $data['companies'][0]['closed']);
        self::assertSame('2026-06-01', $data['accounts'][0]['open_from']);

        $free = $this->propose(['valid_from' => '2026-06-01'])->assertCreated()->json('data');
        $this->callAs($this->says, 'POST', $this->at($free, 'withdrawal'))->assertOk();
        $closed->forceFill(['status' => 'reopened', 'reopened_at' => now(), 'reopened_by' => $this->says->id, 'reopen_reason' => 'A correction'])->save();
        $this->propose(['valid_from' => '2026-05-31'])->assertCreated();
    }

    #[Test]
    public function what_odoo_says_stands_over_what_was_approved_here(): void
    {
        $said = $this->propose(['valid_from' => '2026-05-01'])->json('data');
        $this->approve($said)->assertOk();
        self::assertSame(['expense_depreciation', 'expense_depreciation'], $this->kinds());

        $this->services->forceFill(['account_type' => 'expense'])->save();
        (new PostSyncPasses($this->connection))->refreshDenormalisedDates();
        $done = (new PostSyncPasses($this->connection))->kindsOfExpenses();

        self::assertSame(['given_way' => 1, 'applied' => 2], $done);
        self::assertSame([null, null], $this->kinds());
        self::assertSame(['replaced', 'source'], array_values((array) DB::table('expense_kind_classifications')->first(['state', 'replaced_because'])));
        self::assertSame(1, AuditLog::query()->where('action', KindsApplied::SOURCE_SAYS)->where('company_id', $this->company->id)->count());
        $this->propose()->assertUnprocessable()->assertJsonPath('problems', ['odoo_says_the_kind_itself']);
    }

    #[Test]
    public function a_proposal_is_not_approved_once_odoo_says_the_kind(): void
    {
        $said = $this->propose()->json('data');
        $this->services->forceFill(['account_type' => 'expense'])->save();

        $this->approve($said)->assertUnprocessable()->assertJsonPath('problems', ['odoo_says_the_kind_itself']);
    }

    #[Test]
    public function a_posting_that_arrives_later_gets_the_kind_that_stands_for_its_day(): void
    {
        $this->approve($this->propose(['valid_from' => '2026-06-01'])->json('data'))->assertOk();
        $this->posting($this->company, $this->services, '2026-05-20', '5.000');
        $this->posting($this->company, $this->services, '2026-07-02', '6.000');

        self::assertSame(['given_way' => 0, 'applied' => 1], (new PostSyncPasses($this->connection))->kindsOfExpenses());
        self::assertSame([null, 'expense_depreciation', null, 'expense_depreciation'], $this->kinds());
        self::assertSame(['given_way' => 0, 'applied' => 0], (new PostSyncPasses($this->connection))->kindsOfExpenses(), 'a second time changes nothing');
    }

    #[Test]
    public function another_company_on_the_same_account_keeps_its_own_answer(): void
    {
        $this->posting($this->other, $this->services, '2026-06-10', '900.00');
        $this->approve($this->propose(['valid_from' => '2026-05-01'])->json('data'))->assertOk();

        self::assertSame(['expense_depreciation', 'expense_depreciation', null], $this->kinds());

        $theirs = $this->userWith([...self::SEES, Permissions::FINANCE_CLASSIFY_ACCOUNTS], [$this->other->id]);
        $data = $this->callAs($theirs, 'GET', self::URL)->json('data');
        self::assertSame([$this->other->id], array_column($data['companies'], 'id'));
        self::assertSame([['900.00', []]], array_map(static fn (array $one): array => [$one['unknown_amount']['amount'], $one['said']], $data['accounts']));
    }

    #[Test]
    public function a_company_or_an_account_somebody_does_not_reach_is_not_there(): void
    {
        $said = $this->propose()->json('data');
        $stranger = $this->userWith([...self::SEES, Permissions::FINANCE_CLASSIFY_ACCOUNTS, Permissions::FINANCE_APPROVE_CLASSIFICATION], [$this->other->id]);
        $foreign = $this->account($this->other, 77, 'Theirs', null);

        $this->propose(by: $stranger)->assertNotFound();
        $this->propose(['account_id' => $foreign->id])->assertNotFound();
        $this->propose(['account_id' => 0])->assertNotFound();
        $this->callAs($stranger, 'POST', $this->at($said, 'refusal'), ['seen_digest' => $said['waiting']['payload_digest']])->assertNotFound();
        $this->callAs($stranger, 'POST', self::URL.'/'.$this->other->id.'/'.$said['id'].'/approval', ['seen_digest' => $said['waiting']['payload_digest']])->assertNotFound();
        $this->callAs($this->agrees, 'POST', self::URL.'/'.$this->company->id.'/999999/approval', ['seen_digest' => str_repeat('a', 64)])->assertNotFound();
        self::assertSame(1, ExpenseKindClassification::query()->withoutGlobalScopes()->where('state', 'proposed')->count());
    }

    #[Test]
    public function the_right_is_given_company_by_company(): void
    {
        $person = $this->userWith(self::SEES, [$this->company->id, $this->other->id]);
        $permission = DB::table('permissions')->where('key', Permissions::FINANCE_CLASSIFY_ACCOUNTS)->value('id');
        DB::table('user_company_permissions')->insert(['user_id' => $person->id, 'company_id' => $this->company->id, 'permission_id' => $permission, 'granted_by' => $this->says->id, 'purpose' => 'Books', 'starts_at' => now()->subDay(), 'created_at' => now()]);
        $this->posting($this->other, $theirs = $this->account($this->other, 78, 'Theirs', null), '2026-06-10', '50.00');

        self::assertTrue(CompanyAuthority::holds($person->fresh(), Permissions::FINANCE_CLASSIFY_ACCOUNTS, $this->company->id));
        $this->propose(by: $person->fresh())->assertCreated();
        $this->callAs($person->fresh(), 'POST', self::URL.'/'.$this->other->id, $this->body(['account_id' => $theirs->id]))->assertForbidden();
    }

    #[Test]
    public function an_account_of_salaries_is_shown_and_decided_only_by_whoever_may_see_what_is_paid(): void
    {
        ExpenseClassification::assign($this->company, $this->services, ExpenseCategory::PAYROLL, $this->says);
        $data = $this->callAs($this->says, 'GET', self::URL)->assertOk()->json('data');
        self::assertSame([[], 0], [$data['accounts'], $data['companies'][0]['expenses'][0]['postings']]);
        $this->propose()->assertNotFound();

        $may = $this->userWith([...self::SEES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_CLASSIFY_ACCOUNTS], [$this->company->id]);
        $said = $this->propose(by: $may)->assertCreated()->json('data');
        $this->approve($said)->assertForbidden();
        self::assertStringNotContainsString('Services', (string) $this->callAs($this->agrees, 'GET', '/api/v1/legal/approvals/'.$said['waiting']['id'])->getContent());
    }

    #[Test]
    public function what_was_approved_is_put_on_the_postings_by_a_job_after_the_decision(): void
    {
        $said = $this->propose(['valid_from' => '2026-05-01'])->json('data');
        Queue::fake([ApplyExpenseKinds::class]);
        $this->approve($said)->assertOk();

        Queue::assertPushed(ApplyExpenseKinds::class, fn (ApplyExpenseKinds $one): bool => $one->companyId === $this->company->id && $one->accountId === $this->services->id);
        self::assertSame([null, null], $this->kinds());
        self::assertFalse($this->callAs($this->says, 'GET', self::URL)->json('data.accounts.0.said.0.is_applied'));
        self::assertNotNull(Approval::query()->withoutGlobalScopes()->findOrFail($said['waiting']['id'])->consumed_at);
    }

    /** @return list<string|null> what was approved, posting by posting in the order they were made */
    private function kinds(): array
    {
        return AccountingEntryLine::query()->withoutGlobalScopes()->where('accounting_account_id', $this->services->id)->orderBy('id')->pluck('classified_kind')->all();
    }

    /** @param  array<string, mixed>  $more */
    private function propose(array $more = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->says, 'POST', self::URL.'/'.$this->company->id, $this->body($more));
    }

    /** @param  array<string, mixed>  $said */
    private function approve(array $said, ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->agrees, 'POST', $this->at($said, 'approval'), ['seen_digest' => $said['waiting']['payload_digest']]);
    }

    /** @param  array<string, mixed>  $said */
    private function at(array $said, string $what): string
    {
        return self::URL.'/'.$this->company->id.'/'.$said['id'].'/'.$what;
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function body(array $more = []): array
    {
        return ['account_id' => $this->services->id, 'kind' => 'expense_depreciation', 'valid_from' => '2026-06-01', 'reason' => 'It holds the yearly wear of the vans', ...$more];
    }
}
