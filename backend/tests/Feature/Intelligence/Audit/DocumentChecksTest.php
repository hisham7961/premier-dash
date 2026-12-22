<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Intelligence\Audit\CheckResult;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Invoices, bills and credit notes, each against itself and against the others. */
final class DocumentChecksTest extends AuditTestCase
{
    // ─── A document against its own lines ───

    #[Test]
    public function a_document_whose_lines_do_not_add_up_is_found_with_both_figures(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['untaxed' => '100.000', 'lines' => ['60.000', '40.000'], 'tax' => '5.000']);
        $this->books->invoice('INV/2026/00002', '2026-03-06', ['untaxed' => '100.000', 'lines' => ['60.000', '25.000']]);

        $result = $this->examine('document_totals_agreement');

        self::assertSame(['lines_differ_from_untaxed' => 1], $this->conditions($result));
        self::assertSame(['INV/2026/00002'], $this->references($result));
        self::assertSame('15.000000', $result->amount);
        self::assertSame('KWD', $result->currency);
        self::assertSame(['85.000000', '100.000000'], array_column($result->evidence[0]['values'], 'value'));
        self::assertSame(2, $result->figures['documents_added_up_line_by_line']);
        self::assertSame(['2026-03'], $result->affectedPeriods);
    }

    #[Test]
    public function a_credit_note_is_added_up_in_its_own_direction(): void
    {
        $this->books->creditNote('RINV/2026/00001', '2026-03-05', ['untaxed' => '100.000', 'lines' => ['60.000', '40.000'], 'tax' => '5.000']);
        self::assertSame(CheckResult::CLEAN, $this->examine('document_totals_agreement')->status);

        $this->books->creditNote('RINV/2026/00002', '2026-03-06', ['untaxed' => '100.000', 'lines' => ['60.000']]);
        self::assertSame(['RINV/2026/00002'], $this->references($this->examine('document_totals_agreement')));
    }

    /** Odoo rounds line by line, and three lines can be out by three of the smallest coin. */
    #[Test]
    public function a_difference_that_rounding_explains_is_not_a_finding(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['untaxed' => '100.000', 'lines' => ['33.334', '33.334', '33.334']]);
        self::assertSame(CheckResult::CLEAN, $this->examine('document_totals_agreement')->status);

        $this->books->invoice('INV/2026/00002', '2026-03-05', ['untaxed' => '100.000', 'lines' => ['33.335', '33.335', '33.334']]);
        self::assertSame(['INV/2026/00002'], $this->references($this->examine('document_totals_agreement')));
    }

    #[Test]
    public function a_total_that_is_not_its_untaxed_amount_and_its_tax_is_found(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['untaxed' => '100.000', 'tax' => '5.000', 'amount_total' => '110.000']);

        $result = $this->examine('document_totals_agreement');

        self::assertSame(['total_differs_from_its_parts' => 1], $this->conditions($result));
        self::assertSame('5.000000', $result->amount);
    }

    /** A free-text line is not copied, so the lines that are cannot be expected to add up. */
    #[Test]
    public function a_document_with_a_line_this_platform_does_not_hold_is_counted_and_not_judged(): void
    {
        $document = $this->books->invoice('INV/2026/00001', '2026-03-05', ['untaxed' => '100.000', 'lines' => ['60.000']]);
        $this->books->ledgerLine($this->books->account('income', 'Fixture sales'), '40.000', true, [
            'invoice_id' => $document->id, 'move_odoo_id' => $document->odoo_id, 'move_name' => 'INV/2026/00001',
            'move_state' => 'posted', 'date' => '2026-03-05', 'journal_type' => 'sale',
        ]);

        $result = $this->examine('document_totals_agreement');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame(0, $result->figures['documents_added_up_line_by_line']);
        self::assertSame(1, $result->unjudged[0]['count']);
    }

    // ─── Payment status ───

    #[Test]
    public function a_paid_document_with_a_balance_and_a_settled_one_marked_unpaid_are_both_contradictions(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['payment_state' => 'paid']);
        $this->books->bill('BILL/2026/00001', '2026-03-06', ['amount_residual' => '0']);
        $this->books->bill('BILL/2026/00002', '2026-03-06', ['payment_state' => 'paid', 'amount_residual' => '0']);
        $this->books->invoice('INV/2026/00002', '2026-03-07');

        $result = $this->examine('payment_status_agreement');

        self::assertSame(['paid_with_an_amount_due' => 1, 'nothing_due_and_not_marked_paid' => 1], $this->conditions($result));
        self::assertSame(['INV/2026/00001', 'BILL/2026/00001'], $this->references($result));
        self::assertSame(['type' => 'invoice', 'id' => DB::table('invoices')->where('name', 'INV/2026/00001')->value('id')], $result->evidence[0]['link']);
    }

    // ─── Credit notes ───

    #[Test]
    public function a_credit_note_that_answers_to_its_original_is_clean(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $invoice = $this->books->invoice('INV/2026/00001', '2026-02-05', ['partner' => $party, 'untaxed' => '100.000']);
        $this->books->creditNote('RINV/2026/00001', '2026-03-05', ['partner' => $party, 'untaxed' => '100.000', 'reversed_entry_odoo_id' => $invoice->odoo_id]);

        self::assertSame(CheckResult::CLEAN, $this->examine('credit_note_origins')->status);
    }

    #[Test]
    public function a_credit_note_that_names_nothing_or_somebody_elses_document_is_reported(): void
    {
        $a = $this->books->partner('Fixture Party A');
        $b = $this->books->partner('Fixture Party B');
        $invoice = $this->books->invoice('INV/2026/00001', '2026-02-05', ['partner' => $a, 'untaxed' => '100.000']);
        $deleted = $this->books->invoice('INV/2026/00002', '2026-02-06', ['partner' => $a, 'removed_at' => now()]);

        $this->books->creditNote('RINV/2026/00001', '2026-03-01', ['partner' => $a, 'untaxed' => '10.000']);
        $this->books->creditNote('RINV/2026/00002', '2026-03-02', ['partner' => $b, 'untaxed' => '20.000', 'reversed_entry_odoo_id' => $invoice->odoo_id]);
        $this->books->creditNote('RINV/2026/00003', '2026-03-03', ['partner' => $a, 'untaxed' => '30.000', 'reversed_entry_odoo_id' => $deleted->odoo_id]);

        $result = $this->examine('credit_note_origins');

        self::assertSame(
            ['no_original_named' => 1, 'original_deleted' => 1, 'original_of_another_party' => 1],
            $this->conditions($result),
        );
        self::assertSame(['RINV/2026/00001', 'RINV/2026/00003', 'RINV/2026/00002'], $this->references($result));
    }

    /** An original older than the copy is not a missing original. */
    #[Test]
    public function an_original_this_platform_never_held_is_counted_and_not_reported(): void
    {
        $this->books->creditNote('RINV/2026/00001', '2026-03-01', ['reversed_entry_odoo_id' => 99]);

        $result = $this->examine('credit_note_origins');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame(1, $result->unjudged[0]['count']);
    }

    #[Test]
    public function a_document_credited_for_more_than_it_was_is_one_finding_dated_when_it_went_over(): void
    {
        $invoice = $this->books->invoice('INV/2026/00001', '2026-01-05', ['untaxed' => '100.000']);
        $this->books->creditNote('RINV/2026/00001', '2026-02-05', ['untaxed' => '70.000', 'reversed_entry_odoo_id' => $invoice->odoo_id]);
        $this->books->creditNote('RINV/2026/00002', '2026-04-05', ['untaxed' => '50.000', 'reversed_entry_odoo_id' => $invoice->odoo_id]);

        $result = $this->examine('credit_note_origins');

        self::assertSame(['credited_beyond_the_original' => 1], $this->conditions($result));
        self::assertSame('INV/2026/00001', $result->evidence[0]['reference']);
        self::assertSame('20.000000', $result->amount);
        self::assertSame(['2026-04'], $result->affectedPeriods);
        self::assertSame('RINV/2026/00001, RINV/2026/00002', $result->evidence[0]['values'][2]['value']);

        // Before the second note there was nothing to report, and after it nothing new.
        self::assertSame(CheckResult::CLEAN, $this->examine('credit_note_origins', from: '2026-01-01', to: '2026-03-31')->status);
        self::assertSame(CheckResult::NOT_CHECKED, $this->examine('credit_note_origins', from: '2026-05-01', to: '2026-06-30')->status);
    }

    /** The two accounts number their documents alike, and one of them reversed a document of its own. */
    #[Test]
    public function a_credit_note_is_never_held_to_a_document_of_another_odoo_account(): void
    {
        $other = (new MirroredBooks($this->other))->readEverything();
        $theirs = $other->invoice('INV/2026/00001', '2026-02-05', ['untaxed' => '1.00']);
        $this->books->creditNote('RINV/2026/00001', '2026-03-05', ['untaxed' => '500.000', 'reversed_entry_odoo_id' => $theirs->odoo_id, 'odoo_id' => 4242]);

        $result = $this->examine('credit_note_origins');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame(1, $result->unjudged[0]['count'], 'Not held in this account, which is all that is known.');
    }

    // ─── Parties and references ───

    #[Test]
    public function a_document_with_no_party_and_a_bill_with_no_reference_are_found(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $this->books->invoice('INV/2026/00001', '2026-03-05');
        $this->books->bill('BILL/2026/00001', '2026-03-05', ['partner' => $party, 'ref' => '  ']);
        $this->books->bill('BILL/2026/00002', '2026-03-05', ['partner' => $party, 'ref' => 'SUP-7']);
        $this->books->invoice('INV/2026/00002', '2026-03-05', ['partner' => $party]);
        $this->books->document('out_receipt', 'REC/2026/00001', '2026-03-05');

        $result = $this->examine('document_references');

        self::assertSame(['no_party' => 1, 'no_supplier_reference' => 1], $this->conditions($result));
        self::assertSame(['INV/2026/00001', 'BILL/2026/00001'], $this->references($result));
        self::assertSame(4, $result->examined);
        self::assertSame(1, $result->unjudged[0]['count'], 'A receipt may have no party.');
    }

    // ─── Duplicates ───

    #[Test]
    public function a_bill_entered_twice_is_reported_once_with_both_references(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $this->books->bill('BILL/2026/00001', '2026-03-05', ['partner' => $party, 'untaxed' => '250.000', 'ref' => 'SUP-7']);
        $this->books->bill('BILL/2026/00002', '2026-05-20', ['partner' => $party, 'untaxed' => '250.000', 'ref' => ' sup-7 ']);

        $before = DB::table('invoices')->orderBy('id')->get()->toJson();
        $result = $this->examine('possible_duplicates');

        self::assertSame(['same_supplier_reference' => 1], $this->conditions($result), 'One finding, however alike they are.');
        self::assertSame('BILL/2026/00002', $result->evidence[0]['reference']);
        self::assertSame('BILL/2026/00001', $result->evidence[0]['other_reference']);
        self::assertSame($before, DB::table('invoices')->orderBy('id')->get()->toJson(), 'Nothing is merged or marked.');
    }

    #[Test]
    public function two_equal_sales_to_one_party_within_the_window_are_a_candidate(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['partner' => $party, 'untaxed' => '250.000']);
        $this->books->invoice('INV/2026/00002', '2026-03-08', ['partner' => $party, 'untaxed' => '250.000']);
        $this->books->invoice('INV/2026/00003', '2026-03-12', ['partner' => $party, 'untaxed' => '250.000']);

        $result = $this->examine('possible_duplicates');

        self::assertSame(['same_party_and_amount' => 1], $this->conditions($result), 'The third is four days after the second.');
        self::assertSame(['INV/2026/00002', 'INV/2026/00001'], [$result->evidence[0]['reference'], $result->evidence[0]['other_reference']]);
    }

    #[Test]
    public function three_copies_are_two_findings_and_not_three(): void
    {
        $party = $this->books->partner('Fixture Party A');

        foreach (['05', '06', '07'] as $place => $day) {
            $this->books->invoice('INV/2026/0000'.($place + 1), '2026-03-'.$day, ['partner' => $party, 'untaxed' => '250.000']);
        }

        self::assertSame(2, $this->examine('possible_duplicates')->affected);
    }

    #[Test]
    public function documents_that_differ_in_anything_that_matters_are_not_candidates(): void
    {
        $a = $this->books->partner('Fixture Party A');
        $b = $this->books->partner('Fixture Party B');
        $first = ['partner' => $a, 'untaxed' => '250.000'];
        $this->books->invoice('INV/2026/00001', '2026-03-05', [...$first, 'invoice_origin' => 'S00001']);

        $this->books->invoice('INV/2026/00002', '2026-03-05', [...$first, 'currency_code' => 'USD', 'rate' => '0.300']);
        $this->books->invoice('INV/2026/00003', '2026-03-05', [...$first, 'partner' => $b]);
        $this->books->invoice('INV/2026/00004', '2026-03-05', [...$first, 'untaxed' => '250.001']);
        $this->books->invoice('INV/2026/00005', '2026-03-05', [...$first, 'state' => 'draft']);
        $this->books->invoice('INV/2026/00006', '2026-03-05', [...$first, 'invoice_origin' => 'S00002']);
        $this->books->creditNote('RINV/2026/00001', '2026-03-05', $first);

        self::assertSame(CheckResult::CLEAN, $this->examine('possible_duplicates')->status);
    }

    /** Half of the question was not asked, which is not a number of documents. */
    #[Test]
    public function what_was_never_synchronised_is_said_beside_what_was_compared(): void
    {
        $this->books->payment('PAY/1', '2026-03-05', '250.000');
        self::assertSame([], $this->examine('possible_duplicates')->unjudged);

        DB::table('sync_checkpoints')->where('step_key', 'invoices')->delete();
        $result = $this->examine('possible_duplicates');

        self::assertSame([CheckResult::CLEAN, [null]], [$result->status, array_column($result->unjudged, 'count')]);
        self::assertStringContainsString('Documents were not compared', $result->unjudged[0]['en']);
    }

    #[Test]
    public function a_pair_the_books_already_undid_is_not_reported_again(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $this->books->invoice('INV/2026/00001', '2026-03-05', ['partner' => $party, 'untaxed' => '250.000']);
        $second = $this->books->invoice('INV/2026/00002', '2026-03-05', ['partner' => $party, 'untaxed' => '250.000']);
        self::assertSame(1, $this->examine('possible_duplicates')->affected);

        $this->books->creditNote('RINV/2026/00001', '2026-03-09', ['partner' => $party, 'untaxed' => '250.000', 'reversed_entry_odoo_id' => $second->odoo_id]);
        self::assertSame(CheckResult::CLEAN, $this->examine('possible_duplicates')->status);
    }

    #[Test]
    public function a_payment_recorded_twice_is_a_candidate_and_a_transfer_between_own_accounts_is_not(): void
    {
        $party = $this->books->partner('Fixture Party A');
        $this->books->payment('PAY/1', '2026-03-05', '250.000', ['partner' => $party]);
        $this->books->payment('PAY/2', '2026-03-06', '250.000', ['partner' => $party]);
        $this->books->payment('PAY/3', '2026-04-06', '90.000', ['partner' => $party, 'is_internal_transfer' => true]);
        $this->books->payment('PAY/4', '2026-04-06', '90.000', ['partner' => $party, 'is_internal_transfer' => true]);
        $this->books->payment('PAY/5', '2026-05-06', '70.000', ['partner' => $party, 'memo' => 'INV/2026/00001']);
        $this->books->payment('PAY/6', '2026-05-06', '70.000', ['partner' => $party, 'memo' => 'INV/2026/00002']);

        $result = $this->examine('possible_duplicates');

        self::assertSame(['same_payment' => 1], $this->conditions($result));
        self::assertSame(['PAY/2', 'PAY/1'], [$result->evidence[0]['reference'], $result->evidence[0]['other_reference']]);
        self::assertSame('payment', $result->evidence[0]['link']['type']);
    }

    /** Both accounts hold a bill 1,001 from a supplier 1,000. They are not each other's copy. */
    #[Test]
    public function two_odoo_accounts_never_make_a_pair(): void
    {
        $other = (new MirroredBooks($this->other))->readEverything();

        foreach ([$this->books, $other] as $books) {
            $party = $books->partner('Fixture Party A', ['odoo_id' => 77]);
            $books->bill('BILL/2026/00001', '2026-03-05', ['partner' => $party, 'untaxed' => '250.000', 'ref' => 'SUP-7']);
        }

        self::assertSame(CheckResult::CLEAN, $this->examine('possible_duplicates', [$this->home, $this->other])->status);
    }

    // ─── Numbering ───

    #[Test]
    public function a_number_nobody_holds_is_reported_against_the_document_after_it(): void
    {
        foreach (['00001', '00002', '00005', '00006'] as $number) {
            $this->books->invoice('INV/2026/'.$number, '2026-03-05');
        }

        $result = $this->examine('document_numbering');

        self::assertSame(['numbers_missing' => 1], $this->conditions($result));
        self::assertSame('INV/2026/00005', $result->evidence[0]['reference']);
        self::assertSame(2, $result->evidence[0]['missing']);
        self::assertSame(
            ['2', 'INV/2026/00003', 'INV/2026/00004', 'INV/2026/00002'],
            array_column($result->evidence[0]['values'], 'value'),
        );
    }

    /** Whatever took the number: a draft, a cancelled document, or an entry in the same journal. */
    #[Test]
    public function a_number_held_by_any_record_at_all_is_not_missing(): void
    {
        $this->books->invoice('INV/2026/00001', '2026-03-05');
        $this->books->invoice('INV/2026/00002', '2026-03-05', ['state' => 'draft']);
        $this->books->invoice('INV/2026/00003', '2026-03-05', ['state' => 'cancel']);
        $this->books->entry('INV/2026/00004', '2026-03-05', [
            [$this->books->account('asset_cash', 'Fixture bank'), '1.000', '0'],
            [$this->books->account('income', 'Fixture sales'), '0', '1.000'],
        ], ['journal' => 'sale']);
        $this->books->invoice('INV/2026/00005', '2026-03-05');

        self::assertSame(CheckResult::CLEAN, $this->examine('document_numbering')->status);
    }

    #[Test]
    public function a_deleted_document_is_told_apart_from_a_number_never_used(): void
    {
        foreach (['00001', '00002', '00004'] as $number) {
            $this->books->invoice('INV/2026/'.$number, '2026-03-05');
        }
        $this->books->invoice('INV/2026/00003', '2026-03-05', ['removed_at' => now()]);

        $values = $this->examine('document_numbering')->evidence[0]['values'];

        self::assertSame('1', end($values)['value']);
        self::assertStringContainsString('deleted in Odoo', end($values)['label']);
    }

    #[Test]
    public function each_journal_and_each_prefix_is_a_series_of_its_own(): void
    {
        foreach (['INV/2025/00007', 'INV/2025/00008', 'INV/2025/00009', 'INV/2026/00001', 'INV/2026/00002', 'INV/2026/00003'] as $name) {
            $this->books->invoice($name, '2026-01-05');
        }
        // Three bills in another journal, and two names that only happen to end in a digit.
        foreach (['BILL/2026/00001', 'BILL/2026/00002', 'BILL/2026/00003'] as $name) {
            $this->books->bill($name, '2026-01-05');
        }
        $legs = [[$this->books->account('asset_cash', 'Fixture bank'), '1.000', '0'], [$this->books->account('income', 'Fixture sales'), '0', '1.000']];
        $this->books->entry('Opening balance 2024', '2026-01-05', $legs);
        $this->books->entry('Opening balance 2026', '2026-01-05', $legs);

        self::assertSame(CheckResult::CLEAN, $this->examine('document_numbering')->status);
    }

    /** The document before the gap may be dated long before the period, or after it. */
    #[Test]
    public function a_number_held_outside_the_period_still_counts_as_held(): void
    {
        $this->books->invoice('INV00001', '2025-11-05');
        $this->books->invoice('INV00003', '2026-03-05');
        $this->books->invoice('INV00002', '2026-07-05');

        self::assertSame(CheckResult::CLEAN, $this->examine('document_numbering')->status);
    }

    #[Test]
    public function a_missing_number_is_not_claimed_while_odoo_is_still_being_read(): void
    {
        foreach (['00001', '00002', '00005'] as $number) {
            $this->books->invoice('INV/2026/'.$number, '2026-03-05');
        }
        DB::table('sync_checkpoints')->where('step_key', 'accounting_entries')->update(['backfill_complete' => false]);

        self::assertSame(CheckResult::OUTSIDE_COVERAGE, $this->examine('document_numbering')->code);
    }

    /** Eight documents, seven gaps: one cause, and one finding for whoever has to look for it. */
    #[Test]
    public function a_series_broken_all_the_way_through_is_one_finding_beside_the_single_gap_of_another(): void
    {
        foreach (range(2, 16, 2) as $number) {
            $this->books->invoice(sprintf('INV/2026/%05d', $number), '2026-0'.(1 + intdiv($number, 5)).'-05');
        }
        foreach (['00001', '00002', '00004'] as $number) {
            $this->books->bill('BILL/2026/'.$number, '2026-03-05');
        }

        $result = $this->examine('document_numbering');
        $rows = array_column($result->evidence, null, 'condition');

        self::assertSame(['numbers_missing' => 1, 'series_often_broken' => 1], $this->conditions($result));
        self::assertSame('BILL/2026/00004', $rows['numbers_missing']['reference']);
        self::assertSame('INV/2026/', $rows['series_often_broken']['reference']);
        self::assertSame(['7', '7', '8', 'INV/2026/00002', 'INV/2026/00016'], array_column($rows['series_often_broken']['values'], 'value'));

        // The same series, asked about one month, is still the same finding.
        $march = $this->examine('document_numbering', from: '2026-03-01', to: '2026-03-31');
        self::assertSame(
            $rows['series_often_broken']['identity'],
            array_column($march->evidence, null, 'condition')['series_often_broken']['identity'],
        );
    }

    /** A number in the middle of a name, or a prefix used once, is no series and is not called sound. */
    #[Test]
    public function a_document_outside_every_series_is_counted_and_not_judged(): void
    {
        $this->books->invoice('00001/2026', '2026-03-05');
        $this->books->invoice('00004/2026', '2026-03-05');
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('document_numbering')->code);

        foreach (['00001', '00002', '00003'] as $number) {
            $this->books->bill('BILL/2026/'.$number, '2026-03-05');
        }
        $result = $this->examine('document_numbering');

        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertSame(3, $result->examined);
        self::assertSame(2, $result->unjudged[0]['count']);
    }

    #[Test]
    public function two_posted_records_with_one_number_are_found(): void
    {
        foreach (['00001', '00002', '00002', '00003'] as $number) {
            $this->books->invoice('INV/2026/'.$number, '2026-03-05');
        }

        self::assertSame(['number_used_twice' => 1], $this->conditions($this->examine('document_numbering')));
    }
}
