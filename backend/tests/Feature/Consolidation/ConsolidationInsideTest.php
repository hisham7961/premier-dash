<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Consolidation\Matching\MatchFinder;
use App\Models\Company;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * What companies of a group hold with each other: taken out where somebody verified it, and otherwise
 * named with its amount.
 *
 * Without any dealing between them the three companies come to assets of 5683.1 once the 240 and the 80
 * paid for two of them are taken out: 5180 in the bank of the first, 396.5 in that of the second (1300
 * dollars at 0.305) and 106.6 for half of the third. The period's income is 849.2 and its costs are 232.
 */
final class ConsolidationInsideTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- from before the period

    /**
     * 62 dinars are owed since December on one side, and 200 dollars on the other: 61 at the last day.
     * Until somebody verifies the two they stand in the assets and among what is owed.
     */
    #[Test]
    public function a_dealing_that_is_still_open_from_before_the_period_counts_for_balances(): void
    {
        $this->dollarBooks->rate('KWD', '2025-12-01', '0.300');
        $this->headBooks->invoice('INV/2025/0099', '2025-12-20', ['untaxed' => '62', 'partner' => $this->headBooks->partner('Beta Second Company')]);
        $this->dollarBooks->bill('BILL/2025/0099', '2025-12-22', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2025/0099']);
        $this->basisWithInvestments();
        $doubled = ['assets' => '5745.1', 'liabilities' => '61', 'net_worth' => '5684.1', 'income' => '849.2', 'expenses' => '232', 'result' => '617.2'];
        $named = [
            'Documents of First Company with other companies of the group that nobody has verified: 1. They are still in the figures.',
            'In the books of First Company, 62.000 KWD with Beta Second Company stands under Assets, and nothing takes it out.',
        ];

        $run = $this->report();
        $this->assertTotals($doubled, $run);
        self::assertFalse($run->is_complete);
        self::assertSame($named, $this->said($run, $this->head));
        self::assertSame([
            'Documents of Beta Second Company with other companies of the group that nobody has verified: 1. They are still in the figures.',
            'In the books of Beta Second Company, 61.000 KWD with First Company stands under Liabilities, and nothing takes it out.',
        ], $this->said($run, $this->dollars));

        // Proposed, and still to be checked.
        $this->contextFor($this->preparer);
        self::assertSame(1, app(MatchFinder::class)->find($this->group, '2025-12-01', '2025-12-31', $this->preparer)['proposed']);
        $run = $this->report();
        $this->assertTotals($doubled, $run);
        self::assertSame($named, $this->said($run, $this->head));

        // Verified: the 62 and the 61 go, and the 1 between them stays as what the two do not agree on.
        $match = ConsolidationMatch::query()->sole();
        $this->decided($match, ConsolidationMatch::VERIFIED);
        $run = $this->report();
        $this->assertTotals(['assets' => '5684.1', 'liabilities' => '0'] + $doubled, $run);
        self::assertSame(['1'], $this->plainParts($run, 'own:difference_in_balances'));
        self::assertSame([true, true, []], [$run->is_complete, $run->is_reconciled, $this->said($run, $this->head)]);

        // The bill is put right in Odoo, so what was verified no longer holds.
        DB::table('invoices')->where('id', $match->buyer_invoice_id)->update(['amount_total' => '200.01']);
        $run = $this->report();
        $this->assertTotals($doubled, $run);
        self::assertSame(['dealings_changed', 'dealings_left_in', 'still_inside'], $this->lacking($run, $this->head));
    }

    /** What was paid before the period began is in the figures of nobody any more. */
    #[Test]
    public function one_that_was_settled_before_the_period_is_no_matter_of_this_one(): void
    {
        $this->dollarBooks->rate('KWD', '2025-12-01', '0.300');
        [$there, $here] = [$this->headBooks->partner('Beta Second Company'), $this->dollarBooks->partner('First Company')];
        $invoice = $this->headBooks->invoice('INV/2025/0099', '2025-12-20', ['untaxed' => '62', 'partner' => $there]);
        $bill = $this->dollarBooks->bill('BILL/2025/0099', '2025-12-22', ['untaxed' => '200', 'partner' => $here, 'ref' => 'INV/2025/0099']);
        $this->headBooks->match($this->headBooks->openLine($invoice), $this->headBooks->payment('PAY/1', '2025-12-28', '62', ['partner' => $there])->receivable_line, '62', '2025-12-28');
        $this->dollarBooks->match($this->dollarBooks->payment('PAY/2', '2025-12-28', '200', ['partner' => $here, 'payment_type' => 'outbound'])->receivable_line, $this->dollarBooks->openLine($bill), '200', '2025-12-28');
        $this->basisWithInvestments();
        $run = $this->report();

        self::assertSame([[], [], true], [$this->said($run, $this->head), $this->said($run, $this->dollars), $run->is_complete]);
    }

    // -------------------------------------------------------------- paid, and not matched in Odoo

    /**
     * Both paid on the tenth of March and neither payment was matched to its document. The first has 5242
     * in the bank and the second 1100 dollars, which is 335.5. Nobody owes anybody anything.
     */
    #[Test]
    public function no_more_is_taken_out_of_what_is_owed_than_the_accounts_of_the_two_still_show(): void
    {
        [$there, $here] = [$this->headBooks->partner('Beta Second Company'), $this->dollarBooks->partner('First Company')];
        $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $there]);
        $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $here, 'ref' => 'INV/2026/0001']);
        $this->headBooks->payment('PAY/1', '2026-03-10', '62', ['partner' => $there]);
        $this->dollarBooks->payment('PAY/2', '2026-03-10', '200', ['partner' => $here, 'payment_type' => 'outbound']);
        $this->basisWithInvestments();
        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        $run = $this->report();

        $this->assertTotals(['assets' => '5684.1', 'liabilities' => '0', 'net_worth' => '5684.1', 'income' => '849.2', 'expenses' => '232', 'result' => '615.2'], $run);
        self::assertNull($this->lineOf($run, 'own:difference_in_balances'));
        self::assertTrue($run->is_complete);
        self::assertContains('Documents of First Company with Beta Second Company still show 62.000 KWD as open, though their account shows it as paid. The payment has not been matched in Odoo.', $this->noted($run));
        self::assertContains('Documents of Beta Second Company with First Company still show 200.00 USD as open, though their account shows it as paid. The payment has not been matched in Odoo.', $this->noted($run));
    }

    /** 20 of the 62 came in and were not matched: 42 are still owed, and that is what goes. The other side still shows its 200 dollars. */
    #[Test]
    public function a_part_that_was_paid_leaves_only_the_rest_to_be_taken_out(): void
    {
        $there = $this->headBooks->partner('Beta Second Company');
        $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $there]);
        $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0001']);
        $this->headBooks->payment('PAY/1', '2026-03-10', '20', ['partner' => $there]);
        $this->basisWithInvestments();
        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        $run = $this->report();

        // 5683.1 and the 62 of the invoice, of which 20 are in the bank. 42 go, and 61 of what is owed: 19 the two do not agree on.
        $this->assertTotals(['assets' => '5684.1', 'liabilities' => '0', 'net_worth' => '5684.1'], $run);
        self::assertSame(['-19'], $this->plainParts($run, 'own:difference_in_balances'));
        self::assertContains('Documents of First Company with Beta Second Company still show 20.000 KWD as open, though their account shows it as paid. The payment has not been matched in Odoo.', $this->noted($run));
    }

    // -------------------------------------------------------------- what is no document

    /**
     * A loan of 32 dinars, which are 100 dollars and 30.5 at the last day, and a dividend of 50 dollars,
     * which are 16. The first has 5164 in the bank, the loan of 32 and 16 more of income. The second has
     * 1350 dollars in the bank, which is 411.75.
     */
    #[Test]
    public function a_loan_and_a_dividend_between_companies_are_named_until_an_entry_takes_them_out(): void
    {
        $this->loanAndDividend();
        $this->basisWithInvestments();
        $run = $this->report();

        $this->assertTotals(['assets' => '5714.35', 'liabilities' => '30.5', 'income' => '865.2', 'expenses' => '232', 'result' => '633.2'], $run);
        self::assertFalse($run->is_complete);
        self::assertSame([
            'In the books of First Company, 32.000 KWD with Beta Second Company stands under Assets, and nothing takes it out.',
            'In the books of First Company, 16.000 KWD with Beta Second Company stands under Income, and nothing takes it out.',
        ], $this->said($run, $this->head));
        self::assertSame([
            'In the books of Beta Second Company, 30.500 KWD with First Company stands under Liabilities, and nothing takes it out.',
            'In the books of Beta Second Company, -16.000 KWD with First Company stands under Equity, and nothing takes it out.',
        ], $this->said($run, $this->dollars));

        // A view for running the business names them too, and no entry of the group is in it.
        $loan = $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->dollars, '30.5', '0'], ['equity', null, '1.5', '0'], ['asset_current', $this->head, '0', '32'],
        ]));
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-02-20', [['income_other', $this->head, '16', '0'], ['equity', $this->head, '0', '16']]));
        self::assertSame(['still_inside', 'still_inside'], $this->lacking($this->report(ConsolidationRun::COMBINED), $this->head));

        $run = $this->report();
        $this->assertTotals(['assets' => '5682.35', 'liabilities' => '0', 'income' => '849.2', 'expenses' => '232', 'result' => '617.2'], $run);
        self::assertSame([[], [], true, true], [$this->said($run, $this->head), $this->said($run, $this->dollars), $run->is_complete, $run->is_reconciled]);
        // The dividend went out of the second company, and what others own of it is a fifth of the 381.25 it has left.
        self::assertSame(['76.25', '18.52', '598.68'], [
            $this->plain($run->totals['owners']['net_worth']['outside']['amount']), $this->plain($run->totals['owners']['result']['outside']['amount']), $this->plain($run->totals['owners']['result']['group']['amount']),
        ]);

        // Taken back, the entry takes nothing out any more.
        $this->reversed($loan, '2026-03-31');
        self::assertSame(['still_inside'], $this->lacking($this->report(), $this->head));
    }

    /** An entry that takes out less than there is leaves the rest, and one entry is not counted against two amounts. */
    #[Test]
    public function what_an_entry_leaves_is_named_with_what_is_left(): void
    {
        $this->loanAndDividend();
        $this->basisWithInvestments();
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [['liability_current', $this->dollars, '20', '0'], ['asset_current', $this->head, '0', '20']]));
        $run = $this->report();

        self::assertContains('In the books of First Company, 12.000 KWD with Beta Second Company stands under Assets, and nothing takes it out.', $this->said($run, $this->head));
        self::assertContains('In the books of Beta Second Company, 10.500 KWD with First Company stands under Liabilities, and nothing takes it out.', $this->said($run, $this->dollars));
    }

    /**
     * One entry moves 32 of the first to another line, and the next is for a customer who will not pay.
     * Both are on the account the loan is on. The assets lose 32 to the second of them, and the loan is
     * where it was.
     */
    #[Test]
    public function an_entry_that_names_one_of_two_companies_takes_out_nothing_between_them(): void
    {
        $this->loanAndDividend();
        $this->basisWithInvestments();
        $named = [$this->said($this->report(), $this->head), $this->said($this->report(), $this->dollars)];
        self::assertSame([2, 2], array_map(count(...), $named));

        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [['asset_cash', $this->head, '32', '0'], ['asset_current', $this->head, '0', '32']]));
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [['expense', $this->head, '32', '0'], ['asset_current', $this->head, '0', '32']]));
        $run = $this->report();

        $this->assertTotals(['assets' => '5682.35', 'liabilities' => '30.5', 'income' => '865.2', 'expenses' => '264', 'result' => '601.2'], $run);
        self::assertSame($named, [$this->said($run, $this->head), $this->said($run, $this->dollars)]);
        self::assertContains($notAboutTheTwo = 'These group entries are on an account where First Company and Beta Second Company hold something with each other, and do not name both: 4. '
            .'They take nothing of it out. If one was meant to, reverse it and enter it again with both companies.', $this->noted($run));

        // The one that names both takes the loan out, and nothing is left there that the other could have been about.
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->dollars, '30.5', '0'], ['equity', null, '1.5', '0'], ['asset_current', $this->head, '0', '32'],
        ]));
        $run = $this->report();
        $this->assertTotals(['assets' => '5650.35', 'liabilities' => '0'], $run);
        self::assertSame([array_slice($named[0], 1), array_slice($named[1], 1)], [$this->said($run, $this->head), $this->said($run, $this->dollars)]);
        self::assertNotContains($notAboutTheTwo, $this->noted($run));
    }

    /**
     * The first lent the second 32 dinars, and the second lent the first 20 dollars, which are 6.4 on the
     * day and 6.1 at the last. An entry takes out the first of the two loans, and the other is named in
     * the books it is in: 5683.1 and the 30.5 and 6.4 that came in, less the 32.
     */
    #[Test]
    public function what_two_companies_lent_each_other_is_told_apart(): void
    {
        [$there, $here] = [$this->contact($this->headBooks, 'Beta Second Company'), $this->contact($this->dollarBooks, 'First Company')];
        [$bank, $lent, $borrowed] = [['asset_cash', 'Bank'], ['asset_current', 'Lent to companies of the group'], ['liability_current', 'Borrowed from companies of the group']];
        $this->withContact($this->headBooks, $there, '2026-02-03', $lent, $bank, '32');
        $this->withContact($this->dollarBooks, $here, '2026-02-03', $bank, $borrowed, '100');
        $this->withContact($this->dollarBooks, $here, '2026-02-10', $lent, $bank, '20');
        $this->withContact($this->headBooks, $there, '2026-02-10', $bank, $borrowed, '6.4');
        $this->basisWithInvestments();
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->dollars, '30.5', '0'], ['equity', null, '1.5', '0'], ['asset_current', $this->head, '0', '32'],
        ]));
        $run = $this->report();

        $this->assertTotals(['assets' => '5688', 'liabilities' => '6.4'], $run);
        self::assertSame(['In the books of First Company, 6.400 KWD with Beta Second Company stands under Liabilities, and nothing takes it out.'], $this->said($run, $this->head));
        self::assertSame(['In the books of Beta Second Company, 6.100 KWD with First Company stands under Assets, and nothing takes it out.'], $this->said($run, $this->dollars));

        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->head, '6.4', '0'], ['equity', null, '0', '0.3'], ['asset_current', $this->dollars, '0', '6.1'],
        ]));
        $run = $this->report();
        $this->assertTotals(['assets' => '5681.9', 'liabilities' => '0'], $run);
        self::assertSame([[], [], true], [$this->said($run, $this->head), $this->said($run, $this->dollars), $run->is_complete]);
    }

    // -------------------------------------------------------------- an entry that takes out what is gone

    /**
     * At the end of February 100 dollars are 32, and an entry takes the loan out on both sides. In March
     * 40 dollars are paid back, 12.8 of the first, so 19.2 are left on the one side and 60 dollars on the
     * other, 18.3. The entry goes on taking 32 from each: 12.8 and 13.7 too much.
     */
    #[Test]
    public function an_entry_that_takes_out_more_than_is_left_makes_the_report_incomplete(): void
    {
        [$there, $here] = [$this->contact($this->headBooks, 'Beta Second Company'), $this->contact($this->dollarBooks, 'First Company')];
        [$bank, $lent, $borrowed] = [['asset_cash', 'Bank'], ['asset_current', 'Lent to companies of the group'], ['liability_current', 'Borrowed from the first company']];
        $this->withContact($this->headBooks, $there, '2026-02-03', $lent, $bank, '32');
        $this->withContact($this->dollarBooks, $here, '2026-02-03', $bank, $borrowed, '100');
        $this->basisWithInvestments();
        $loan = $this->approved(ConsolidationAdjustment::class, $this->lines('2026-02-28', [['liability_current', $this->dollars, '32', '0'], ['asset_current', $this->head, '0', '32']]));
        $run = $this->report(to: '2026-02-28');
        self::assertSame([[], []], [$this->said($run, $this->head), $this->said($run, $this->dollars)]);

        $this->withContact($this->dollarBooks, $here, '2026-03-20', $borrowed, $bank, '40');
        $this->withContact($this->headBooks, $there, '2026-03-20', $bank, $lent, '12.8');
        $run = $this->report();

        $this->assertTotals(['assets' => '5669.4', 'liabilities' => '-13.7'], $run);
        self::assertFalse($run->is_complete);
        self::assertSame([$this->takesTooMuch(3, '12.800 KWD', 'Assets')], $this->said($run, $this->head));
        self::assertSame([$this->takesTooMuch(3, '13.700 KWD', 'Liabilities')], $this->said($run, $this->dollars));

        $this->reversed($loan, '2026-03-31');
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->dollars, '18.3', '0'], ['equity', null, '0.9', '0'], ['asset_current', $this->head, '0', '19.2'],
        ]));
        $run = $this->report();
        $this->assertTotals(['assets' => '5682.2', 'liabilities' => '0'], $run);
        self::assertSame([[], [], true], [$this->said($run, $this->head), $this->said($run, $this->dollars), $run->is_complete]);
    }

    /**
     * A sale of 62 that cost the other 200 dollars, 64 in February and 61 still owed at the last day. An
     * entry took all of it out, and then somebody verified the two documents. It is out twice now: 849.2
     * of income less another 62, and 232 of costs less another 64.
     */
    #[Test]
    public function a_dealing_that_an_entry_and_a_pair_both_take_out_is_out_twice_and_says_so(): void
    {
        $this->oneInvoicesTheOther();
        $this->basisWithInvestments();
        $entry = $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['income', $this->head, '62', '0'], ['liability_payable', $this->dollars, '61', '0'], ['equity', null, '3', '0'],
            ['expense', $this->dollars, '0', '64'], ['asset_receivable', $this->head, '0', '62'],
        ]));
        self::assertSame(['dealings_left_in'], $this->lacking($this->report(), $this->head));

        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        $run = $this->report();
        $this->assertTotals(['assets' => '5622.1', 'liabilities' => '-61', 'income' => '787.2', 'expenses' => '168', 'result' => '617.2'], $run);
        self::assertFalse($run->is_complete);
        self::assertSame([$this->takesTooMuch(3, '62.000 KWD', 'Assets'), $this->takesTooMuch(3, '62.000 KWD', 'Income')], $this->said($run, $this->head));
        self::assertSame([$this->takesTooMuch(3, '61.000 KWD', 'Liabilities'), $this->takesTooMuch(3, '64.000 KWD', 'Expenses')], $this->said($run, $this->dollars));

        $this->reversed($entry, '2026-03-31');
        $run = $this->report();
        $this->assertTotals(['assets' => '5684.1', 'liabilities' => '0', 'income' => '849.2', 'expenses' => '232', 'result' => '615.2'], $run);
        self::assertTrue($run->is_complete);
    }

    /**
     * The first borrowed 100 dollars and entered 32, which are 30.5 by now. The entry takes the 32 off what
     * is owed and gives the 1.5 back to the costs of the first. Those hold 6.4 of interest to the second,
     * and the 1.5 is no part of that. The assets are 5683.1 and the 32 that came in, less the 30.5, and
     * the interest is 6.4 less in one bank and 20 dollars more in the other, which are 6.1: 5684.3.
     */
    #[Test]
    public function what_currencies_made_of_a_loan_is_no_dealing_that_is_taken_out_twice(): void
    {
        [$there, $here] = [$this->contact($this->headBooks, 'Beta Second Company'), $this->contact($this->dollarBooks, 'First Company')];
        $this->withContact($this->dollarBooks, $here, '2026-02-03', ['asset_current', 'Lent to the first company'], ['asset_cash', 'Bank'], '100');
        $this->withContact($this->headBooks, $there, '2026-02-03', ['asset_cash', 'Bank'], ['liability_current', 'Borrowed from the second company'], '32');
        $this->withContact($this->headBooks, $there, '2026-02-20', ['expense', 'Interest'], ['asset_cash', 'Bank'], '6.4');
        $this->withContact($this->dollarBooks, $here, '2026-02-20', ['asset_cash', 'Bank'], ['income_other', 'Interest received'], '20');
        $this->basisWithInvestments();
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [['income_other', $this->dollars, '6.4', '0'], ['expense', $this->head, '0', '6.4']]));
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->head, '32', '0'], ['expense', $this->head, '0', '1.5'], ['asset_current', $this->dollars, '0', '30.5'],
        ]));
        $run = $this->report();

        $this->assertTotals(['assets' => '5684.3', 'liabilities' => '0', 'income' => '849.2', 'expenses' => '230.5', 'result' => '618.7'], $run);
        self::assertSame([[], [], true], [$this->said($run, $this->head), $this->said($run, $this->dollars), $run->is_complete]);
        self::assertNotContains('entries_set_against_nothing', array_column($run->coverage['notes'], 'code'));
    }

    /**
     * A loan of 32 dinars and 100 dollars, entered in Odoo on lines without a contact. The entry takes 32 and 30.5 out, and
     * nothing in the books says that they were between the two. Nobody can tell whether that is wrong. A
     * profit in the stock is no dealing between them, and is not asked about.
     */
    #[Test]
    public function an_entry_about_what_the_books_do_not_show_between_the_two_is_to_be_looked_at(): void
    {
        $this->booked($this->headBooks, '2026-02-03', ['asset_current', 'Lent to companies of the group'], ['asset_cash', 'Bank'], '32');
        $this->booked($this->dollarBooks, '2026-02-03', ['asset_cash', 'Bank'], ['liability_current', 'Borrowed from the first company'], '100');
        $this->basisWithInvestments();
        $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-31', [
            ['liability_current', $this->dollars, '30.5', '0'], ['equity', null, '1.5', '0'], ['asset_current', $this->head, '0', '32'],
        ]));
        $this->approved(ConsolidationAdjustment::class, ['kind' => ConsolidationAdjustment::UNREALISED] + $this->lines('2026-03-31', [
            ['expense', $this->head, '5', '0'], ['asset_current', $this->dollars, '0', '5'],
        ]));
        $run = $this->report();

        $this->assertTotals(['assets' => '5676.6', 'liabilities' => '0'], $run);
        self::assertSame([[], [], true], [$this->said($run, $this->head), $this->said($run, $this->dollars), $run->is_complete]);
        self::assertContains('These group entries take out amounts between companies that their books do not show with each other: 3. '
            .'An entry in Odoo without a contact is not found, so check that each of them still holds.', $this->noted($run));
    }

    // -------------------------------------------------------------- a company that is only influenced

    /**
     * The group holds 40 % of the second company. In March that one gives 50 dollars out of its earlier
     * results to its owners, 20 of them to the first, which enters 6.1 dinars as income. It also pays the
     * first 10 dollars of interest, which are 3.05.
     *
     * The report holds 40 % of what the second earned, 124.6 less 32 less 3.05, which is 35.82, and of the
     * 1240 dollars it has left, 151.28. The first has 5189.15 in the bank and earned 709.15, and half of the
     * third adds 106.6 and 24.6. The 6.1 was earned by the second before, so the income is 763.47.
     */
    #[Test]
    public function what_an_influenced_company_paid_out_is_not_earned_a_second_time(): void
    {
        $this->paidOutAndInterest();
        $this->basisWithInvestments([], $this->influenced());
        $run = $this->report();

        $this->assertTotals(['assets' => '5447.03', 'liabilities' => '0', 'income' => '769.57', 'expenses' => '200', 'result' => '569.57'], $run);
        self::assertFalse($run->is_complete);
        self::assertSame([
            'In the books of First Company, 9.150 KWD from Beta Second Company stands under Income, and Beta Second Company has paid something out of its equity to First Company. '
            .'This report already holds the share of what Beta Second Company earned, so what was paid out counts twice until a group entry takes it out.',
        ], $this->said($run, $this->head));

        $entry = $this->approved(ConsolidationAdjustment::class, $this->lines('2026-03-12', [['income_other', $this->head, '6.1', '0'], ['equity', $this->dollars, '0', '6.1']]));
        $run = $this->report();

        $this->assertTotals(['assets' => '5447.03', 'liabilities' => '0', 'income' => '763.47', 'expenses' => '200', 'result' => '563.47'], $run);
        self::assertSame([[], true, true], [$this->said($run, $this->head), $run->is_complete, $run->is_reconciled]);
        // Somebody has looked at it and taken out what it was. The rest may be interest, and is said beside the figures.
        self::assertContains($this->mayBePaidOut('3.050 KWD'), $this->noted($run));

        $this->reversed($entry, '2026-03-12');
        self::assertSame(['paid_out_of_its_equity'], $this->lacking($this->report(), $this->head));
    }

    /** Nothing in the books of the second says that the 3.05 was paid out of its equity, and a sale to it is a sale to somebody outside. */
    #[Test]
    public function interest_and_a_sale_to_an_influenced_company_stand(): void
    {
        [$there, $here] = [$this->contact($this->headBooks, 'Beta Second Company'), $this->contact($this->dollarBooks, 'First Company')];
        $this->interest($there, $here);
        $this->headBooks->invoice('INV/2026/0009', '2026-03-05', ['untaxed' => '62', 'partner' => $there['partner_odoo_id']]);
        $this->basisWithInvestments([], $this->influenced());
        $run = $this->report();

        // 700, the sale of 62 and 3.05 of the first, 35.82 of the second and 24.6 of the third.
        $this->assertTotals(['income' => '825.47', 'result' => '625.47'], $run);
        self::assertTrue($run->is_complete);
        self::assertSame([$this->mayBePaidOut('3.050 KWD')], array_values(array_filter($this->noted($run), static fn (string $one): bool => str_contains($one, 'paid out'))));
    }

    /** What it paid out before the group had a part in it came from somebody outside. */
    #[Test]
    public function what_it_paid_out_before_it_joined_was_earned(): void
    {
        $this->paidOutAndInterest();
        $this->basisWithInvestments([], $this->influenced(['joined_on' => '2026-03-15']));
        $run = $this->report();

        self::assertSame([], $this->said($run, $this->head));
        self::assertContains($this->mayBePaidOut('3.050 KWD'), $this->noted($run));
        // 709.15 of the first and 24.6 of the third, less 40 % of the 3.05 the second spent after it joined.
        $this->assertTotals(['income' => '732.53'], $run);
    }

    // -------------------------------------------------------------- who is in the report

    /** An entry about what was paid for a company waits while that company is not in the report. */
    #[Test]
    public function an_entry_about_a_company_that_left_goes_out_with_it(): void
    {
        $this->basisWithInvestments();
        $this->approved(ConsolidationStructure::class, ['effective_from' => '2026-01-31'] + $this->structure([$this->dollars->id => ['left_on' => '2026-01-31']]));
        $run = $this->report(from: '2026-02-01', to: '2026-03-31');

        // 5180 and 320 of the first, 106.6 for half of the third, and the 80 paid for that half.
        $this->assertTotals(['assets' => '5526.6'], $run);
        self::assertContains('Group entry 1, of 240.000 KWD, is about Beta Second Company, which is not in this report, so it is left out. Reverse it if it is not to come back.', $this->noted($run));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);

        // Until the day before it left it is in the report, and so is the entry: 5380 and 320 of the first, 1400
        // dollars at 0.3131, half of 2000 riyals at 0.081, less the 240 and the 80.
        $this->assertTotals(['assets' => '5899.34'], $this->report(to: '2026-01-30'));
    }

    #[Test]
    public function an_entry_about_a_company_that_is_left_out_or_joins_later_waits_too(): void
    {
        $this->basisWithInvestments();
        $this->approved(ConsolidationStructure::class, ['effective_from' => '2025-06-01'] + $this->structure([$this->dollars->id => [
            'control' => ConsolidationMember::NONE, 'method' => ConsolidationMember::EXCLUDED, 'basis' => 'A fixture reason.', 'ownership' => '0',
        ]]));
        $this->assertTotals(['assets' => '5526.6'], $this->report());

        // It joins in the middle of March. On the last day of February the 2000 riyals are 163, and half of that 81.5.
        $this->approved(ConsolidationStructure::class, ['effective_from' => '2025-07-01'] + $this->structure([$this->dollars->id => ['joined_on' => '2026-03-15']]));
        $run = $this->report(to: '2026-02-28');
        $this->assertTotals(['assets' => '5501.5'], $run);
        self::assertSame('-80', $this->plain($this->stated($run, 'assets', 'adjustments')));
    }

    /** One line of it is about a company that is there and another about one that is not, so what it says is only half true. */
    #[Test]
    public function an_entry_that_also_names_a_company_that_is_not_there_makes_the_report_incomplete(): void
    {
        $this->basisWithInvestments();
        $this->approved(ConsolidationAdjustment::class, $this->lines('2025-12-31', [['asset_cash', $this->head, '5', '0'], ['asset_cash', $this->dollars, '0', '5']]));
        $this->approved(ConsolidationStructure::class, ['effective_from' => '2026-01-31'] + $this->structure([$this->dollars->id => ['left_on' => '2026-01-31']]));
        $run = $this->report(from: '2026-02-01', to: '2026-03-31');

        self::assertSame(['Group entry 3, of 5.000 KWD, also names Beta Second Company, which is not in this report. Reverse it, and enter what should stay without that company.'], $this->said($run, $this->dollars));
        self::assertFalse($run->is_complete);

        // One about nothing but the company that left goes out with it, and somebody has to say that it may.
        $this->reversed(ConsolidationAdjustment::query()->where('number', 3)->sole(), '2026-01-31');
        $worth = $this->approved(ConsolidationAdjustment::class, $this->entry('asset_non_current', 'equity', '7', $this->dollars, 'fair_value'));
        $run = $this->report(from: '2026-02-01', to: '2026-03-31');
        $this->assertTotals(['assets' => '5526.6'], $run);
        self::assertSame(['entry_left_out'], $this->lacking($run, $this->dollars));
        $this->reversed($worth, '2026-01-31');
        self::assertTrue($this->report(from: '2026-02-01', to: '2026-03-31')->is_complete);
    }

    /**
     * Sold on the twentieth of January to a company that joined in February: it was a customer then. The
     * first earned 762 and half of the third 24.6. The second earned nothing for the group and spent 32.
     */
    #[Test]
    public function what_was_sold_to_a_company_before_it_joined_was_earned_and_stays(): void
    {
        $this->headBooks->invoice('INV/2026/0007', '2026-01-20', ['untaxed' => '62', 'partner' => $this->headBooks->partner('Beta Second Company')]);
        $this->dollarBooks->bill('BILL/2026/0007', '2026-01-21', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0007']);
        $this->basisWithInvestments(members: [$this->dollars->id => ['joined_on' => '2026-02-01']]);
        $earned = ['income' => '786.6', 'expenses' => '232', 'result' => '554.6'];

        $run = $this->report();
        $this->assertTotals($earned + ['liabilities' => '61'], $run);
        self::assertSame([
            'Documents of First Company with other companies of the group that nobody has verified: 1. They are still in the figures.',
            'In the books of First Company, 62.000 KWD with Beta Second Company stands under Assets, and nothing takes it out.',
        ], $this->said($run, $this->head), 'only what is still owed on it is inside the group');

        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        $run = $this->report();
        $this->assertTotals($earned + ['liabilities' => '0'], $run);
        self::assertNull($this->lineOf($run, 'own:difference_in_dealings'));
        self::assertSame(['1'], $this->plainParts($run, 'own:difference_in_balances'));
        self::assertTrue($run->is_complete);
    }

    // --------------------------------------------------------------

    private function loanAndDividend(): void
    {
        [$there, $here] = [$this->contact($this->headBooks, 'Beta Second Company'), $this->contact($this->dollarBooks, 'First Company')];
        $bank = ['asset_cash', 'Bank'];
        $this->withContact($this->headBooks, $there, '2026-02-03', ['asset_current', 'Lent to companies of the group'], $bank, '32');
        $this->withContact($this->dollarBooks, $here, '2026-02-03', $bank, ['liability_current', 'Borrowed from the first company'], '100');
        $this->withContact($this->dollarBooks, $here, '2026-02-20', ['equity', 'Dividends'], $bank, '50');
        $this->withContact($this->headBooks, $there, '2026-02-20', $bank, ['income_other', 'Dividends received'], '16');
    }

    /** @return array<int, array<string, mixed>> */
    private function influenced(array $also = []): array
    {
        return [$this->dollars->id => ['ownership' => '40', 'control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EQUITY, ...$also]];
    }

    /** What is paid out to owners is named only where it is owed to them, as it often is, and not on the line of equity. */
    private function paidOutAndInterest(): void
    {
        [$there, $here, $other] = [$this->contact($this->headBooks, 'Beta Second Company'), $this->contact($this->dollarBooks, 'First Company'), $this->contact($this->dollarBooks, 'Another Owner')];
        $owed = $this->dollarBooks->account('liability_current', 'Dividends payable');
        $this->dollarBooks->entry('MISC/OUT/1', '2026-03-10', [[$this->dollarBooks->account('equity', 'Earlier results'), '50', '0'], [$owed, '0', '20', $here], [$owed, '0', '30', $other]]);
        $this->dollarBooks->entry('MISC/OUT/2', '2026-03-12', [[$owed, '20', '0', $here], [$owed, '30', '0', $other], [$this->dollarBooks->account('asset_cash', 'Bank'), '0', '50']]);
        $this->withContact($this->headBooks, $there, '2026-03-12', ['asset_cash', 'Bank'], ['income_other', 'Dividends received'], '6.1');
        $this->interest($there, $here);
    }

    /**
     * @param  array{partner_id: int, partner_odoo_id: int}  $there
     * @param  array{partner_id: int, partner_odoo_id: int}  $here
     */
    private function interest(array $there, array $here): void
    {
        $this->withContact($this->dollarBooks, $here, '2026-03-20', ['expense', 'Interest'], ['asset_cash', 'Bank'], '10');
        $this->withContact($this->headBooks, $there, '2026-03-20', ['asset_cash', 'Bank'], ['income_other', 'Interest received'], '3.05');
    }

    private function takesTooMuch(int $number, string $amount, string $section): string
    {
        return "Group entry {$number} takes {$amount} more off {$section} than the books of First Company and Beta Second Company still show between them. "
            .'Reverse it and enter what is left, or name the contact in Odoo if a line there lacks it.';
    }

    private function mayBePaidOut(string $amount): string
    {
        return 'In the books of First Company, '.$amount.' from Beta Second Company stands under Income and is on no invoice. This report already holds the share of what Beta Second Company earned. '
            .'If the amount was paid out of that, it counts twice until a group entry takes it out.';
    }

    /** @return array{partner_id: int, partner_odoo_id: int} what a line of the ledger says of a contact */
    private function contact(MirroredBooks $books, string $name): array
    {
        $number = $books->partner($name);

        return ['partner_id' => (int) DB::table('partners')->where('odoo_id', $number)->where('name', $name)->value('id'), 'partner_odoo_id' => $number];
    }

    /**
     * @param  array{partner_id: int, partner_odoo_id: int}  $contact
     * @param  array{0: string, 1: string}  $debit
     * @param  array{0: string, 1: string}  $credit
     */
    private function withContact(MirroredBooks $books, array $contact, string $day, array $debit, array $credit, string $amount): void
    {
        $books->entry('MISC/'.$books->odooId(), $day, [[$books->account(...$debit), $amount, '0', $contact], [$books->account(...$credit), '0', $amount, $contact]]);
    }

    /**
     * An entry of the group on several lines, each with the company it is about or with none.
     *
     * @param  list<array{0: string, 1: Company|null, 2: string, 3: string}>  $lines  type of the account, company, debit, credit
     * @return array<string, mixed>
     */
    private function lines(string $on, array $lines): array
    {
        return ['lines' => array_map(fn (array $one): array => [
            'account_code' => $this->groupAccount($one[0]), 'company_id' => $one[1]?->id, 'debit' => $one[2], 'credit' => $one[3],
        ], $lines)] + $this->entry('equity', 'equity', '1', on: $on);
    }
}
