<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Business\AccountRoles;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksReading;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Reporting\AuditFindingsView;
use App\Jobs\RunBooksAudit;
use App\Models\AccountingAccount;
use App\Models\AuditLog;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\Company;
use App\Models\Currency;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Intelligence\Audit\AuditTestCase;
use Tests\Support\MirroredBooks;
use Tests\Support\NothingSoldBefore;

/**
 * What the checks on the books found, asked for over HTTP by one reader at a time.
 *
 * The run stores everything it finds, for everybody. So each of these asks what one reader gets back:
 * which companies, which checks, which values inside a finding, and what the file says that they may
 * take away.
 */
final class BooksAuditApiTest extends AuditTestCase
{
    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->entity = $this->entityOf($this->home);
    }

    // ─── What stands open ───

    #[Test]
    public function the_overview_says_what_is_open_and_what_could_not_be_looked_at(): void
    {
        $this->offBalance('OFF/1');
        $this->books->bill('BILL/1', '2026-03-10', ['ref' => null]);
        $this->look();

        $data = $this->actingAs($this->reader($this->everyPermission()))->getJson($this->url())->assertOk()->json('data');
        $checks = array_column($data['checks'], null, 'check');

        self::assertSame((int) $this->home->id, $data['company']['id']);
        self::assertSame(array_sum(array_column($data['checks'], 'open')), $data['open']);
        self::assertSame($data['open'], $data['new'], 'The first run finds everything for the first time.');
        self::assertSame(['found', 1, 1], [$checks['entries_balance']['state'], $checks['entries_balance']['open'], $checks['entries_balance']['new']]);
        self::assertSame('clean', $checks['document_totals_agreement']['state']);
        self::assertSame(['not_checked', 'nothing_to_examine'], [$checks['foreign_exchange']['state'], $checks['foreign_exchange']['code']], 'Nothing in another currency to look at.');

        // What nobody could look at says so, in both languages, and is not among the clean.
        $statements = $checks['bank_statement_agreement'];
        self::assertSame(['not_checked', 'source_not_held', 0], [$statements['state'], $statements['code'], $statements['open']]);
        self::assertNotEmpty($statements['reason']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $statements['reason_ar']);

        self::assertSame('complete', $data['last_run']['state']);
        self::assertSame($data['last_run']['checks_asked'], $data['last_run']['checks_settled']);
        self::assertSame([], $data['running']);
        self::assertNotContains('bank_statement_agreement', array_column($data['withheld'], 'check'));
    }

    #[Test]
    public function books_nobody_has_looked_at_are_not_books_with_nothing_wrong(): void
    {
        $this->offBalance('OFF/1');

        $data = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');

        self::assertNull($data['last_run']);
        self::assertSame(['not_attempted'], array_values(array_unique(array_column($data['checks'], 'state'))));
    }

    /** @return iterable<string, array{string}> */
    public static function answers(): iterable
    {
        yield 'the overview' => [''];
        yield 'the findings' => ['/findings'];
        yield 'one finding' => ['/findings/{finding}'];
        yield 'one check' => ['/checks/entries_balance'];
        yield 'the runs' => ['/sweeps'];
        yield 'one run' => ['/sweeps/{sweep}'];
    }

    #[Test]
    #[DataProvider('answers')]
    public function every_answer_says_it_is_no_audit_opinion_and_that_the_source_is_only_read(string $path): void
    {
        $this->offBalance('OFF/1');
        $sweep = $this->look();
        $path = strtr($path, ['{finding}' => (string) $this->found('entries_balance')->id, '{sweep}' => (string) $sweep->id]);

        $meta = $this->actingAs($this->reader())->getJson($this->url($path))->assertOk()->json('meta');

        self::assertSame(__('legal.audit_is_not_an_audit_opinion', [], 'en'), $meta['not_an_audit_opinion']);
        self::assertSame(__('legal.audit_is_not_an_audit_opinion', [], 'ar'), $meta['not_an_audit_opinion_ar']);
        self::assertSame(__('legal.audit_reads_the_source_and_never_writes', [], 'ar'), $meta['source_is_read_only_ar']);
    }

    // ─── Who may see what ───

    #[Test]
    public function a_check_the_reader_may_not_open_is_named_and_nothing_more_is_said_of_it(): void
    {
        $this->offBalance('OFF/1');
        $this->books->order('SO/1', '2026-03-10', [['ordered' => '1', 'moved' => '2', 'invoiced' => '2']]);
        $sweep = $this->look();
        $sales = $this->reader([Permissions::SALES_VIEW]);

        $data = $this->actingAs($sales)->getJson($this->url())->assertOk()->json('data');
        self::assertContains('entries_balance', array_column($data['withheld'], 'check'));
        self::assertNotContains('entries_balance', array_column($data['checks'], 'check'));
        self::assertSame(array_sum(array_column($data['checks'], 'open')), $data['open']);

        $row = $this->found('entries_balance');
        $lists = [$this->url('/findings'), $this->url('/sweeps/'.$sweep->id)];

        foreach ($lists as $list) {
            self::assertStringNotContainsString('OFF/1', self::written($this->getJson($list)->assertOk()->json()));
        }

        $refused = $this->getJson($this->url('/findings?check=entries_balance'))->assertForbidden();
        self::assertStringNotContainsString('OFF/1', self::written($refused->json()));
        self::assertNotContains('entries_balance', array_column($this->getJson($lists[1])->json('data.stretches.0.checks'), 'check'));
        $this->getJson($this->url('/findings/'.$row->id))->assertNotFound();
        $this->getJson($this->url('/checks/entries_balance'))->assertForbidden();
        $this->getJson($this->url('/checks/no_such_check'))->assertNotFound();
    }

    #[Test]
    public function one_company_is_answered_for_at_a_time_and_only_one_the_entity_answers_for(): void
    {
        $this->join($this->entity, $this->other);
        $this->join($this->entity, $this->sister, 'proposed');
        $this->offBalance('HOME/1');
        $theirs = (new MirroredBooks($this->other))->readEverything();
        $this->offBalance('OTHER/1', books: $theirs);
        $this->look();
        $this->look($this->other);

        $both = $this->reader(companies: [$this->home, $this->sister, $this->other]);
        $this->actingAs($both);

        $companies = $this->getJson($this->url())->assertOk()->json('data.companies');
        self::assertEqualsCanonicalizing([(int) $this->home->id, (int) $this->other->id], array_column($companies, 'id'));

        $first = self::written($this->getJson($this->url('/findings'))->json('data'));
        $second = self::written($this->getJson($this->url('/findings?company_id='.$this->other->id))->json('data'));
        self::assertStringContainsString('HOME/1', $first);
        self::assertStringNotContainsString('OTHER/1', $first);
        self::assertStringContainsString('OTHER/1', $second);
        self::assertStringNotContainsString('HOME/1', $second);

        // The link to this one was never confirmed, so nothing is said of its books here.
        $this->getJson($this->url('/findings?company_id='.$this->sister->id))->assertNotFound();

        // Somebody who may open one of the two is told there is another, and nothing about it.
        $this->actingAs($this->reader());
        $data = $this->getJson($this->url())->assertOk()->json('data');
        self::assertSame([[(int) $this->home->id], 1], [array_column($data['companies'], 'id'), $data['companies_not_open']]);
        self::assertStringNotContainsString((string) $this->other->displayName(), self::written($data));
        $this->getJson($this->url('?company_id='.$this->other->id))->assertNotFound();

        $elsewhere = $this->found('entries_balance', $this->other);
        $run = BooksAuditSweep::query()->withoutCompanyScope()->where('company_id', $this->other->id)->sole();
        $this->getJson($this->url('/findings/'.$elsewhere->id))->assertNotFound();
        $this->getJson($this->url('/sweeps/'.$run->id))->assertNotFound();
    }

    #[Test]
    public function another_entitys_books_are_out_of_reach_by_every_address(): void
    {
        $theirs = $this->entityOf($this->other);
        $this->offBalance('OFF/1', books: (new MirroredBooks($this->other))->readEverything());
        $sweep = $this->look($this->other);
        $row = $this->found('entries_balance', $this->other);
        $this->actingAs($this->reader(manage: true));

        foreach (['', '/findings', '/findings/'.$row->id, '/checks/entries_balance', '/sweeps', '/sweeps/'.$sweep->id] as $path) {
            $this->getJson("/api/v1/legal/entities/{$theirs->id}/books-audit{$path}")->assertNotFound();
        }

        // And its record is not opened through an entity that is the reader's own.
        $this->getJson($this->url('/findings/'.$row->id))->assertNotFound();
        $this->postJson($this->url('/findings/'.$row->id.'/remediation-requests'), ['note' => 'Fixture words'])->assertNotFound();
        $this->putJson($this->url('/findings/'.$row->id.'/explanation'), ['explanation' => 'Fixture words'])->assertNotFound();
        $this->postJson($this->url('/sweeps'), ['company_id' => $this->other->id, 'span' => 'recent'])->assertNotFound();
        $this->postJson($this->url('/sweeps/'.$sweep->id.'/stop'))->assertNotFound();
        self::assertSame(0, LegalAuditRemediationRequest::query()->withoutGlobalScopes()->count());
        self::assertNull($row->refresh()->explained_at);
    }

    /** That there is a second company, and what it has not booked, is for whoever may open both. */
    #[Test]
    public function what_lies_between_two_companies_is_shown_to_who_may_open_both(): void
    {
        $this->saleToTheSister('INV/1');
        $sweep = $this->look();
        $row = $this->found('intercompany_mirrors');

        $this->actingAs($this->reader(companies: [$this->home, $this->sister]));
        $mirrors = $this->check('intercompany_mirrors');
        self::assertSame(['found', 1], [$mirrors['state'], $mirrors['open']]);
        $shown = $this->getJson($this->url('/findings/'.$row->id))->assertOk()->json('data');
        self::assertSame((int) $this->sister->id, $shown['other_company']['id']);

        $this->actingAs($this->reader());
        $mirrors = $this->check('intercompany_mirrors');
        self::assertSame(['not_checked', 'needs_another_company', 0, null], [$mirrors['state'], $mirrors['code'], $mirrors['open'], $mirrors['examined']]);
        $this->getJson($this->url('/findings/'.$row->id))->assertNotFound();

        $everything = array_map(fn (string $path): string => self::written($this->getJson($this->url($path))->assertOk()->json()), [
            '', '/findings', '/sweeps/'.$sweep->id, '/checks/intercompany_mirrors?from=2026-01-01&to=2026-06-30',
        ]);

        foreach ([(string) $this->sister->displayName(), 'AE-700'] as $theirs) {
            self::assertStringNotContainsString($theirs, implode('', $everything));
        }

        self::assertStringNotContainsString('intercompany_mirrors', $everything[1]);
    }

    #[Test]
    public function an_amount_behind_a_permission_of_its_own_says_it_is_withheld(): void
    {
        $salaries = $this->books->account('expense', 'Fixture salaries');
        ExpenseClassification::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($salaries->id), ExpenseCategory::PAYROLL);
        $this->books->entry('PAY/9', '2026-03-10', [[$salaries, '7123.000', '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', '7123.000']], ['journal' => 'sale']);
        $sweep = $this->look();
        $row = $this->found('unusual_entries');

        $this->actingAs($this->reader([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES]));
        $paths = ['/findings/'.$row->id, '/findings', '/checks/unusual_entries', '/sweeps/'.$sweep->id, ''];
        $shown = $this->getJson($this->url($paths[0]))->assertOk()->json('data.evidence.values');
        $amount = array_column($shown, null, 'label')['Amount'];
        self::assertSame([true, null], [$amount['withheld'], $amount['value']]);

        foreach ($paths as $path) {
            self::assertFigureNowhere('7123', $this->getJson($this->url($path))->assertOk()->json(), $path);
        }

        $this->actingAs($this->reader([
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_VIEW_BANK_BALANCES,
        ]));
        self::assertStringContainsString('7123', self::written($this->getJson($this->url($paths[0]))->assertOk()->json()));
    }

    // ─── One finding ───

    #[Test]
    public function a_finding_carries_all_seven_things_under_their_own_names(): void
    {
        $this->offBalance('OFF/1');
        $this->look();

        $finding = $this->actingAs($this->reader())->getJson($this->url('/findings/'.$this->found('entries_balance')->id))->assertOk()->json('data');

        self::assertSame('entries_balance', $finding['finding_type']);
        self::assertSame((int) $this->home->id, $finding['scope']['company_id']);
        self::assertSame(['2026-03-01', '2026-03-31'], [$finding['scope']['from'], $finding['scope']['to']]);
        self::assertSame('OFF/1', $finding['evidence']['reference']);
        self::assertNotEmpty($finding['evidence']['values']);
        self::assertSame('confirmed', $finding['confidence']);
        self::assertSame(['2026-03'], $finding['affected_periods']);

        foreach (['method', 'remediation', 'title', 'note'] as $words) {
            self::assertNotEmpty($finding[$words], $words);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $finding[$words.'_ar'], $words);
        }

        // What the platform keeps for itself stays with it.
        self::assertStringNotContainsString('identity', self::written($finding));
    }

    /** A name is looked up when somebody who may see it asks. No finding holds one. */
    #[Test]
    public function who_a_finding_is_with_is_told_to_who_may_see_parties(): void
    {
        $this->books->bill('BILL/1', '2026-03-10', ['ref' => null, 'partner' => $this->books->partner('Fixture Supplier')]);
        // The same number in the other Odoo account is somebody else.
        (new MirroredBooks($this->other))->partner('Fixture Stranger');
        $this->look();
        $row = $this->found('document_references');
        self::assertStringNotContainsString('Fixture Supplier', self::written(DB::table('books_audit_findings')->get()));

        $shown = $this->actingAs($this->reader())->getJson($this->url('/findings/'.$row->id))->assertOk()->json('data');
        self::assertSame(['name' => null, 'withheld' => true], $shown['party']);
        self::assertStringNotContainsString('Fixture Supplier', self::written($shown));

        $this->actingAs($this->reader([Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        self::assertSame(['name' => 'Fixture Supplier', 'withheld' => false], $this->getJson($this->url('/findings/'.$row->id))->json('data.party'));
    }

    #[Test]
    public function a_finding_leads_to_its_record_while_that_is_there_and_may_be_opened(): void
    {
        $this->app->instance(RelatedParties::class, new class implements RelatedParties
        {
            public function of(int $companyId, string $from, string $to): ?array
            {
                return [new RelatedParty([4444], 'Fixture sister company', '2026-01-01', null)];
            }
        });
        $invoice = $this->books->invoice('INV/1', '2026-03-10', ['partner' => $this->books->partner('Fixture Holding', ['odoo_id' => 4444])]);
        $sweep = $this->look();
        $url = $this->url('/findings/'.$this->found('related_party_transactions')->id);
        $link = ['type' => 'invoice', 'id' => (int) $invoice->id];

        // Somebody who may see parties and not invoices reads the finding and is offered no page.
        $this->actingAs($this->reader([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        self::assertNull($this->getJson($url)->assertOk()->json('data.link'));
        self::assertNull($this->getJson($this->url('/checks/related_party_transactions'))->json('data.result.evidence.0.link'));

        $this->actingAs($this->reader([Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        self::assertEquals($link, $this->getJson($url)->json('data.link'));
        self::assertEquals($link, $this->getJson($this->url('/findings?check=related_party_transactions'))->json('data.0.link'));

        DB::table('invoices')->where('id', $invoice->id)->update(['removed_at' => now()]);
        self::assertNull($this->getJson($url)->json('data.link'));
        self::assertSame('complete', $sweep->state);
    }

    #[Test]
    public function the_list_keeps_what_was_asked_for_and_puts_the_worst_first(): void
    {
        $this->books->bill('BILL/1', '2026-03-10', ['ref' => null]);
        $this->offBalance('OFF/1');
        $this->look();
        $this->travel(1)->days();
        $this->offBalance('OFF/2', '2026-07-15');
        $this->look();
        $this->actingAs($this->reader());

        $all = $this->getJson($this->url('/findings'))->assertOk()->json();
        self::assertSame('urgent', $all['data'][0]['severity']);
        self::assertSame($all['meta']['total'], count($all['data']));
        self::assertSame(['OFF/2', 'OFF/1'], array_column($this->getJson($this->url('/findings?check=entries_balance'))->json('data'), 'reference'));
        self::assertSame(['OFF/2'], array_column($this->getJson($this->url('/findings?check=entries_balance&new=1'))->json('data'), 'reference'));
        self::assertSame([], $this->getJson($this->url('/findings?state=gone'))->json('data'));

        // Balanced since, so the next run does not find it. That is all that is said.
        DB::table('accounting_entry_lines')->whereIn('accounting_entry_id', DB::table('accounting_entries')->where('name', 'OFF/1')->select('id'))->where('credit', '>', 0)->update(['credit' => '10.000']);
        $this->travel(1)->days();
        $this->look();
        $gone = $this->getJson($this->url('/findings?state=gone&check=entries_balance'))->json('data');
        self::assertSame([['OFF/1', 'gone']], array_map(static fn (array $row): array => [$row['reference'], $row['state']], $gone));
        $this->getJson($this->url('/findings?state=fixed'))->assertUnprocessable();
    }

    /** A page about one check has its name to put at the top, whether or not anything is under it. */
    #[Test]
    public function the_list_of_one_check_says_which_it_is_even_when_it_is_empty(): void
    {
        $this->actingAs($this->reader());

        $meta = $this->getJson($this->url('/findings?check=entries_balance'))->assertOk()->json('meta');
        $check = app(BooksAudit::class)->check('entries_balance');
        self::assertSame(
            ['entries_balance', $check->title()['en'], $check->title()['ar'], $check->method()['en'], $check->remediation()['ar'], $check->severity()],
            [$meta['check']['check'], $meta['check']['title'], $meta['check']['title_ar'], $meta['check']['method'], $meta['check']['remediation_ar'], $meta['check']['severity']],
        );
        self::assertSame(['id' => (int) $this->home->id, 'name' => $this->home->displayName(), 'currency_code' => 'KWD'], $meta['company']);
        self::assertNull($this->getJson($this->url('/findings'))->json('meta.check'));

        $this->getJson($this->url('/findings?check=no_such_check'))->assertNotFound();
        $this->getJson($this->url('/findings?check=owner_movements'))->assertForbidden();
    }

    /** A list with nothing in it is read by what was looked at, what of that was left, or why nothing was. */
    #[Test]
    public function the_list_of_one_check_says_what_the_last_run_looked_at_and_what_it_left_unjudged(): void
    {
        $this->actingAs($this->reader());
        $said = fn (string $check, string $asked = ''): ?array => $this->getJson($this->url("/findings?check={$check}{$asked}"))->assertOk()->json('meta.looked_at');
        self::assertNull($said('document_totals_agreement'), 'Nobody has looked yet.');

        // Kept without the line it is made of, so only its totals can be compared.
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['lines' => []]);
        $this->books->invoice('INV/2025/00001', '2025-03-05');
        $run = $this->look();

        $of = $said('document_totals_agreement');
        self::assertSame(
            ['clean', null, 1, $run->covers_from->toDateString(), $run->covers_to->toDateString(), $run->finished_at->toIso8601String()],
            [$of['state'], $of['reason'], $of['examined'], $of['from'], $of['to'], $of['finished_at']],
        );
        self::assertSame([1], array_column($of['unjudged'], 'count'));
        self::assertStringContainsString('by their totals only', $of['unjudged'][0]['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $of['unjudged'][0]['ar']);
        self::assertSame($of['unjudged'], $this->check('document_totals_agreement')['unjudged'], 'The overview says the same.');

        // Where it could not look, the reason stands in place of both.
        $none = $said('foreign_exchange');
        self::assertSame(['not_checked', 'nothing_to_examine', []], [$none['state'], $none['code'], $none['unjudged']]);
        self::assertNotEmpty($none['reason']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $none['reason_ar']);

        // A year long past is told by the run that looked at it, and by no other.
        self::assertNull($said('document_totals_agreement', '&from=2025-01-01&to=2025-12-31'));
        [$back] = app(BooksSweep::class)->openHistory((int) $this->home->id, '2025-01-01');
        $this->carry((int) $back->id);
        $then = $said('document_totals_agreement', '&from=2025-01-01&to=2025-12-31');
        self::assertSame(['2025-01-01', '2025-12-31', 1, []], [$then['from'], $then['to'], $then['examined'], $then['unjudged']]);
        self::assertSame($run->covers_from->toDateString(), $said('document_totals_agreement')['from'], 'And the daily run still speaks for now.');
    }

    /** Two years that overlap a finding both show it, and a year that does not shows nothing of it. */
    #[Test]
    public function the_list_can_be_kept_to_the_days_a_finding_is_about_and_read_a_page_at_a_time(): void
    {
        foreach (['OFF/1' => '2025-11-10', 'OFF/2' => '2026-03-10', 'OFF/3' => '2026-04-10'] as $name => $on) {
            $this->offBalance($name, $on);
        }
        $this->look();
        $this->actingAs($this->reader());
        $of = fn (string $asked): array => $this->getJson($this->url('/findings?check=entries_balance&'.$asked))->assertOk()->json();

        self::assertSame(['OFF/3', 'OFF/2'], array_column($of('from=2026-01-01&to=2026-12-31')['data'], 'reference'));
        self::assertSame(['OFF/1'], array_column($of('from=2025-01-01&to=2025-12-31')['data'], 'reference'));
        self::assertSame([], $of('to=2024-12-31')['data']);

        // On the edge of what was asked for, which is still inside it.
        self::assertSame(['OFF/2'], array_column($of('from=2026-03-10&to=2026-03-10')['data'], 'reference'));

        $second = $of('per_page=2&page=2');
        self::assertSame(['OFF/1'], array_column($second['data'], 'reference'));
        self::assertSame([3, 2, 2, 2], [$second['meta']['total'], $second['meta']['page'], $second['meta']['per_page'], $second['meta']['last_page']]);

        foreach (['from=last-year', 'per_page=0', 'per_page=101'] as $wrong) {
            $this->getJson($this->url('/findings?'.$wrong))->assertUnprocessable();
        }
    }

    // ─── What is done about it ───

    #[Test]
    public function asking_for_it_to_be_put_right_gives_somebody_a_task(): void
    {
        $this->offBalance('OFF/1');
        $this->look();
        $row = $this->found('entries_balance');
        $clerk = $this->reader();
        $outsider = $this->reader([Permissions::SALES_VIEW]);
        $asker = $this->reader(manage: true);
        $url = $this->url('/findings/'.$row->id.'/remediation-requests');
        $words = ['note' => 'Fixture words about Fixture Person', 'target_on' => '2026-08-01'];

        $this->actingAs($clerk)->postJson($url, $words)->assertForbidden();
        $this->actingAs($asker);
        $this->postJson($url, ['note' => ''])->assertUnprocessable();
        $this->postJson($url, [...$words, 'state' => 'done'])->assertUnprocessable();
        self::assertSame(['the_assignee_may_not_open_this_finding'], $this->postJson($url, [...$words, 'assign_to' => $outsider->id])->assertUnprocessable()->json('problems'));
        self::assertSame(0, Task::query()->withoutGlobalScopes()->where('kind', Task::AUDIT_REMEDIATION)->count());

        $made = $this->postJson($url, [...$words, 'assign_to' => $clerk->id])->assertCreated()->json();
        self::assertSame(['requested', $words['note'], $clerk->name, '2026-08-01'], [
            $made['data']['state'], $made['data']['note'], $made['data']['task']['assigned_to'], $made['data']['task']['target_on'],
        ]);
        self::assertNotEmpty($made['meta']['nothing_was_sent_to_the_source_ar']);

        $offered = array_column($this->getJson($this->url('/findings/'.$row->id))->json('data.may_be_asked'), 'id');
        self::assertContains($clerk->id, $offered);
        self::assertNotContains($outsider->id, $offered);

        // Whoever may not see parties reads that it was asked, and not what was written about whom.
        $shown = $this->actingAs($clerk)->getJson($this->url('/findings/'.$row->id))->assertOk()->json('data');
        self::assertSame([null, true, 'requested'], [$shown['requests'][0]['note'], $shown['requests'][0]['withheld'], $shown['requests'][0]['state']]);
        self::assertSame([], $shown['may_be_asked']);
        self::assertStringNotContainsString('Fixture Person', self::written($shown));
        self::assertStringNotContainsString('Fixture Person', self::written(AuditLog::query()->get()->toArray()));
        self::assertSame((int) $this->home->id, AuditLog::query()->where('action', 'legal.audit.remediation_requested')->sole()->company_id);
    }

    /** It is on somebody's list and in the calendar, and in neither does it say who it is about to who may not know. */
    #[Test]
    public function the_task_leads_back_to_its_finding_and_keeps_its_words(): void
    {
        $this->offBalance('OFF/1');
        $this->look();
        $row = $this->found('entries_balance');
        [$clerk, $manager] = [$this->reader(), $this->reader([Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES])];

        foreach ([$clerk, $manager] as $place => $person) {
            $this->actingAs($this->reader(manage: true))->postJson($this->url('/findings/'.$row->id.'/remediation-requests'), [
                'note' => 'Ask Fixture Person', 'assign_to' => $person->id, 'target_on' => '2026-08-0'.($place + 1),
            ])->assertCreated();
        }

        foreach ([[$clerk, null], [$manager, 'Ask Fixture Person']] as [$person, $words]) {
            $this->actingAs($person);
            $listed = $this->getJson('/api/v1/legal/inbox')->assertOk()->json('data');
            $dated = $this->getJson('/api/v1/legal/calendar?from=2026-07-15&to=2026-08-31&kinds[]=task')->assertOk()->json('data.entries');

            self::assertSame([$words], array_map(static fn (array $item): ?string => $item['title']['en'] ?? null, $listed));
            self::assertSame(['/legal/audit/findings/'.$row->id.'?entity='.$this->entity->id], array_unique(array_column([...$listed, ...$dated], 'link')));
            self::assertCount(2, $dated);
            self::assertSame($words !== null, str_contains(self::written([$listed, $dated]), 'Fixture Person'));
        }
    }

    #[Test]
    public function an_explanation_stands_for_the_amount_it_was_written_about(): void
    {
        $this->offBalance('OFF/1');
        $this->look();
        $row = $this->found('entries_balance');
        $url = $this->url('/findings/'.$row->id.'/explanation');

        $this->actingAs($this->reader())->putJson($url, ['explanation' => 'Fixture words'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();

        $writer = $this->reader(manage: true);
        $this->actingAs($writer);
        $this->putJson($url, ['explanation' => '  '])->assertUnprocessable();
        $said = $this->putJson($url, ['explanation' => 'Agreed with Fixture Person'])->assertOk()->json('data');
        self::assertSame(['explained', 'Agreed with Fixture Person', $writer->name, true], [
            $said['state'], $said['explanation']['words'], $said['explanation']['by'], $said['explanation']['stands'],
        ]);
        self::assertSame([0, 1], [$this->check('entries_balance')['open'], $this->check('entries_balance')['explained']]);
        self::assertSame(['OFF/1'], array_column($this->getJson($this->url('/findings?state=explained'))->json('data'), 'reference'));

        // Somebody else sees that it was explained and by whom, and not the words.
        $other = $this->actingAs($this->reader())->getJson($this->url('/findings/'.$row->id))->json('data.explanation');
        self::assertSame([null, true, $writer->name], [$other['words'], $other['withheld'], $other['by']]);
        self::assertStringNotContainsString('Fixture Person', self::written(AuditLog::query()->get()->toArray()));

        // The same entry is off by another amount now, which nobody has explained.
        DB::table('accounting_entry_lines')->whereIn('accounting_entry_id', DB::table('accounting_entries')->where('name', 'OFF/1')->select('id'))->where('credit', '>', 0)->update(['credit' => '4.000']);
        $this->travel(1)->days();
        $this->look();
        $this->actingAs($writer);
        $again = $this->getJson($this->url('/findings/'.$row->id))->json('data');
        self::assertSame(['open', false, 'Agreed with Fixture Person'], [$again['state'], $again['explanation']['stands'], $again['explanation']['words']]);
        self::assertSame([1, 1], [$this->check('entries_balance')['open'], $this->check('entries_balance')['new']]);

        $this->putJson($url, ['explanation' => 'And this one too'])->assertOk();
        self::assertNull($this->deleteJson($url)->assertOk()->json('data.explanation'));
        self::assertSame(1, $this->check('entries_balance')['open']);
        self::assertSame(['legal.audit.finding_explained', 'legal.audit.finding_explained', 'legal.audit.explanation_withdrawn'],
            AuditLog::query()->where('action', 'like', 'legal.audit.%expla%')->orderBy('id')->pluck('action')->all());
    }

    #[Test]
    public function what_is_no_longer_found_is_not_explained(): void
    {
        $this->offBalance('OFF/1');
        $this->look();
        $row = $this->found('entries_balance');
        $row->forceFill(['gone_at' => now()])->save();

        $refused = $this->actingAs($this->reader(manage: true))->putJson($this->url('/findings/'.$row->id.'/explanation'), ['explanation' => 'Fixture words'])->assertUnprocessable();

        self::assertSame(['no_longer_there'], $refused->json('problems'));
        self::assertNull($row->refresh()->explained_at);
    }

    // ─── Asking now ───

    #[Test]
    public function one_check_can_be_asked_about_a_period_of_the_readers_own(): void
    {
        $this->offBalance('OLD/1', '2025-02-10');
        $this->offBalance('NEW/1', '2026-03-10');
        $this->actingAs($this->reader());

        $asked = $this->getJson($this->url('/checks/entries_balance?from=2025-01-01&to=2025-12-31'))->assertOk()->json('data');
        self::assertSame(['OLD/1'], array_column($asked['result']['evidence'], 'reference'));
        self::assertSame([['2025-01-01', '2025-12-31'], []], [[$asked['from'], $asked['to']], $asked['not_checked']]);
        self::assertSame(0, BooksAuditFinding::query()->withoutCompanyScope()->count(), 'A question is not a run and keeps nothing.');

        $this->actingAs($this->reader($this->everyPermission()));
        $silent = $this->getJson($this->url('/checks/bank_statement_agreement?from=2026-01-01&to=2026-06-30'))->assertOk()->json('data');
        self::assertNull($silent['result']);
        self::assertSame('source_not_held', $silent['not_checked'][0]['code']);

        self::assertSame(['period_is_longer_than_months:36'], $this->getJson($this->url('/checks/entries_balance?from=2020-01-01&to=2026-06-30'))->assertUnprocessable()->json('problems'));
        $this->getJson($this->url('/checks/entries_balance?from=2026-06-30&to=2026-01-01'))->assertUnprocessable();
    }

    /**
     * A currency is written to as many places as the account the books are read from writes it. The
     * other account keeps the same code to a finer one, and that changes nothing here.
     */
    #[Test]
    public function an_amount_says_to_how_many_places_its_own_account_writes_it(): void
    {
        foreach ([[$this->home, 2], [$this->other, 3]] as [$company, $places]) {
            Currency::query()->updateOrCreate(
                ['odoo_connection_id' => $company->odoo_connection_id, 'code' => 'KWD'],
                ['name' => 'KWD', 'symbol' => 'KWD', 'decimal_places' => $places, 'is_active' => true],
            );
        }

        CurrencyPrecision::flush();
        $this->offBalance('OFF/1');
        $this->look();
        $row = $this->found('entries_balance');
        $this->actingAs($this->reader([...$this->everyPermission(), Permissions::REPORTS_EXPORT]));

        $line = $this->getJson($this->url('/findings?check=entries_balance'))->assertOk()->json('data.0');
        self::assertSame(['KWD', 2], [$line['currency'], $line['currency_decimals']]);

        $whole = $this->getJson($this->url('/findings/'.$row->id))->assertOk()->json('data');
        self::assertSame(2, $whole['currency_decimals']);
        $money = array_filter($whole['evidence']['values'], static fn (array $value): bool => $value['kind'] === 'money');
        self::assertNotEmpty($money);
        self::assertSame([2], array_values(array_unique(array_column($money, 'currency_decimals'))));

        $asked = $this->getJson($this->url('/checks/entries_balance?from=2026-01-01&to=2026-06-30'))->json('data.result.evidence.0.values');
        self::assertSame([2], array_values(array_unique(array_filter(array_column($asked, 'currency_decimals')))));

        // The figures two checks set side by side are money of the same books.
        $this->books->invoice('INV/1', '2026-02-10', ['untaxed' => '40.000']);
        $table = $this->getJson($this->url('/checks/ledger_revenue_agreement?from=2026-01-01&to=2026-06-30'))->json('data.result.figures.table');
        self::assertSame(['KWD', 2], [$table['currency'], $table['currency_decimals']]);

        $made = $this->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'csv'])->assertCreated();
        $file = $this->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($made->json('data.id'))->download_token)->streamedContent();
        self::assertStringContainsString('10.00 KWD', $file);
        self::assertStringNotContainsString('10.000', $file);
    }

    // ─── Runs ───

    #[Test]
    public function a_run_is_asked_for_followed_and_stopped(): void
    {
        Queue::fake();
        $this->offBalance('OFF/1');
        $ask = ['company_id' => (int) $this->home->id, 'span' => 'recent'];
        $this->actingAs($this->reader())->postJson($this->url('/sweeps'), $ask)->assertForbidden();

        $by = $this->reader(manage: true);
        $made = $this->actingAs($by)->postJson($this->url('/sweeps'), $ask)->assertCreated()->json('data');
        self::assertSame(['open', 0, $by->name], [$made['state'], $made['checks_settled'], $made['opened_by']]);
        Queue::assertPushed(RunBooksAudit::class, static fn (RunBooksAudit $job): bool => $job->sweepId === $made['id']);

        // Asked twice, it is the same run and one line in the log.
        self::assertSame($made['id'], $this->postJson($this->url('/sweeps'), $ask)->assertCreated()->json('data.id'));
        self::assertSame(1, AuditLog::query()->where('action', 'legal.audit.books_run_opened')->count());

        app(BooksSweep::class)->advance(BooksAuditSweep::query()->withoutCompanyScope()->findOrFail($made['id']), 3);
        self::assertSame(3, $this->getJson($this->url())->json('data.running.0.checks_settled'));

        $this->postJson($this->url('/sweeps/'.$made['id'].'/stop'))->assertOk()->assertJsonPath('data.state', 'abandoned');
        $refused = $this->postJson($this->url('/sweeps/'.$made['id'].'/stop'))->assertUnprocessable()->json();
        self::assertSame(['the_run_has_ended'], $refused['problems']);
        self::assertSame(['code' => 'the_run_has_ended', 'en' => 'It had already ended.', 'ar' => 'كان قد انتهى من قبل.'], $refused['details'][0]);

        // What it never reached is not among what was looked at.
        $checks = collect($this->getJson($this->url('/sweeps/'.$made['id']))->json('data.stretches.0.checks'));
        self::assertSame($checks->count() - 3, $checks->where('state', 'not_attempted')->count());
        self::assertNull($this->getJson($this->url())->json('data.last_run'), 'A run that was stopped is not the last word on anything.');
    }

    #[Test]
    public function looking_back_starts_where_the_reader_says_or_the_day_the_entity_was_formed(): void
    {
        Queue::fake();
        $this->offBalance('OFF/1', '2024-03-10');
        $this->actingAs($this->reader(manage: true));
        $ask = ['company_id' => (int) $this->home->id, 'span' => 'history'];

        self::assertNull($this->getJson($this->url('/sweeps'))->json('meta.formed_on'));
        $made = $this->postJson($this->url('/sweeps'), $ask)->assertCreated()->json('data');
        self::assertSame(['earliest_record', '2024-03-10'], [$made['starts_at'], $made['earliest_record']]);
        self::assertSame(['one_is_already_running'], $this->postJson($this->url('/sweeps'), $ask)->assertUnprocessable()->json('problems'));
        $this->postJson($this->url('/sweeps/'.$made['id'].'/stop'))->assertOk();

        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update(['formation_date' => '2023-05-04']);
        self::assertSame('2023-05-04', $this->getJson($this->url('/sweeps'))->json('meta.formed_on'));
        $made = $this->postJson($this->url('/sweeps'), $ask)->assertCreated()->json('data');
        self::assertSame(['formation', '2023-05-04'], [$made['starts_at'], $made['from']]);

        $this->carry($made['id']);
        $stretches = $this->getJson($this->url('/sweeps/'.$made['id']))->assertOk()->json('data.stretches');
        self::assertSame([2026, 2025, 2024, 2023], array_map(static fn (array $year): int => (int) substr($year['from'], 0, 4), $stretches));
        $before = array_column($stretches[3]['checks'], null, 'check')['entries_balance'];
        self::assertSame(['not_checked', 'outside_coverage'], [$before['state'], $before['code']], 'A year from which nothing is held is not a year with nothing wrong.');
        self::assertSame($made['id'], $this->getJson($this->url())->json('data.history_run.id'));

        self::assertStringContainsString((string) BooksSweep::MAX_YEARS, $this->postJson($this->url('/sweeps'), [...$ask, 'from' => '1950-01-01'])->assertUnprocessable()->json('details.0.en'));
        $this->postJson($this->url('/sweeps'), [...$ask, 'span' => 'recent', 'from' => '2026-01-01'])->assertUnprocessable();
    }

    /** There is a run a day, so a look back over the years would soon be behind all of them. */
    #[Test]
    public function the_last_look_back_is_found_behind_the_daily_runs(): void
    {
        $this->offBalance('OFF/1', '2024-03-10');
        [$back] = app(BooksSweep::class)->openHistory((int) $this->home->id, '2026-01-01');
        app(BooksSweep::class)->abandon($back);

        $daily = $back->replicate()->fill(['span' => BooksAuditSweep::RECENT, 'state' => BooksAuditSweep::COMPLETE, 'finished_at' => now()]);
        foreach (range(1, 15) as $day) {
            $daily->replicate()->fill(['opened_at' => now()->addDays($day)])->save();
        }

        $this->actingAs($this->reader());
        self::assertNotContains((int) $back->id, array_column($this->getJson($this->url('/sweeps'))->json('data'), 'id'));
        self::assertSame([[(int) $back->id, 'abandoned']], array_map(
            static fn (array $run): array => [$run['id'], $run['state']],
            $this->getJson($this->url('/sweeps?span=history'))->assertOk()->json('data'),
        ));
        $this->getJson($this->url('/sweeps?span=yearly'))->assertUnprocessable();
    }

    /** The page the accounts are given their roles on asks for both, and a link to it would be refused. */
    #[Test]
    public function only_who_may_open_the_page_of_account_roles_is_pointed_to_it(): void
    {
        $may = fn (array $permissions): bool => $this->actingAs($this->reader([Permissions::FINANCE_VIEW, ...$permissions]))->getJson($this->url())->json('meta.may.classify');

        self::assertFalse($may([Permissions::ADMIN_MANAGE_SETTINGS]));
        self::assertFalse($may([Permissions::ADMIN_VIEW]));
        self::assertTrue($may([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_SETTINGS]));
    }

    // ─── The file ───

    #[Test]
    public function the_file_carries_every_finding_with_the_seven_things_and_leaves_an_export_row(): void
    {
        $this->offBalance('OFF/1');
        $this->books->bill('BILL/1', '2026-03-10', ['ref' => null, 'lines' => []]);
        // Nobody said whose capital this is, which the check on owners says of itself.
        $this->books->entry('CAP/1', '2026-03-10', [[$this->books->account('asset_cash', 'Fixture bank'), '1000.000', '0'], [$this->books->account('equity', 'Fixture capital'), '0', '1000.000']]);
        $sundries = $this->books->account('expense', 'Fixture sundries', '690000');

        foreach (['2026-01-10', '2026-02-10', '2026-04-10'] as $place => $date) {
            $this->books->bill('BILL/S'.$place, $date, ['untaxed' => '10.000', 'account' => $sundries]);
        }

        $this->look();
        $reader = $this->reader([...$this->everyPermission(), Permissions::REPORTS_EXPORT]);

        $made = $this->actingAs($reader)->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'csv'])->assertCreated();
        $export = ReportExport::query()->findOrFail($made->json('data.id'));
        self::assertSame(['completed', $reader->id], [$export->status, $export->user_id]);
        self::assertNotNull($export->expires_at);
        self::assertSame(48, $made->json('meta.retention_hours'));
        self::assertSame(1, AuditLog::query()->where('action', 'like', '%export%')->where('user_id', $reader->id)->count());

        $file = $this->get('/api/v1/exports/download/'.$export->download_token)->assertOk()->streamedContent();
        $check = app(BooksAudit::class)->check('entries_balance');

        foreach (['OFF/1', 'BILL/1', $check->title()['en'], $check->method()['en'], $check->remediation()['en'], '2026-03', '"2026-01 to 2026-02, 2026-04"', 'not an auditor', 'Nothing was written to Odoo'] as $needed) {
            self::assertStringContainsString($needed, str_replace('""', '"', $file));
        }

        // What was left out of a check that was made, and what could not be asked at all.
        self::assertStringContainsString('Not judged: '.app(BooksAudit::class)->check('document_totals_agreement')->title()['en'].' (1). Documents compared by their totals only.', $file);
        self::assertStringContainsString('Not checked: '.app(BooksAudit::class)->check('bank_statement_agreement')->title()['en'].'. ', $file);
        self::assertNotSame([], $this->check('owner_movements')['unjudged']);
        self::assertStringNotContainsString(app(BooksAudit::class)->check('owner_movements')->title()['en'], $file, 'Not even what it left out.');

        $listed = $this->getJson($this->url('/findings'))->json('meta.total');
        $owners = $this->getJson($this->url('/findings?check=owner_movements'))->json('meta.total');
        self::assertSame([1, $listed - 1], [$owners, $export->row_count]);
    }

    /** A page has a width, and what runs past the end of it is not in the file, whatever the file holds. */
    #[Test]
    public function a_file_for_paper_says_once_what_is_the_same_for_every_row_of_a_check(): void
    {
        $this->offBalance('OFF/1');
        $this->books->bill('BILL/1', '2026-03-20', ['ref' => null]);
        $this->offBalance('OFF/2', '2026-04-10');
        $this->books->bill('BILL/2', '2026-04-20', ['ref' => null]);
        // Between the two bills, so that the date alone would put it between their rows.
        $this->books->order('SO/1', '2026-04-01', [['ordered' => '9', 'moved' => '2.5', 'invoiced' => '0']], ['invoice_status' => 'to invoice']);
        $last = $this->look();
        $reader = $this->reader($this->everyPermission());
        $view = fn (string $locale, bool $onPaper): array => app(AuditFindingsView::class)->build(
            $reader, new BooksReading(app(BooksAudit::class), $reader, [(int) $this->home->id]), $this->home, BooksReading::OPEN, $last, $locale, $onPaper,
        );

        $sheet = $view('en', false);
        $paper = $view('en', true);
        $rows = iterator_to_array($paper['rows'], false);
        self::assertSame(
            ['company', 'severity', 'confidence', 'state', 'remediation', 'method'],
            array_values(array_diff($sheet['columns'], $paper['columns'])),
        );
        self::assertSame([count($paper['columns'])], array_values(array_unique(array_map('count', $rows))));
        self::assertCount(count($rows), iterator_to_array($sheet['rows'], false));
        self::assertStringContainsString('not invoiced: 2.5;', implode("\n", array_column($rows, array_search('evidence', $paper['columns'], true))), 'A quantity without the noughts it is kept with.');
        self::assertSame('Open findings of the checks on the books', $paper['title'], 'The state is no longer beside each row.');

        // In Arabic a printed figure is held together, and one in a spreadsheet can still be searched for.
        $months = static fn (array $made): array => array_values(array_unique(array_column(iterator_to_array($made['rows'], false), array_search('periods', $made['columns'], true))));
        self::assertContains("\u{2066}2026-03\u{2069}", $months($view('ar', true)));
        self::assertContains('2026-03', $months($view('ar', false)));
        self::assertContains('2026-03', array_column($rows, array_search('periods', $paper['columns'], true)));

        // The rows of a check stand together, and what is said about it is said once, in the same order.
        $titles = array_column($rows, array_search('check', $paper['columns'], true));
        $order = array_values(array_unique($titles));
        self::assertGreaterThan(2, count($order));
        self::assertCount(count($order), array_filter(array_keys($titles), static fn (int $at): bool => $at === 0 || $titles[$at] !== $titles[$at - 1]));
        self::assertSame($order, array_values(array_filter(array_map(
            static fn (string $note): ?string => collect($order)->first(static fn (string $title): bool => str_starts_with($note, $title.' (')),
            $paper['notes'],
        ))));
        self::assertStringContainsString($order[0].' (Should not wait, The records say so). What to do: ', implode("\n", $paper['notes']));

        foreach (['en' => $paper['notes'], 'ar' => $view('ar', true)['notes']] as $locale => $notes) {
            $said = implode("\n", $notes);

            foreach (app(BooksAudit::class)->checks() as $check) {
                $here = in_array($check->title()['en'], $order, true) ? 1 : 0;
                self::assertSame([$here, $here], [substr_count($said, $check->method()[$locale]), substr_count($said, $check->remediation()[$locale])], $check->key().' in '.$locale);
            }
        }
    }

    #[Test]
    public function the_file_leaves_out_what_needs_a_right_of_its_own_and_says_so(): void
    {
        $salaries = $this->books->account('expense', 'Fixture salaries');
        ExpenseClassification::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($salaries->id), ExpenseCategory::PAYROLL);
        $this->books->entry('PAY/9', '2026-03-10', [[$salaries, '7123.000', '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', '7123.000']], ['journal' => 'sale']);
        $capital = $this->books->account('equity', 'Fixture capital');
        AccountRoles::assign($this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($capital->id), AccountRoles::OWNER_CAPITAL);
        $this->books->entry('CAP/1', '2026-03-10', [[$this->books->account('asset_cash', 'Fixture bank'), '1000.000', '0'], [$capital, '0', '1000.000']]);
        $this->look();
        self::assertNotNull($this->found('owner_movements'));

        // Somebody who may see all of it still makes a file for people who may not.
        $this->actingAs($this->userWithEverything([(int) $this->home->id]));
        $made = $this->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'csv'])->assertCreated();
        $file = $this->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($made->json('data.id'))->download_token)->streamedContent();

        self::assertStringContainsString('PAY/9', $file);
        self::assertStringNotContainsString('7123', $file);
        self::assertStringNotContainsString(app(BooksAudit::class)->check('owner_movements')->title()['en'], $file);
        self::assertStringContainsString('right to see parties are not in this file', $file);
    }

    /** Whether two companies may be shown together is asked at every reading, and a file cannot ask. */
    #[Test]
    public function the_file_leaves_out_what_lies_between_two_companies_and_says_so(): void
    {
        $this->saleToTheSister('INV/1');
        $this->offBalance('OFF/1');
        $this->look();
        self::assertSame('INV/1', $this->found('intercompany_mirrors')?->reference);

        $file = function (User $reader): string {
            $made = $this->actingAs($reader)->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'csv'])->assertCreated();

            return $this->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($made->json('data.id'))->download_token)->streamedContent();
        };
        $said = 'between this company and another of yours is not in this file';
        $title = app(BooksAudit::class)->check('intercompany_mirrors')->title()['en'];

        $both = $file($this->reader([Permissions::FINANCE_VIEW, Permissions::REPORTS_EXPORT], [$this->home, $this->sister]));
        self::assertStringContainsString('OFF/1', $both);
        self::assertStringContainsString($said, $both);
        self::assertStringNotContainsString($title, $both);

        // And to somebody who holds one of the two it does not say that there is another.
        $one = $file($this->reader([Permissions::FINANCE_VIEW, Permissions::REPORTS_EXPORT]));
        self::assertStringContainsString('OFF/1', $one);
        self::assertStringNotContainsString($said, $one);
        self::assertStringNotContainsString($title, $one);
    }

    #[Test]
    public function a_file_is_refused_once_what_it_relied_on_is_taken_away(): void
    {
        $this->offBalance('OFF/1');
        $this->look();
        $reader = $this->reader([Permissions::FINANCE_VIEW, Permissions::REPORTS_EXPORT]);
        $this->actingAs($reader)->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'xlsx'])->assertCreated();
        $export = ReportExport::query()->latest('id')->firstOrFail();
        // One of the checks holds the books against what the legal centre has on file.
        self::assertSame([Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW], $export->filters['relies_on']);
        $url = '/api/v1/exports/download/'.$export->download_token;
        $this->get($url)->assertOk();

        // The entity no longer answers for the company, so the reader has no way to the entity.
        $link = DB::table('legal_entity_companies')->where('legal_entity_id', $this->entity->id);
        (clone $link)->update(['link_state' => 'unlinked', 'unlinked_by' => $reader->id, 'unlinked_at' => now()]);
        $this->actingAs($reader->fresh())->get($url)->assertForbidden()->assertJson(['error' => 'entity_revoked']);
        (clone $link)->update(['link_state' => 'verified']);
        $this->actingAs($reader->fresh())->get($url)->assertOk();

        // The right to read the ledger is what the rows were found with.
        $reader->permissionOverrides()->sync(Permission::query()->whereIn('key', [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT])->pluck('id')->all());
        $this->actingAs($reader->fresh(['permissionOverrides']))->get($url)->assertForbidden()->assertJson(['error' => 'not_permitted']);
    }

    #[Test]
    public function a_reader_without_the_right_to_export_gets_no_file(): void
    {
        $this->actingAs($this->reader())->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'csv'])->assertForbidden();
        self::assertSame(0, ReportExport::query()->count());
    }

    // ─── Nothing is written to the source ───

    /** Everything a person can do here, one after another, and the mirrored books are what they were. */
    #[Test]
    public function nothing_done_here_touches_the_mirrored_books(): void
    {
        $this->offBalance('OFF/1');
        $before = $this->mirrored();
        $this->actingAs($this->userWithEverything([(int) $this->home->id]));

        $sweep = $this->postJson($this->url('/sweeps'), ['company_id' => $this->home->id, 'span' => 'recent'])->assertCreated()->json('data.id');
        $this->carry($sweep);
        $finding = $this->url('/findings/'.$this->found('entries_balance')->id);
        $this->postJson($finding.'/remediation-requests', ['note' => 'Fixture words'])->assertCreated();
        $this->putJson($finding.'/explanation', ['explanation' => 'Fixture words'])->assertOk();
        $this->deleteJson($finding.'/explanation')->assertOk();
        $this->postJson($this->url('/export'), ['company_id' => $this->home->id, 'format' => 'csv'])->assertCreated();
        $this->getJson($this->url('/checks/entries_balance'))->assertOk();

        self::assertSame($before, $this->mirrored());
    }

    // ─── Helpers ───

    private function url(string $path = ''): string
    {
        return "/api/v1/legal/entities/{$this->entity->id}/books-audit{$path}";
    }

    /** @return array<string, mixed> one check on the overview, as whoever is signed in sees it */
    private function check(string $key): array
    {
        return collect($this->getJson($this->url())->assertOk()->json('data.checks'))->firstWhere('check', $key);
    }

    private function entityOf(Company $company): LegalEntity
    {
        $entity = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Fixture entity '.$company->id, 'country_code' => $company->country_code]);
        $this->join($entity, $company);

        return $entity;
    }

    private function join(LegalEntity $entity, Company $company, string $state = 'verified'): void
    {
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $state,
            ...($state === 'verified' ? ['verified_by' => $this->userWith([])->id, 'verified_at' => now()] : []),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<Company>|null  $companies
     */
    private function reader(array $permissions = [Permissions::FINANCE_VIEW], ?array $companies = null, bool $manage = false): User
    {
        return $this->userWith(
            array_values(array_unique([Permissions::LEGAL_VIEW, ...$permissions, ...($manage ? [Permissions::LEGAL_MANAGE_OBLIGATIONS] : [])])),
            array_map(static fn (Company $company): int => (int) $company->id, $companies ?? [$this->home]),
        );
    }

    /** A run over the last months, carried to its end. */
    private function look(?Company $company = null): BooksAuditSweep
    {
        $sweep = app(BooksSweep::class)->openRecent((int) ($company ?? $this->home)->id);
        $this->carry((int) $sweep->id);

        return $sweep->refresh();
    }

    private function carry(int $sweep): void
    {
        $this->app->call([new RunBooksAudit($sweep), 'handle']);
    }

    private function found(string $check, ?Company $company = null): ?BooksAuditFinding
    {
        return BooksAuditFinding::query()->withoutCompanyScope()
            ->where('company_id', ($company ?? $this->home)->id)->where('check_key', $check)->orderBy('id')->first();
    }

    /** A sale to a company whose books are of the same entity, which has not booked it. */
    private function saleToTheSister(string $name): void
    {
        $this->home->forceFill(['vat' => 'KW-500'])->save();
        $this->sister->forceFill(['vat' => 'AE-700'])->save();
        $this->ofOneEntity($this->entity, $this->sister);
        (new MirroredBooks($this->sister, 50000))->readEverything()->partner('Fixture Home', ['vat' => 'KW-500']);
        $this->books->invoice($name, '2026-03-10', ['partner' => $this->books->partner('Fixture Sister', ['vat' => 'AE-700'])]);
    }

    private function offBalance(string $name, string $on = '2026-03-10', ?MirroredBooks $books = null): void
    {
        $books ??= $this->books;
        $books->entry($name, $on, [
            [$books->account('asset_cash', 'Fixture bank'), '10.000', '0'],
            [$books->account('liability_current', 'Fixture accrual'), '0', '9.000'],
        ]);
    }

    /** @return array<string, string> a digest of every table that mirrors the source */
    private function mirrored(): array
    {
        $digests = [];

        foreach (['accounting_entries', 'accounting_entry_lines', 'accounting_accounts', 'invoices', 'invoice_items', 'invoice_taxes', 'payments', 'partners', 'companies'] as $table) {
            $digests[$table] = md5((string) DB::table($table)->orderBy('id')->get()->toJson());
        }

        return $digests;
    }
}
