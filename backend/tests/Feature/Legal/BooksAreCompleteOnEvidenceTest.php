<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Quality\Checks\OwnBooksCompleteness;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityScope;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalBookGap;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * How far the books a company keeps here are known to be complete: on what its business is expected to
 * leave in them and on papers, and never on how many entries there are.
 */
final class BooksAreCompleteOnEvidenceTest extends TestCase
{
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private LegalEntity $entity;

    private LegalEntity $second;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        $this->seedPermissions();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting', 'formation_date' => '2026-03-01']);
        $this->second = $this->entityOf(null, ['name' => 'Example Components', 'formation_date' => '2026-03-01']);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, ...self::KEEPS_OWN_BOOKS], $this->entity, $this->second);
    }

    /** One invoice in a year is all there was, where the papers say so. */
    #[Test]
    public function a_business_with_one_sale_a_year_has_complete_books_with_one_entry(): void
    {
        $this->sold('2026-03-04', '1200.00');
        $this->assertSame(['unverified', ['nothing_expected', 'no_balance_shown']], $this->stands('2026-03'));

        $reviewer = $this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity);
        $this->callAs($reviewer, 'POST', self::bookAt($this->entity, 'expectations'), ['kind' => 'entry', 'name' => 'Fees', 'every_months' => 12, 'from' => '2026-03'])->assertCreated();
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1200.00', 'AED');
        $this->assertSame(['reconciled', []], $this->stands('2026-03'));

        // Agreeing with the papers is not yet somebody's yes, and what is left of the month says so.
        $march = $this->over('2026-03');
        $this->assertSame([Metric::ESTIMATED, '1200.00'], [$march->state, $march->decimal()]);
        $this->saidToBeComplete($this->entity, '2026-03');
        $this->assertSame(['approved', []], $this->stands('2026-03'));
        $march = $this->over('2026-03');
        $this->assertSame([Metric::OK, '1200.00'], [$march->state, $march->decimal()]);

        // A month nothing happened in is complete with no entry at all, once a paper shows the same balance.
        $this->assertSame(['no_data', ['nothing_known']], $this->stands('2026-04'));
        $this->counted($this->write('quiet-months', ['from' => '2026-04', 'evidence_document_id' => $this->paperOf($this->entity, 'bank_document', 'Statement of April')->id]), $this->clerk);
        $this->assertSame(['partial', ['expected_missing', 'no_balance_shown']], $this->stands('2026-04'));
        $this->agreesWithItsPapers($this->entity, '2026-04', 'Bank', '1200.00', 'AED');
        $this->saidToBeComplete($this->entity, '2026-04');
        $this->assertSame(['approved', []], $this->stands('2026-04'));
    }

    #[Test]
    public function a_month_of_a_hundred_entries_is_not_complete_for_being_many(): void
    {
        $this->factOn($this->entity, 'accounting_source', ['label' => 'Example ledger', 'kind' => 'import']);
        $lines = "Date,Reference,Account code,Account name,Account type,Description,Debit,Credit,Currency\n";

        for ($at = 1; $at <= 100; $at++) {
            $lines .= "2026-03-05,R{$at},1100,Bank,asset,Sale {$at},10,,AED\n2026-03-05,R{$at},4000,Fees,income,Sale {$at},,10,AED\n";
        }

        $this->counted($this->actingAs($this->clerk)->post($this->entityUrl($this->entity, 'books'), ['file' => UploadedFile::fake()->createWithContent('books.csv', $lines)], ['Accept' => 'application/json']), $this->clerk);

        $this->assertSame(['unverified', ['nothing_expected', 'no_balance_shown', 'without_paper']], $this->stands('2026-03'));
        $profit = $this->over('2026-03');
        $this->assertSame(Metric::ESTIMATED, $profit->state);
        $this->assertStringContainsString('there may be more', (string) $profit->basis);
        $this->assertNotSame('', (string) $profit->basisAr);
        // And the statement of it says the same on itself.
        $statement = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books/statements/'.FinancialStatements::PROFIT_AND_LOSS, 'from=2026-03-01&to=2026-03-31'))->assertOk()->json('data');
        $this->assertContains('Not verified', array_column($statement['rows'], 'line'));

        // Nobody can put it forward before that is answered.
        $this->callAs($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), 'POST', self::bookAt($this->entity, 'completeness/2026-03/put-forward'))
            ->assertUnprocessable()->assertJsonPath('problems', ['not_all_there:month']);
    }

    /** 1,200 came in and 150 went out, so a statement that shows 1,000 is 50 short of the books. */
    #[Test]
    public function an_account_that_does_not_hold_what_its_paper_says_leaves_the_month_a_part(): void
    {
        $this->sold('2026-03-04', '1200.00');
        $this->paid('2026-03-20', '150.00');
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1000.00', 'AED');

        $this->assertSame(['partial', ['balance_differs']], $this->stands('2026-03'));
        $month = $this->callAs($this->clerk, 'GET', self::bookAt($this->entity, 'completeness/2026-03'))->assertOk()->json('data');
        $this->assertSame([false, '50.0000'], [$month['balances'][0]['agrees'], $month['balances'][0]['off_by']]);
        // Something is known to be missing, so there is no profit to state and no nought in its place.
        $profit = $this->over('2026-03');
        $this->assertSame([Metric::UNAVAILABLE, Unavailable::DATA_NOT_AVAILABLE], [$profit->state, $profit->reason]);
        $this->assertNull($profit->decimal());

        // The bill that was missing turns up. It counts once it is approved, and then the paper agrees.
        $bill = $this->write('entries', self::entry('2026-03-28', '50.00', 'Rent', 'expense', 'Bank', 'asset') + $this->onPaper() + ['hand_in' => true])->assertCreated();
        $this->assertSame(['partial', ['balance_differs', 'records_waiting']], $this->stands('2026-03'));
        $this->pass($this->entity, (int) $bill->json('data.id'));
        $this->assertSame(['reconciled', []], $this->stands('2026-03'));
        $this->assertSame('1000.00', $this->over('2026-03')->decimal());
    }

    /** What an account held is measured from the paper before, so an April statement speaks for April alone. */
    #[Test]
    public function a_balance_is_compared_with_the_one_before_it(): void
    {
        $this->sold('2026-03-04', '1200.00');
        $this->sold('2026-04-04', '300.00');
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1200.00', 'AED');
        $this->agreesWithItsPapers($this->entity, '2026-04', 'Bank', '1500.00', 'AED');
        $this->assertSame([['reconciled', []], ['reconciled', []]], [$this->stands('2026-03'), $this->stands('2026-04')]);

        // The same account of another company says nothing here.
        $this->assertSame('no_data', $this->callAs($this->bookPerson(Permissions::BOOKS_REVIEW, $this->second), 'GET', self::bookAt($this->second, 'completeness/2026-03'))->json('data.state'));
    }

    #[Test]
    public function a_yes_holds_for_what_the_month_rested_on_and_for_nothing_after_it(): void
    {
        $this->sold('2026-03-04', '1200.00');
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1200.00', 'AED');
        $reviewer = $this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity);
        $approver = $this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity);
        $approve = self::bookAt($this->entity, 'completeness/2026-03/approve');

        $this->callAs($reviewer, 'POST', self::bookAt($this->entity, 'completeness/2026-03/put-forward'))->assertOk();
        // Who may answer hears of it, and whoever asked does not.
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_APPROVAL_PENDING)->assertSuccessful();
        $this->assertSame([1, 0], array_map(static fn (User $one): int => Notification::query()->where('user_id', $one->id)->count(), [$approver, $reviewer]));
        // Whoever wrote the entries does not say that they are all, whatever they hold, and neither does whoever asked.
        $everything = $this->granted([Permissions::LEGAL_VIEW, Permissions::BOOKS_REVIEW, Permissions::BOOKS_APPROVE], $this->entity);
        DB::table('legal_accounting_imports')->update(['prepared_by' => $everything->id]);
        $digest = $this->callAs($everything, 'GET', self::bookAt($this->entity, 'completeness/2026-03'))->json('data.digest');
        $this->callAs($everything, 'POST', $approve, ['seen_digest' => $digest])->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it:month']);
        $this->callAs($reviewer, 'POST', $approve, ['seen_digest' => $digest])->assertForbidden();
        $this->callAs($approver, 'POST', $approve, ['seen_digest' => str_repeat('0', 64)])->assertUnprocessable()->assertJsonPath('problems', ['digest_mismatch:month']);
        $this->callAs($approver, 'POST', $approve, ['seen_digest' => $digest])->assertOk()->assertJsonPath('data.approved_by', $approver->name);

        // A sale that turns up later takes it back by itself.
        $this->sold('2026-03-30', '80.00');
        $month = $this->callAs($this->clerk, 'GET', self::bookAt($this->entity, 'completeness/2026-03'))->json('data');
        $this->assertSame(['partial', true], [$month['state'], $month['word_is_over']]);
        $this->assertSame(1, Approval::query()->withoutGlobalScopes()->where('operation', 'legal.own_books.complete')->count());
    }

    #[Test]
    public function what_is_missing_is_named_and_taken_on_by_somebody_else_for_as_long_as_they_say(): void
    {
        $this->sold('2026-03-04', '1200.00');
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1200.00', 'AED');
        $reviewer = $this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity);
        $rent = $this->callAs($reviewer, 'POST', self::bookAt($this->entity, 'expectations'), ['kind' => 'entry', 'name' => 'Rent', 'from' => '2026-03'])->assertCreated()->json('data.id');
        $this->assertSame(['partial', ['expected_missing']], $this->stands('2026-03'));

        $gap = $this->callAs($reviewer, 'POST', self::bookAt($this->entity, 'gaps'), ['month' => '2026-03', 'what' => 'The landlord sent no bill', 'expectation_id' => $rent])->assertCreated()->json('data.id');
        $accept = self::bookAt($this->entity, "gaps/{$gap}/accept");
        $this->callAs($reviewer, 'POST', $accept, ['reason' => 'x'])->assertForbidden();
        $this->callAs($this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity), 'POST', $accept, ['reason' => 'It comes in July', 'until' => '2026-07-10'])->assertOk()->assertJsonPath('data.state', 'accepted');
        $this->assertSame(['reconciled', []], $this->stands('2026-03'));

        CarbonImmutable::setTestNow('2026-07-11 10:00:00');
        $this->assertSame(['partial', ['expected_missing', 'gap_open']], $this->stands('2026-03'));
        $this->assertSame(1, LegalBookGap::query()->withoutGlobalScopes()->count());

        // The trail says which month, and neither what was missing nor what an account held.
        $trail = (string) AuditLog::query()->where('action', 'like', 'legal.books.%')->get()->toJson();
        $this->assertStringNotContainsString('landlord', $trail);
        self::assertFigureNowhere('1200', $trail);
    }

    /** What was taken in before somebody else had to approve it goes on counting, and says so. */
    #[Test]
    public function entries_from_before_the_rule_count_and_are_not_verified(): void
    {
        $this->sold('2026-03-04', '1200.00');
        DB::table('legal_accounting_imports')->update(['before_the_rule' => true, 'approval_id' => null, 'reviewed_by' => null]);
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1200.00', 'AED');

        $this->assertSame(['unverified', ['before_the_rule']], $this->stands('2026-03'));
        $this->assertSame([Metric::ESTIMATED, '1200.00'], [$this->over('2026-03')->state, $this->over('2026-03')->decimal()]);
        $entry = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books/entries', 'month=2026-03'))->json('data.entries.0');
        $this->assertSame([true, null], [$entry['before_the_rule'], $entry['approved_by']]);

        // Somebody can take them on by name, and nobody is made up for them.
        $this->saidToBeComplete($this->entity, '2026-03');
        $this->assertSame(['approved', ['before_the_rule']], $this->stands('2026-03'));
    }

    /** What to expect is offered from the months before, and is nobody's rule until somebody says yes. */
    #[Test]
    public function what_to_expect_is_offered_from_what_the_months_before_held(): void
    {
        foreach (['2026-03', '2026-04', '2026-05'] as $month) {
            $this->sold($month.'-04', '1200.00');
        }
        $this->paid('2026-04-20', '150.00');

        $offered = collect($this->callAs($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), 'GET', self::bookAt($this->entity, 'completeness'))->assertOk()->json('meta.proposed'))->keyBy('name');
        $this->assertSame([['balance', 1, 3], ['entry', 1, 3], ['entry', 12, 1]], [
            [$offered['Bank']['kind'], $offered['Bank']['every_months'], $offered['Bank']['in_months']],
            [$offered['Fees']['kind'], $offered['Fees']['every_months'], $offered['Fees']['in_months']],
            [$offered['Rent']['kind'], $offered['Rent']['every_months'], $offered['Rent']['in_months']],
        ]);
        $this->assertContains('nothing_expected', $this->stands('2026-03')[1]);

        // Whoever only writes is not told how the books stand.
        $this->callAs($this->bookPerson(Permissions::BOOKS_PREPARE, $this->entity), 'GET', self::bookAt($this->entity, 'completeness'))->assertForbidden();
        $this->assertNull($this->callAs($this->bookPerson(Permissions::BOOKS_PREPARE, $this->entity), 'GET', self::bookAt($this->entity, 'completeness/2026-03'))->assertOk()->json('data.state'));
    }

    /** The page about the quality of the data names the months, and tells nobody more than the books do. */
    #[Test]
    public function the_quality_page_names_the_months_that_are_short_or_not_verified(): void
    {
        $this->sold('2026-03-04', '1200.00');
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '1200.00', 'AED');
        $this->sold('2026-04-04', '300.00');
        // The page is about companies in Odoo, and a company without any is on it whichever of them is chosen.
        [, $company] = $this->seedCompanies();
        $found = function (User $reader) use ($company): array {
            $this->actingIn($reader);

            return array_map(static fn (Finding $one): array => [$one->state, $one->evidence], array_values(array_filter(
                (new OwnBooksCompleteness)->run(QualityScope::of($reader, [(int) $company->id])), fn (Finding $one): bool => str_contains($one->title['en'].' '.$one->detail['en'], (string) $this->entity->name),
            )));
        };

        // Bank is expected with a balance, and April has no paper of it. May holds nothing and nobody said so.
        $this->assertSame([[Finding::WARNING, ['months' => 3, 'months_short' => 2, 'months_not_verified' => 0]]], $found($this->clerk));
        $this->assertSame([Finding::UNKNOWN], array_column($found($this->granted([Permissions::LEGAL_VIEW], $this->entity)), 0));
    }

    // -------------------------------------------------------------- the way to them

    private function sold(string $on, string $amount): void
    {
        $this->counted($this->write('entries', self::entry($on, $amount, 'Bank', 'asset', 'Fees', 'income') + $this->onPaper()), $this->clerk);
    }

    private function paid(string $on, string $amount): void
    {
        $this->counted($this->write('entries', self::entry($on, $amount, 'Rent', 'expense', 'Bank', 'asset') + $this->onPaper()), $this->clerk);
    }

    /** @return array<string, string> */
    private static function entry(string $on, string $amount, string $debit, string $debitType, string $credit, string $creditType): array
    {
        return ['entry_date' => $on, 'amount' => $amount, 'debit_name' => $debit, 'debit_type' => $debitType, 'credit_name' => $credit, 'credit_type' => $creditType];
    }

    /** @return array<string, int> */
    private function onPaper(): array
    {
        return ['evidence_document_id' => (int) $this->paperOf($this->entity, 'bank_document', 'Receipt')->id];
    }

    /** @param  array<string, mixed>  $said */
    private function write(string $what, array $said): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/'.$what), $said);
    }

    /** @return array{0: string, 1: list<string>} the state of a month, and why it stands no higher */
    private function stands(string $month): array
    {
        $found = $this->callAs($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), 'GET', self::bookAt($this->entity, 'completeness/'.$month))->assertOk()->json('data');

        return [$found['state'], array_column($found['reasons'], 'code')];
    }

    private function over(string $month): Metric
    {
        $this->actingIn($this->clerk);

        return OwnBooks::over($this->entity, $month.'-01', CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString())->profit();
    }
}
