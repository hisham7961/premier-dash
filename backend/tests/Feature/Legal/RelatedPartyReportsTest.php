<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Support\Figures;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalEntityCompany;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * What was done with related parties, and how it was priced: who is there and who is not, what a
 * reader of one side is told of the other, and that nothing in the books is touched by either.
 */
final class RelatedPartyReportsTest extends TestCase
{
    use HoldsAgreements;
    use RefreshDatabase;

    private const ARGUMENT = [
        'method' => 'cost_plus', 'method_reason' => 'The other side adds nothing of its own', 'tested_party' => 'theirs',
        'benchmark_source' => 'An invented study of invented companies.', 'range_unit' => 'percent', 'range_low' => '4', 'range_high' => '8.5',
        'tested_result' => '6', 'conclusion' => 'The margin is inside the range.',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('premier.exports.disk'));
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->startWithAgreements();
    }

    /** The name and the country are the same, and that says nothing about who owns whom. */
    #[Test]
    public function a_counterparty_nobody_declared_is_not_in_the_report(): void
    {
        $declared = $this->sale('1000');
        $lookalike = $this->document($this->party('AE', 'Sister as a contact'), '2026-11-10', more: ['amount_total' => '777']);

        $rows = $this->report(LegalReports::RELATED_PARTY)['rows'];

        self::assertSame([[
            'company' => $this->company->displayName(), 'party' => 'Synthetic Sister', 'party_ar' => 'Synthetic Sister',
            'basis' => 'Common ownership', 'basis_ar' => 'ملكية مشتركة', 'kind' => 'Sold', 'kind_ar' => 'بيع', 'date' => '2026-11-10',
            'document' => $this->numberOf($declared), 'document_ar' => $this->numberOf($declared), 'amount' => '1000.000', 'currency' => 'KWD',
            'level' => 'account', 'source' => ['type' => 'invoice', 'id' => $declared],
        ]], self::dealings($rows));
        self::assertStringNotContainsString($this->numberOf($lookalike), (string) json_encode($rows));
        self::assertFigureNowhere('777', $rows);
    }

    #[Test]
    public function a_party_is_related_from_the_day_that_was_declared_and_not_before(): void
    {
        DB::table('related_parties')->where('id', $this->party)->update(['effective_from' => '2026-11-05']);
        $this->sale('100', '2026-11-04');
        $on = $this->sale('200', '2026-11-05');
        $this->sale('400', '2026-12-01');
        $this->sale('800', more: ['state' => 'draft']);
        $this->sale('1600', more: ['state' => 'cancel']);

        $rows = $this->report(LegalReports::RELATED_PARTY)['rows'];

        self::assertSame([$this->numberOf($on)], array_column(self::dealings($rows), 'document'));
        self::assertSame([['Total sold', '200.000', 'KWD']], self::totals($rows));
    }

    #[Test]
    public function each_kind_is_added_up_by_itself_and_so_is_each_currency(): void
    {
        $this->sale('1000');
        $this->document($this->sisterAtOurs, '2026-11-12', 'out_refund', ['amount_total' => '150', 'currency_code' => 'KWD']);
        $this->sale('70', more: ['currency_code' => 'USD']);
        $this->document($this->sisterAtOurs, '2026-11-13', 'in_invoice', ['amount_total' => '40', 'currency_code' => 'KWD']);
        $this->payment($this->sisterAtOurs, '600');
        $this->payment($this->sisterAtOurs, '25', 'outbound');

        $rows = $this->report(LegalReports::RELATED_PARTY)['rows'];

        self::assertSame([
            ['Sold', '1000.000'], ['Credit note given', '-150.000'], ['Total sold', '850.000'], ['Sold', '70.00'], ['Total sold', '70.00'],
            ['Bought', '40.000'], ['Total bought', '40.000'], ['Received', '600.000'], ['Total received', '600.000'], ['Paid', '25.000'], ['Total paid', '25.000'],
        ], array_map(static fn (array $row): array => [$row['level'] === 'total' ? $row['document'] : $row['kind'], $row['amount']], $rows));
        self::assertSame(['KWD', 'USD', 'KWD', 'KWD', 'KWD'], array_column(self::totals($rows), 2));
    }

    /** Two parties whose names are withheld are still two, and neither's dealings are read as the other's. */
    #[Test]
    public function the_dealings_of_each_party_stand_together(): void
    {
        $other = $this->party('SA', 'Another contact');
        $entry = (int) $this->declareParty($this->entity, $other, 'Another synthetic party', ['basis' => 'control']);
        $this->document($other, '2026-11-02', more: ['amount_total' => '5', 'currency_code' => 'KWD']);
        $this->sale('1000');
        $this->document($other, '2026-11-20', more: ['amount_total' => '7', 'currency_code' => 'KWD']);

        $said = static fn (array $rows): array => array_map(static fn (array $row): array => [$row['party'], $row['amount']], $rows);

        self::assertSame([
            ['Another synthetic party', '5.000'], ['Another synthetic party', '7.000'], ['Another synthetic party', '12.000'],
            ['Synthetic Sister', '1000.000'], ['Synthetic Sister', '1000.000'],
        ], $said($this->report(LegalReports::RELATED_PARTY)['rows']));
        self::assertSame([
            [self::withheld($entry), '5.000'], [self::withheld($entry), '7.000'], [self::withheld($entry), '12.000'],
            [self::withheld($this->party), '1000.000'], [self::withheld($this->party), '1000.000'],
        ], $said($this->report(LegalReports::RELATED_PARTY, $this->reader([$this->company], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]))['rows']));
    }

    #[Test]
    public function a_reader_of_one_side_is_told_nothing_of_the_other(): void
    {
        $ours = $this->sale('1000');
        $theirs = $this->purchase('1000');
        $reader = $this->reader([$this->company]);

        $rows = $this->report(LegalReports::RELATED_PARTY, $reader)['rows'];

        self::assertSame([[$this->numberOf($ours), self::withheld($this->party), "الاسم محجوب (القيد {$this->party} في السجل)", null]], array_map(
            static fn (array $row): array => [$row['document'], $row['party'], $row['party_ar'], $row['source'] ?? null], self::dealings($rows),
        ));

        foreach ([$this->numberOf($theirs), $this->sister->name, 'Sister as a contact', $this->otherCompany->displayName()] as $fact) {
            self::assertStringNotContainsString((string) $fact, (string) json_encode($rows));
        }

        // And from the other side, theirs and not ours.
        $rows = $this->report(LegalReports::RELATED_PARTY, $this->reader([$this->otherCompany]), $this->otherCompany)['rows'];
        self::assertSame([$this->numberOf($theirs)], array_column(self::dealings($rows), 'document'));
        self::assertStringNotContainsString((string) $this->entity->name, (string) json_encode($rows));
    }

    #[Test]
    public function a_name_costs_its_own_permission_in_both_reports(): void
    {
        $this->sale('1000');
        $reader = $this->reader([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);

        self::assertSame([self::withheld($this->party)], array_column(self::dealings($this->report(LegalReports::RELATED_PARTY, $reader)['rows']), 'party'));
        self::assertContains('Sold to a related party whose name is withheld', array_column($this->report(LegalReports::TRANSFER_PRICING, $reader)['rows'], 'line'));
        self::assertContains('Sold to Synthetic Sister', array_column($this->report(LegalReports::TRANSFER_PRICING)['rows'], 'line'));
    }

    /** @return iterable<string, array{string}> */
    public static function either(): iterable
    {
        yield 'what was done' => [LegalReports::RELATED_PARTY];
        yield 'how it was priced' => [LegalReports::TRANSFER_PRICING];
    }

    #[Test]
    #[DataProvider('either')]
    public function both_need_the_books_and_the_legal_record(string $report): void
    {
        foreach ([Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW] as $needed) {
            $this->centre($this->reader([$this->company], [$needed]), 'GET', $this->path($report))->assertNotFound();
        }
    }

    /** Nobody on the register is a gap in the register, and never a finding. */
    #[Test]
    #[DataProvider('either')]
    public function a_register_nobody_filled_in_is_not_an_empty_list(string $report): void
    {
        $this->sale('1000');
        DB::table('related_parties')->delete();

        $answer = $this->answer($report);

        self::assertFalse($answer['meta']['available']);
        self::assertSame([], $answer['data']['rows']);
        self::assertStringContainsString('That does not mean there were none', $answer['meta']['unavailable_reason']);
        self::assertStringContainsString('هذا لا يعني عدم وجود أطراف ذات علاقة', $answer['meta']['unavailable_reason_ar']);
    }

    #[Test]
    public function books_nobody_has_read_are_not_books_with_nothing_in_them(): void
    {
        $answer = $this->answer(LegalReports::RELATED_PARTY);

        self::assertFalse($answer['meta']['available']);
        self::assertStringContainsString('never been read from Odoo', $answer['meta']['unavailable_reason']);
    }

    #[Test]
    public function what_the_list_cannot_cover_is_said_in_it(): void
    {
        $this->sale('1000');
        $this->declareParty($this->entity, null, 'Synthetic Holding', ['basis' => 'control']);
        $this->declareParty($this->entity, $this->party('AE', 'An idle contact'), 'Synthetic Idle');
        LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', $this->otherCompany->id)
            ->update(['link_state' => LegalEntityCompany::PROPOSED, 'verified_by' => null, 'verified_at' => null]);

        $said = array_values(array_filter($this->report(LegalReports::RELATED_PARTY, companies: 'all')['rows'], static fn (array $row): bool => ($row['level'] ?? null) === 'memo'));

        self::assertSame(['Synthetic Holding', 'Control'], [$said[0]['party'], $said[0]['basis']]);
        self::assertStringContainsString('No contact is chosen for this party', $said[0]['note']);
        self::assertSame([$this->company->displayName(), 'Nothing was posted in this period with one of the declared related parties.'], [$said[1]['company'], $said[1]['note']]);
        self::assertSame('لم يُرحَّل شيء في هذه الفترة مع طرف واحد من الأطراف ذات العلاقة المعلنة.', $said[1]['note_ar']);
        self::assertArrayNotHasKey('party', $said[1]);
        self::assertSame($this->otherCompany->displayName(), $said[2]['company']);
        self::assertNotSame('', $said[2]['note_ar']);
        self::assertCount(3, $said);
    }

    #[Test]
    public function a_pricing_file_brings_its_method_its_evidence_and_its_reviewers_note(): void
    {
        $this->askingRule();
        $listed = $this->sale('1000');
        $this->document($this->sisterAtOurs, '2026-11-12', 'out_refund', ['amount_total' => '150', 'currency_code' => 'KWD']);
        $paper = $this->draft(['benchmark_document_id' => $this->paperOf($this->entity, 'A synthetic study')]);
        $this->approve($paper, 'Compare the second quarter as well next time.');
        // Posted after the file was approved, so the file does not explain its price.
        $this->sale('60', '2026-11-20');

        $rows = $this->report(LegalReports::TRANSFER_PRICING)['rows'];
        $file = $rows[0];

        self::assertSame([
            'heading', 'Goods with Synthetic Sister', 'سلع مع Synthetic Sister', 'Cost plus. The other side adds nothing of its own.',
            'An invented study of invented companies. Document: A synthetic study.',
            'The margin is inside the range. Result tested: 6%. Range found: 4% to 8.5%.', 'Compare the second quarter as well next time.',
            '/legal/cross-border/transfer-pricing/'.$paper.'?entity='.$this->entity->id,
        ], [
            $file['level'], $file['line'], $file['line_ar'], $file['method'], $file['evidence'], $file['conclusion'], $file['review'], $file['source']['page'],
        ]);
        self::assertStringContainsString('Version 1, approved by '.$this->another->name.' on 22 December 2026.', $file['note']);
        self::assertStringContainsString('The books have changed since it was drawn up.', $file['note']);
        self::assertStringContainsString('المستند: مستند موقَّع', $file['evidence_ar']);

        self::assertSame(['type' => 'invoice', 'id' => $listed], $rows[1]['source']);
        self::assertSame([
            [$this->numberOf($listed), '1000.000'], ['Total sold', '850.000'], ['No transfer pricing file covers these', null], ['Sold to Synthetic Sister', '60.000'],
        ], array_values(array_map(
            static fn (array $row): array => [$row['line'], $row['amount'] ?? null],
            array_filter(array_slice($rows, 1), static fn (array $row): bool => ($row['note'] ?? null) !== 'Credit note given'),
        )));
        self::assertSame('One document', end($rows)['note']);
    }

    /** An approved file stands until the next version of it is approved too. */
    #[Test]
    public function a_later_draft_does_not_take_the_place_of_an_approved_file(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $this->approve($this->draft());
        $this->sale('60', '2026-11-20');
        $next = $this->draft();

        $said = fn (): array => array_values(array_column(array_filter($this->report(LegalReports::TRANSFER_PRICING)['rows'], static fn (array $row): bool => isset($row['method'])), 'note'));
        self::assertCount(1, $said());
        self::assertStringStartsWith('Version 1, approved', $said()[0]);

        $this->approve($next);
        self::assertCount(1, $said());
        self::assertStringStartsWith('Version 2, approved', $said()[0]);
    }

    #[Test]
    public function an_agreement_stands_under_the_entity_and_its_estimates_cost_their_own_permission(): void
    {
        $loan = $this->agree('loan', ['title' => 'A synthetic loan']);
        $fee = $this->agree('management_fee', ['title' => 'A synthetic fee']);
        $this->ask($this->both, 'POST', $this->papers(), [
            'intercompany_arrangement_id' => $loan, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', ...self::ARGUMENT,
        ])->assertCreated();

        $rows = $this->report(LegalReports::TRANSFER_PRICING, from: '2026-01-01', to: '2026-12-31')['rows'];

        // Nothing was ever read of these books, which is said of them and does not hide the agreements.
        $unread = array_shift($rows);
        self::assertSame(['memo', $this->company->displayName()], [$unread['level'], $unread['company']]);
        self::assertStringContainsString('never been read from Odoo', $unread['line']);

        self::assertSame([(string) $this->entity->name], array_values(array_unique(array_column($rows, 'company'))));
        self::assertSame([
            ['Loan with Synthetic Sister', null], ['Drawn', '100000.000'], ['Total drawn', '100000.000'], ['Interest worked out, the year 2026', '5000.000'],
            ['No transfer pricing file covers these', null], ['Management fee with Synthetic Sister', null],
        ], array_map(static fn (array $row): array => [$row['line'], $row['amount'] ?? null], $rows));
        self::assertStringContainsString('Agreement: A synthetic loan', $rows[0]['evidence']);
        self::assertSame('Agreement: A synthetic fee', end($rows)['note']);
        self::assertGreaterThan(0, $fee);

        // Recorded figures are the books'. One worked out here is an estimate, and says that it is withheld.
        $reader = $this->reader([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $rows = $this->report(LegalReports::TRANSFER_PRICING, $reader, from: '2026-01-01', to: '2026-12-31')['rows'];
        self::assertSame(['100000.000', null, 'Your permissions do not include figures worked out here.'], [$rows[2]['amount'], $rows[4]['amount'], $rows[4]['note']]);

        // What an agreement is called often names the other side, and goes with that name.
        $nameless = $this->reader([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);

        foreach ([$nameless, $this->reader([$this->company])] as $reader) {
            $rows = $this->report(LegalReports::TRANSFER_PRICING, $reader, from: '2026-01-01', to: '2026-12-31')['rows'];
            self::assertSame('100000.000', $rows[2]['amount'], 'the agreement itself is there');
            self::assertStringNotContainsString('A synthetic', (string) json_encode($rows));
        }
    }

    /** A file drawn up on the whole entity says how much of it this reader is not shown. */
    #[Test]
    public function transactions_of_a_company_the_reader_does_not_hold_are_counted_and_not_shown(): void
    {
        $third = $this->otherCompany->replicate();
        $third->forceFill(['odoo_id' => 77, 'name' => 'Third synthetic company'])->saveQuietly();
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $third->id, 'odoo_connection_id' => $third->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->both->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);
        $this->sale('1000');
        $hidden = $this->document($this->sisterAtOurs, '2026-11-11', more: ['amount_total' => '333', 'currency_code' => 'KWD'], of: $third);
        $this->draft();

        $rows = $this->report(LegalReports::TRANSFER_PRICING)['rows'];

        self::assertStringContainsString('1 transactions of companies you cannot open are left out.', $rows[0]['note']);
        self::assertStringNotContainsString($this->numberOf($hidden), (string) json_encode($rows));
        self::assertSame(['Total sold', '1000.000'], [$rows[2]['line'], $rows[2]['amount']]);
    }

    /** Neither report writes to the books, on the screen or into a file. */
    #[Test]
    public function the_books_are_the_same_after_as_before(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $this->purchase('1000');
        $this->payment($this->sisterAtOurs, '600');
        $this->approve($this->draft());
        $before = $this->books();

        foreach (self::either() as [$report]) {
            $this->report($report, companies: 'all');
            $this->fileOf($report);
        }

        self::assertSame($before, $this->books());
    }

    #[Test]
    public function the_file_carries_the_method_the_evidence_and_the_reviewers_note_as_columns(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $this->approve($this->draft(), 'Seen.');

        $written = $this->opened($this->fileOf(LegalReports::TRANSFER_PRICING));

        self::assertSame(['Company', 'Line', 'Transaction', 'Date', 'Amount', 'Currency', 'Method', 'Evidence', 'Conclusion', "Reviewer's note", 'Note'], $written['headers']);
        self::assertSame(
            ['Cost plus. The other side adds nothing of its own.', 'An invented study of invented companies.', 'Seen.'],
            [$written['rows'][0]['Method'], $written['rows'][0]['Evidence'], $written['rows'][0]["Reviewer's note"]],
        );
        self::assertStringContainsString('no figure in the books is changed', implode(' ', $written['about']));

        $listed = $this->opened($this->fileOf(LegalReports::RELATED_PARTY));
        self::assertSame(['Company', 'Related party', 'Why they are related', 'Transaction', 'Date', 'Document', 'Amount', 'Currency', 'Note'], $listed['headers']);
        // Every line names its party, a total like the rest.
        self::assertSame([['Synthetic Sister', 'Sold', '2026-11-10', '1000.000'], ['Synthetic Sister', 'Sold', '', '1000.000']], array_map(
            static fn (array $row): array => [$row['Related party'], $row['Transaction'], $row['Date'], $row['Amount']], $listed['rows'],
        ));
    }

    /** In an Arabic answer the platform speaks Arabic beside a name, and an argument, typed in English. */
    #[Test]
    public function each_sentence_keeps_its_own_direction_on_the_page_and_leaves_no_mark_in_a_file(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $this->draft();

        $file = $this->answer(LegalReports::TRANSFER_PRICING)['data']['rows'][0];

        self::assertSame("سلع مع \u{2068}Synthetic Sister\u{2069}", $file['line_ar']);
        self::assertStringStartsWith("\u{2068}The margin is inside the range.\u{2069} \u{2068}النتيجة المختبَرة: \u{2066}6%\u{2069}.\u{2069}", $file['conclusion_ar']);

        foreach (['csv', 'json', 'xml'] as $format) {
            $written = (string) $this->fileOf(LegalReports::TRANSFER_PRICING, format: $format)->file()?->contents();
            self::assertStringContainsString('Goods with Synthetic Sister', $written);
            self::assertDoesNotMatchRegularExpression('/[\x{2066}-\x{2069}]/u', $written, $format);
        }
    }

    /** A file is asked for again each time it is opened, and the names in it are what it rests on. */
    #[Test]
    public function a_file_that_names_parties_is_closed_to_somebody_who_may_no_longer_be_told(): void
    {
        $this->sale('1000');
        $named = $this->reader([$this->company, $this->otherCompany]);
        $nameless = $this->reader([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $withNames = $this->fileOf(LegalReports::RELATED_PARTY, $named);
        $without = $this->fileOf(LegalReports::RELATED_PARTY, $nameless);

        self::assertSame([(int) $this->entity->id], $withNames->legalEntityIds());
        $this->open($withNames, $named)->assertOk();
        $this->open($without, $nameless)->assertOk();

        $named->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)->value('id'));
        $this->open($withNames, $named->fresh())->assertForbidden();
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>  $without
     */
    private function reader(array $companies, array $without = []): User
    {
        return $this->userWith(array_values(array_diff([
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED, Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ], $without)), array_map(static fn (Company $company): int => (int) $company->id, $companies));
    }

    /** The report centre stands beside the legal pages, and is asked as somebody just the same. */
    private function centre(User $as, string $method, string $path, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as, 'sanctum')->json($method, '/api/v1/'.$path, $body);
    }

    private function path(string $report, string $from = '2026-11-01', string $to = '2026-11-30', string|int|null $companies = null): string
    {
        return "reports/{$report}?range=custom&start={$from}&end={$to}&per_page=100&locale=en&companies=".($companies ?? $this->company->id);
    }

    /** @return array{data: array<string, mixed>, meta: array<string, mixed>} */
    private function answer(string $report, ?User $as = null, string|int|null $companies = null, string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return $this->centre($as ?? $this->reader([$this->company, $this->otherCompany]), 'GET', $this->path($report, $from, $to, $companies))->assertOk()->json();
    }

    /**
     * The answer in the words it is read in, without what keeps them in order on a page.
     *
     * @return array{rows: list<array<string, mixed>>}
     */
    private function report(string $report, ?User $as = null, ?Company $of = null, string $from = '2026-11-01', string $to = '2026-11-30', ?string $companies = null): array
    {
        $data = $this->answer($report, $as, $companies ?? $of?->id, $from, $to)['data'];
        array_walk_recursive($data, static function (mixed &$cell): void {
            $cell = is_string($cell) ? Figures::plain($cell) : $cell;
        });

        return $data;
    }

    private function fileOf(string $report, ?User $as = null, string $format = 'csv'): ReportExport
    {
        $this->centre($as ?? $this->reader([$this->company, $this->otherCompany]), 'POST', 'exports', [
            'report' => $report, 'format' => $format, 'mode' => 'sync', 'from' => '2026-11-01', 'to' => '2026-11-30', 'companies' => [$this->company->id], 'locale' => 'en',
        ])->assertCreated();

        return ReportExport::query()->latest('id')->firstOrFail();
    }

    private function open(ReportExport $file, User $by): TestResponse
    {
        return $this->centre($by, 'GET', 'exports/download/'.$file->download_token);
    }

    /** @return array{about: list<string>, headers: list<string>, rows: list<array<string, string>>} */
    private function opened(ReportExport $file): array
    {
        $lines = array_map(
            static fn (string $line): array => str_getcsv($line, escape: ''),
            explode("\n", trim((string) $file->file()?->contents(), "\u{FEFF}\n")),
        );
        $at = (int) array_key_first(array_filter($lines, static fn (array $line): bool => $line[0] === 'Company'));

        return [
            'about' => array_map(static fn (array $line): string => (string) $line[0], array_slice($lines, 0, $at)),
            'headers' => $lines[$at],
            'rows' => array_map(static fn (array $line): array => array_combine($lines[$at], $line), array_slice($lines, $at + 1)),
        ];
    }

    /** @param  list<array<string, mixed>>  $rows @return list<array<string, mixed>> */
    private static function dealings(array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $row): bool => ($row['level'] ?? null) === 'account'));
    }

    /** @param  list<array<string, mixed>>  $rows @return list<array{string, string, string}> */
    private static function totals(array $rows): array
    {
        return array_values(array_map(
            static fn (array $row): array => [$row['document'], $row['amount'], $row['currency']],
            array_filter($rows, static fn (array $row): bool => ($row['level'] ?? null) === 'total'),
        ));
    }

    private static function withheld(int $entry): string
    {
        return "Name withheld (entry {$entry} on the register)";
    }

    private function askingRule(): void
    {
        $this->treatmentRule($this->here, 'transfer_pricing', 'documentation_required', ['topic' => 'corporate_tax'], 'A master file');
    }

    private function papers(string $path = ''): string
    {
        return "entities/{$this->entity->id}/transfer-pricing".($path === '' ? '' : '/'.$path);
    }

    /** @param  array<string, mixed>  $more */
    private function draft(array $more = []): int
    {
        return (int) $this->ask($this->both, 'POST', $this->papers(), [
            'related_party_id' => $this->party, 'category' => 'goods', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', ...self::ARGUMENT, ...$more,
        ])->assertCreated()->json('data.id');
    }

    /** On the word of somebody who wrote none of it. */
    private function approve(int $paper, ?string $note = null): void
    {
        $id = (int) $this->ask($this->both, 'POST', $this->papers("{$paper}/approval-request"))->assertStatus(202)->json('data.approval_id');
        [, $problems] = app(ApprovalGate::class)->approve(
            $id, $this->another, (string) Approval::query()->withoutGlobalScopes()->findOrFail($id)->payload_digest, $note, 'a qualified reviewer',
        );
        self::assertSame([], $problems);
        $this->ask($this->both, 'POST', $this->papers("{$paper}/approval"), ['approval_id' => $id])->assertOk();
    }
}
