<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingScope;
use App\Models\Approval;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesBooks;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * The bank statement beside the books on the page of a close, and what the books' own check of it
 * holds until somebody answers.
 */
final class ClosingBankStatementTest extends TestCase
{
    use ClosesBooks;
    use RefreshDatabase;

    private const URL = '/api/v1/legal/closing/periods/';

    private const CHECK = 'bank_statement_agreement';

    private const STEP = 'bank_and_cash_reconciled';

    private Company $company;

    private Company $other;

    private User $preparer;

    private MirroredBooks $books;

    private object $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->preparer = $this->userWithEverything([(int) $this->company->id]);

        $this->books = (new MirroredBooks($this->company))->readEverything()->read('bank_statements', 'bank_statement_lines');
        $this->bank = $this->books->bankJournal('BNK1');
        // October, in which both sides agree, and then the month that is closed.
        $this->books->statement($this->bank, '0', [['2026-10-05', '10.000']]);
        $this->books->statement($this->bank, '10.000', [['2026-11-05', '100.000'], ['2026-11-20', '-40.000']]);
    }

    // ─── Beside the books ───

    #[Test]
    public function every_account_is_shown_with_what_the_bank_and_the_books_say_of_it(): void
    {
        $card = $this->books->bankJournal('CRD1', ['type' => 'credit']);
        $box = $this->books->bankJournal('CSH1', ['type' => 'cash']);
        $this->posted($this->bank, '2026-11-25', '7.000');
        $this->posted($card, '2026-11-26', '4.000');
        $this->posted($box, '2026-11-27', '2.000');

        $statements = $this->beside($this->november());
        $rows = array_column($statements['rows'], null, 'code');

        self::assertSame(['ok', null], [$statements['state'], $statements['reason']]);
        self::assertSame(['BNK1', 'CSH1', 'CRD1'], array_column($statements['rows'], 'code'));
        self::assertSame(
            ['2026-11-30', '70.000', '63.000', '7.000', '7.000', 'KWD'],
            [$rows['BNK1']['on_date'], ...array_map(static fn (string $of): ?string => $rows['BNK1'][$of]['value'], ['bank', 'books', 'difference', 'arose']), $rows['BNK1']['bank']['currency']],
        );

        // An account without a statement is there and says so, and never reads as one that agrees.
        foreach (['CRD1' => ['-4.000', 'No statement of this account'], 'CSH1' => ['-2.000', 'Nobody draws up a statement']] as $code => [$held, $why]) {
            self::assertSame([$held, null, null], [$rows[$code]['books']['value'], $rows[$code]['bank']['value'], $rows[$code]['difference']['value']]);
            self::assertStringContainsString($why, $rows[$code]['bank']['detail']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $rows[$code]['bank']['detail_ar']);
        }
    }

    #[Test]
    public function books_without_a_statement_say_so_once_and_their_period_can_still_be_closed(): void
    {
        $books = (new MirroredBooks($this->other, 50_000))->readEverything();
        $this->posted($books->bankJournal('BNK1'), '2026-11-25', '7.000', $books);
        $by = $this->userWithEverything([(int) $this->other->id]);
        $id = $this->openedPeriod($by, $this->other, ClosingScope::MONTH, '2026-11-15');

        $statements = $this->beside($id, $by);
        self::assertSame(['unavailable', []], [$statements['state'], $statements['rows']]);
        self::assertStringContainsString('Nobody has entered a bank statement in Odoo for this company', $statements['reason']);

        $readiness = $this->page($id, $by)['readiness'];
        $row = array_column($readiness['reconciliation']['not_checked'], null, 'key')[self::CHECK];
        self::assertSame([false, false], [$row['required'], $row['nothing_to_check']]);
        self::assertNotContains(self::CHECK, array_column($readiness['holding_the_close'], 'subject'));
        self::assertNull($this->step($readiness)['held_by']);
        $this->callAs($by, 'PUT', self::URL.$id.'/checklist/'.self::STEP)->assertOk();
    }

    #[Test]
    public function the_statements_of_another_company_never_appear(): void
    {
        $theirs = new MirroredBooks($this->other, 50_000);
        $theirs->statement($theirs->bankJournal('BNK9'), '0', [['2026-11-05', '999.000']]);

        $id = $this->november();
        $rows = $this->beside($id)['rows'];

        self::assertSame([['BNK1', '70.000']], array_map(static fn (array $row): array => [$row['code'], $row['bank']['value']], $rows));
        $this->callAs($this->userWithEverything([(int) $this->other->id]), 'GET', self::URL.$id.'/bank-and-cash')->assertNotFound();
    }

    // ─── What the check found ───

    #[Test]
    public function an_open_finding_holds_its_step_and_the_close_until_somebody_explains_it(): void
    {
        $this->posted($this->bank, '2026-11-25', '7.000');
        $id = $this->november();

        $readiness = $this->page($id)['readiness'];
        self::assertContains(['reconciliation_finding', self::CHECK], array_map(static fn (array $hold): array => [$hold['reason'], $hold['subject']], $readiness['holding_the_close']));
        self::assertSame(self::CHECK, $this->step($readiness)['held_by']['check']);

        $this->callAs($this->preparer, 'PUT', self::URL.$id.'/checklist/'.self::STEP)
            ->assertUnprocessable()->assertJsonPath('problems', ['held_by_a_check']);
        self::assertFalse($this->step($this->page($id)['readiness'])['complete']);

        $finding = array_column($readiness['reconciliation']['findings'], null, 'key')[self::CHECK];
        $this->callAs($this->preparer, 'PUT', self::URL.$id.'/findings/'.self::CHECK.'/explanation', [
            'finding_digest' => $finding['finding_digest'], 'explanation' => 'A fee the bank took back in December.',
        ])->assertOk();

        $this->callAs($this->preparer, 'PUT', self::URL.$id.'/checklist/'.self::STEP)->assertOk();
        $after = $this->page($id)['readiness'];
        self::assertSame([true, null], [$this->step($after)['complete'], $this->step($after)['held_by']]);
        self::assertNotContains(self::CHECK, array_column($after['holding_the_close'], 'subject'));

        // Another fee is another finding. The step stays as somebody recorded it, and is contradicted.
        $this->posted($this->bank, '2026-11-28', '1.000');
        $again = $this->step($this->page($id)['readiness']);
        self::assertSame([true, self::CHECK], [$again['complete'], $again['held_by']['check']]);
    }

    #[Test]
    public function one_that_two_approvers_accepted_holds_the_step_no_longer(): void
    {
        $this->posted($this->bank, '2026-11-25', '7.000');
        $id = $this->november();
        $hold = array_column($this->page($id)['readiness']['holding_the_close'], null, 'subject')[self::CHECK];

        $this->callAs($this->preparer, 'POST', self::URL.$id.'/exceptions', [
            'hold_digest' => $hold['digest'], 'because' => 'The bank answers in January.', 'until' => '2026-12-31',
        ])->assertCreated();

        // Whoever may see the books and not what the bank holds is not told what they would agree to.
        $blind = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING, Permissions::FINANCE_VIEW], [(int) $this->company->id]);
        $asked = $this->page($id, $blind)['readiness']['exceptions'][0];
        self::assertNull($asked['because']);
        self::assertStringNotContainsString('statement', $asked['missing']);
        // What waits is about the exception and not about the period, and the second name is asked for on its own.
        $yes = function (User $by) use ($id): TestResponse {
            $waits = Approval::query()->withoutGlobalScopes()->findOrFail($this->page($id, $by)['readiness']['exceptions'][0]['waiting']['approval_id']);

            return $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$waits->id.'/approval', [
                'seen_digest' => $waits->payload_digest, 'qualification' => 'Chartered accountant',
            ]);
        };
        $yes($blind)->assertUnprocessable()->assertJsonPath('problems', ['cannot_read_what_is_missing']);

        foreach (range(1, 2) as $_) {
            $yes($this->userWith([
                Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_BANK_BALANCES,
            ], [(int) $this->company->id]))->assertOk();
        }

        self::assertNull($this->step($this->page($id)['readiness'])['held_by']);
        $this->callAs($this->preparer, 'PUT', self::URL.$id.'/checklist/'.self::STEP)->assertOk();
    }

    #[Test]
    public function a_reader_without_the_bank_permission_is_told_that_something_holds_it_and_not_what(): void
    {
        $this->posted($this->bank, '2026-11-25', '7.000');
        $id = $this->november();
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [(int) $this->company->id]);

        $shown = $this->page($id, $reader)['readiness'];
        self::assertContains(self::CHECK, array_column($shown['reconciliation']['withheld'], 'key'));
        self::assertNotContains(self::CHECK, array_column($shown['reconciliation']['findings'], 'key'));
        self::assertNull($shown['reconciliation']['clean']);
        self::assertContains('reconciliation_withheld', array_column($shown['holding_the_close'], 'reason'));
        self::assertNull($this->step($shown)['held_by']['check']);
        // Neither the amounts nor the account they are about.
        self::assertStringNotContainsString('63.000', (string) json_encode($shown));
        self::assertStringNotContainsString('BNK1', (string) json_encode($shown));

        self::assertNull($this->callAs($reader, 'GET', self::URL.$id.'/bank-and-cash')->assertOk()->json('data.statements'));
        $this->callAs($reader, 'PUT', self::URL.$id.'/findings/'.self::CHECK.'/explanation', [
            'finding_digest' => str_repeat('a', 64), 'explanation' => 'Fixture words.',
        ])->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
    }

    // ─── Helpers ───

    private function november(): int
    {
        return $this->openedPeriod($this->preparer, $this->company, ClosingScope::MONTH, '2026-11-15');
    }

    /** Money that left the account in the books and that no statement has. */
    private function posted(object $journal, string $day, string $amount, ?MirroredBooks $books = null): void
    {
        $books ??= $this->books;
        $books->entry('MISC/'.$journal->code.'/'.$day, $day, [
            [$books->account('expense', 'Fixture running costs'), $amount, '0'], [$journal->account, '0', $amount],
        ]);
    }

    /** @return array<string, mixed> */
    private function beside(int $id, ?User $reader = null): array
    {
        return $this->callAs($reader ?? $this->preparer, 'GET', self::URL.$id.'/bank-and-cash')->assertOk()->json('data.statements');
    }

    /** @return array<string, mixed> */
    private function page(int $id, ?User $reader = null): array
    {
        return $this->callAs($reader ?? $this->preparer, 'GET', self::URL.$id)->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $readiness
     * @return array<string, mixed>
     */
    private function step(array $readiness): array
    {
        return array_column($readiness['checklist']['items'], null, 'key')[self::STEP];
    }
}
