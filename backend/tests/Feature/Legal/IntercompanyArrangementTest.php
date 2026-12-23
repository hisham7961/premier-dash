<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\TestCase;

/**
 * What two related parties agreed: its terms, what happened under it, and the papers behind it.
 */
final class IntercompanyArrangementTest extends TestCase
{
    use HoldsAgreements;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithAgreements();
    }

    #[Test]
    public function a_loan_without_rate_evidence_is_review_required(): void
    {
        $loan = $this->agree('loan');
        $seen = $this->ask($this->both, 'GET', $this->agreements((string) $loan).'?from=2026-01-01&to=2026-01-31')->assertOk()->json('data');

        self::assertSame('review_required', $seen['status']);
        self::assertSame(['contract', 'rate_benchmark'], $seen['missing']);
        self::assertSame(
            ['there_is_no_contract_on_file', 'nothing_shows_a_stranger_would_pay_that_rate', 'its_price_has_no_approved_workpaper'],
            array_column($seen['reasons'], 'key'),
        );

        // The figure is given all the same, and it says that it was worked out and how.
        self::assertSame(['estimated', '424.658', 'KWD'], [$seen['worked_out']['total']['state'], $seen['worked_out']['total']['value'], $seen['worked_out']['total']['currency']]);
        self::assertStringContainsString('5% a year', $seen['worked_out']['total']['basis']);
        self::assertSame('100000.000', $seen['worked_out']['outstanding']['value']);

        $this->attach($loan, 'contract', $this->paperOf($this->entity));
        $seen = $this->attach($loan, 'rate_benchmark', $this->paperOf($this->entity, 'What a bank would charge'));

        self::assertSame([], $seen['missing']);
        self::assertSame('review_required', $seen['status'], 'the papers are there and nobody qualified has accepted the price');
        self::assertSame(['its_price_has_no_approved_workpaper'], array_column($seen['reasons'], 'key'));
    }

    /** A paper the other side keeps does not fill a gap in this entity's own file. */
    #[Test]
    public function each_entity_answers_for_its_own_file(): void
    {
        $this->linkTheTwo();
        $loan = $this->agree('loan');
        $seen = $this->attach($loan, 'contract', $this->paperOf($this->sister, 'Their copy'), side: 'theirs');

        self::assertSame('Their copy', $seen['evidence'][0]['name']);
        self::assertContains('contract', $seen['missing']);
    }

    #[Test]
    public function money_drawn_and_repaid_changes_what_bears_interest(): void
    {
        $loan = $this->agree('loan', ['drawn_on' => null]);
        $path = $this->agreements((string) $loan).'?from=2026-01-01&to=2026-03-31';

        $before = $this->ask($this->both, 'GET', $path)->json('data.worked_out');
        self::assertSame('unavailable', $before['total']['state'], 'a loan nobody drew has no interest, and that is not an interest of nothing');

        $this->enter($loan, 'draw', '2026-01-01', '100000');
        $this->enter($loan, 'repayment', '2026-03-01', '40000');
        $after = $this->ask($this->both, 'GET', $path)->json('data.worked_out');

        self::assertSame('1063.014', $after['total']['value']);
        self::assertSame('60000.000', $after['outstanding']['value']);
        self::assertSame([['2026-01-01', '2026-02-28', 59], ['2026-03-01', '2026-03-31', 31]], array_map(
            static fn (array $one): array => [$one['from'], $one['to'], $one['days']], $after['stretches'],
        ));
    }

    /**
     * A loan that comes back late is recorded on the day it came back. What was agreed says nothing of
     * the days in between, so they bear no interest here and the figure says so.
     */
    #[Test]
    public function a_loan_may_be_repaid_after_its_last_day_and_no_interest_is_made_up_for_those_days(): void
    {
        $loan = $this->agree('loan', ['effective_to' => '2026-01-31']);
        $seen = fn (string $to): array => $this->ask($this->both, 'GET', $this->agreements((string) $loan)."?from=2026-01-01&to={$to}")->assertOk()->json('data.worked_out');
        $isSaid = static fn (array $figure): array => [
            str_contains($figure['basis'], 'still owed after the last day of the agreement'),
            str_contains($figure['basis_ar'], 'بعد آخر يوم في الاتفاق'),
        ];

        $inTime = $seen('2026-01-31');
        self::assertSame([false, false], $isSaid($inTime['total']));

        $this->enter($loan, 'repayment', '2026-02-10', '100000');

        $stillOwed = $seen('2026-02-09');
        self::assertSame($inTime['total']['value'], $stillOwed['total']['value']);
        self::assertSame([true, true], $isSaid($stillOwed['total']));
        self::assertSame('100000.000', $stillOwed['outstanding']['value']);

        $repaid = $seen('2026-02-28');
        self::assertSame($inTime['total']['value'], $repaid['total']['value']);
        self::assertSame([true, true], $isSaid($repaid['total']), 'it was owed for ten days that nothing was agreed about');
        self::assertSame('0.000', $repaid['outstanding']['value']);
    }

    #[Test]
    public function an_allocation_basis_with_no_evidence_is_review_required(): void
    {
        $shared = $this->agree('shared_expense', ['related_party_id' => null]);
        $this->enter($shared, 'pooled_cost', '2026-06-30', '100', ['shares' => [
            ['related_party_id' => null, 'quantity' => '1'], ['related_party_id' => $this->party, 'quantity' => '2'],
        ]]);
        $seen = $this->ask($this->both, 'GET', $this->agreements((string) $shared))->json('data');

        self::assertSame('review_required', $seen['status']);
        self::assertContains('nothing_shows_how_the_shares_were_counted', array_column($seen['reasons'], 'key'));

        // Every share says what it was counted from, and together they are the cost.
        $shares = $seen['entries'][0]['shares'];
        self::assertSame(['33.333', '66.667'], array_column(array_column($shares, 'amount'), 'amount'));
        self::assertSame([['1', '3', '33.33'], ['2', '3', '66.67']], array_map(static fn (array $one): array => [$one['quantity'], $one['of'], $one['percent']], $shares));
        self::assertNull($shares[0]['party'], 'this entity itself');
        self::assertSame('Synthetic Sister', $shares[1]['party']['name']);
    }

    #[Test]
    public function the_allocation_writes_nothing_to_the_ledger(): void
    {
        $this->sale('300');
        $before = $this->books();

        $shared = $this->agree('shared_expense', ['related_party_id' => null]);
        $this->enter($shared, 'pooled_cost', '2026-06-30', '100', ['shares' => [
            ['related_party_id' => null, 'quantity' => '1'], ['related_party_id' => $this->party, 'quantity' => '2'],
        ]]);
        $entry = (int) DB::table('intercompany_arrangement_entries')->value('id');
        $this->ask($this->both, 'GET', $this->agreements((string) $shared))->assertOk();
        $this->ask($this->both, 'DELETE', $this->agreements("{$shared}/entries/{$entry}"))->assertOk()->assertJsonPath('data.entries', []);

        self::assertSame($before, $this->books());
        self::assertSame(1, DB::table('audit_logs')->where('action', 'legal.intercompany_arrangement.entry_struck_out')->count());
    }

    #[Test]
    public function a_management_fee_with_no_service_evidence_is_review_required(): void
    {
        $fee = $this->agree('management_fee', ['price_basis' => 'cost_plus', 'price_rate_percent' => '10']);
        $this->enter($fee, 'price_base', '2026-03-31', '2000');
        $seen = $this->ask($this->both, 'GET', $this->agreements((string) $fee))->json('data');

        self::assertSame('review_required', $seen['status']);
        self::assertContains('nothing_shows_the_service_was_rendered', array_column($seen['reasons'], 'key'));
        self::assertContains('its_price_has_no_approved_workpaper', array_column($seen['reasons'], 'key'));
        self::assertSame(['estimated', '2200.000'], [$seen['worked_out']['total']['state'], $seen['worked_out']['total']['value']]);
    }

    /** What was mirrored and what was uploaded are one list. */
    #[Test]
    public function invoices_and_documents_stand_side_by_side(): void
    {
        $fee = $this->agree('management_fee');
        $sale = $this->sale('450.5');

        $this->attach($fee, 'contract', $this->paperOf($this->entity));
        $seen = $this->attach($fee, 'invoice', $sale, 'invoice');

        self::assertSame(['document', 'invoice'], array_column($seen['evidence'], 'what'));
        self::assertSame(['A signed paper', $this->numberOf($sale)], array_column($seen['evidence'], 'name'));
        self::assertSame('450.500', $seen['evidence'][1]['amount']['amount']);

        // Taking a paper off the agreement leaves the paper where it was.
        $this->ask($this->both, 'DELETE', $this->agreements("{$fee}/evidence/{$seen['evidence'][0]['id']}"))
            ->assertOk()->assertJsonCount(1, 'data.evidence');
        self::assertSame(1, DB::table('legal_documents')->count());

        // Without the permission to read amounts the invoice is still named.
        $row = $this->ask($this->holderOf([$this->company, $this->otherCompany], [Permissions::FINANCE_VIEW]), 'GET', $this->agreements((string) $fee))->json('data.evidence.0');
        self::assertSame([$this->numberOf($sale), null], [$row['name'], $row['amount']]);
    }

    #[Test]
    public function an_intercompany_document_is_withheld_when_the_relationship_is_revoked(): void
    {
        $link = $this->linkTheTwo();
        $fee = $this->agree('management_fee');
        $this->attach($fee, 'contract', $this->paperOf($this->sister, 'Their copy of it'), side: 'theirs');
        $seen = $this->attach($fee, 'invoice', $this->purchase('80'), 'invoice', 'theirs');

        self::assertSame([false, false], array_column($seen['evidence'], 'withheld'));

        $this->ask($this->both, 'POST', "intercompany-links/{$link}/revocation", ['because' => 'It is no longer needed.'])->assertOk();
        $after = $this->ask($this->both, 'GET', $this->agreements((string) $fee))->assertOk()->json('data');

        // The rows are still there, in the same shape, and say nothing of what they were.
        self::assertSame([true, true], array_column($after['evidence'], 'withheld'));
        self::assertSame(array_keys($seen['evidence'][0]), array_keys($after['evidence'][0]));
        self::assertSame(['document', 'invoice'], array_column($after['evidence'], 'what'));

        foreach (['target_id', 'name', 'name_ar', 'reference', 'on', 'amount', 'note'] as $field) {
            self::assertSame([null, null], array_column($after['evidence'], $field), "{$field} is still told");
        }

        self::assertStringNotContainsString('Their copy of it', (string) json_encode($after));

        // And no more of their papers can be attached.
        $this->ask($this->both, 'POST', $this->agreements("{$fee}/evidence"), [
            'purpose' => 'other', 'side' => 'theirs', 'what' => 'document', 'id' => $this->paperOf($this->sister, 'Another'),
        ])->assertStatus(422)->assertJsonPath('problems', ['the_other_side_is_not_open']);
    }

    /** Somebody who holds one entity sees that there is a paper and not what it is. */
    #[Test]
    public function a_reader_who_holds_one_side_sees_the_same_withheld_row(): void
    {
        $this->linkTheTwo();
        $fee = $this->agree('management_fee');
        $this->attach($fee, 'contract', $this->paperOf($this->sister, 'Their copy of it'), side: 'theirs');

        $row = $this->ask($this->holderOf([$this->company]), 'GET', $this->agreements((string) $fee))->json('data.evidence.0');

        self::assertTrue($row['withheld']);
        self::assertNull($row['name']);
    }

    /** Each permission opens its own part and no other. */
    #[Test]
    public function a_name_an_amount_and_an_estimate_are_each_withheld_by_their_own_permission(): void
    {
        $loan = $this->agree('loan');
        $read = fn (array $without): array => $this->ask($this->holderOf([$this->company, $this->otherCompany], $without), 'GET', $this->agreements((string) $loan).'?from=2026-01-01&to=2026-01-31')->json('data');

        $noNames = $read([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $noAmounts = $read([Permissions::FINANCE_VIEW]);
        $noEstimates = $read([Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);

        self::assertSame([null, '100000.000', '424.658'], [$noNames['party']['name'], $noNames['terms']['principal']['amount'], $noNames['worked_out']['total']['value']]);
        self::assertSame([null, null, true], [$noAmounts['terms']['principal'], $noAmounts['entries'][0]['amount'], $noAmounts['amounts_withheld']]);
        self::assertSame(['unavailable', 'not_permitted', []], [$noEstimates['worked_out']['total']['state'], $noEstimates['worked_out']['total']['reason'], $noEstimates['worked_out']['stretches']]);
        self::assertSame('Synthetic Sister', $noEstimates['party']['name']);
    }

    /** Whoever typed it often named the other side in it, so it goes by the rule for that name wherever it stands. */
    #[Test]
    public function what_an_agreement_is_called_is_told_to_whoever_may_be_told_who_it_is_with(): void
    {
        $loan = $this->agree('loan', ['title' => 'Loan from Synthetic Sister']);
        $this->agree('shared_expense', ['title' => 'One floor for everybody', 'related_party_id' => null]);
        $files = "entities/{$this->entity->id}/transfer-pricing";
        $file = (int) $this->ask($this->both, 'POST', $files, [
            'intercompany_arrangement_id' => $loan, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31',
        ])->assertCreated()->json('data.id');

        $read = fn (User $reader, string $path): array => $this->ask($reader, 'GET', $path)->assertOk()->json('data');
        $called = static fn (array $rows): array => array_column($rows, 'title', 'kind');
        $noNames = $this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        // May see names, and does not hold the entity of the owner's own that the loan is from.
        $oneSide = $this->holderOf([$this->company]);

        foreach ([$this->agreements(), "arrangements?entities={$this->entity->id}"] as $list) {
            self::assertEquals(['loan' => 'Loan from Synthetic Sister', 'shared_expense' => 'One floor for everybody'], $called($read($this->both, $list)), $list);
            self::assertEquals(['loan' => null, 'shared_expense' => null], $called($read($noNames, $list)), $list);
            // A cost that several share is with nobody in particular.
            self::assertEquals(['loan' => null, 'shared_expense' => 'One floor for everybody'], $called($read($oneSide, $list)), $list);
        }

        foreach ([$noNames, $oneSide] as $reader) {
            $page = $read($reader, $this->agreements((string) $loan));
            $paper = $read($reader, "{$files}/{$file}");

            self::assertSame(['loan', null, true, null], [$page['kind'], $page['title'], $page['title_withheld'], $page['party']['name']]);
            self::assertSame(['id' => $loan, 'title' => null, 'title_withheld' => true], $paper['arrangement']);
            self::assertStringNotContainsString('Synthetic Sister', (string) json_encode([$page, $paper, $read($reader, $files)]));
        }

        self::assertSame(['id' => $loan, 'title' => 'Loan from Synthetic Sister', 'title_withheld' => false], $read($this->both, "{$files}/{$file}")['arrangement']);

        // What somebody is not told stays as it is when they correct the rest.
        $this->ask($noNames, 'PATCH', $this->agreements((string) $loan), ['annual_rate_percent' => '6'])->assertOk()->assertJsonPath('data.title', null);
        self::assertSame('Loan from Synthetic Sister', $read($this->both, $this->agreements((string) $loan))['title']);
    }

    #[Test]
    public function what_does_not_fit_the_agreement_is_refused_with_its_reason(): void
    {
        $refused = function (string $path, array $body, string $why): void {
            $answer = $this->ask($this->both, 'POST', $this->agreements($path), $body)->assertStatus(422);

            self::assertContains($why, $answer->json('problems'));
            self::assertNotSame($answer->json('details.0.en'), $answer->json('details.0.ar'));
            self::assertNotContains($why, array_column($answer->json('details'), 'en'), 'the reason has no sentence');
        };

        $refused('', $this->termsOf('loan', ['related_party_id' => null]), 'choose_who_it_is_with');
        $refused('', $this->termsOf('loan', ['related_party_id' => 999999]), 'the_party_is_not_on_the_register');
        $refused('', $this->termsOf('loan', ['annual_rate_percent' => null]), 'fill_in_the_terms_of_this_kind');
        $refused('', $this->termsOf('royalty', ['price_rate_percent' => null]), 'a_percentage_goes_with_a_price_that_is_one');
        $refused('', $this->termsOf('management_fee', ['price_basis' => 'fixed']), 'a_percentage_goes_with_a_price_that_is_one');
        $refused('', $this->termsOf('dividend', ['payable_on' => '2026-04-01']), 'it_is_paid_before_it_is_declared');
        $refused('', $this->termsOf('dividend', ['shareholding_fact_id' => 999999]), 'the_shareholding_is_not_on_this_entity_s_record');

        $loan = $this->agree('loan', ['effective_to' => '2026-12-31']);
        $entry = static fn (string $kind, string $on, string $amount): array => ['kind' => $kind, 'entry_on' => $on, 'amount' => $amount];

        $refused("{$loan}/entries", $entry('fixed_fee', '2026-02-01', '10'), 'this_is_not_recorded_under_that_kind');
        $refused("{$loan}/entries", $entry('draw', '2027-02-01', '10'), 'it_is_outside_the_dates_of_the_agreement');
        $refused("{$loan}/entries", $entry('repayment', '2025-12-31', '10'), 'it_is_outside_the_dates_of_the_agreement');
        $refused("{$loan}/entries", $entry('repayment', '2026-02-01', '100000.001'), 'more_is_repaid_than_was_owed');
        $refused("{$loan}/entries", $entry('draw', '2026-02-01', '0.001'), 'more_is_drawn_than_was_agreed');

        // Repaid in full in June, so a sum repaid in March would leave less than nothing in June.
        $this->enter($loan, 'repayment', '2026-06-01', '100000');
        $refused("{$loan}/entries", $entry('repayment', '2026-03-01', '1'), 'more_is_repaid_than_was_owed');
        $this->ask($this->both, 'PATCH', $this->agreements((string) $loan), ['effective_from' => '2026-05-31'])
            ->assertStatus(422)->assertJsonPath('problems', ['something_was_recorded_outside_those_dates']);

        // An end that comes before money was drawn is refused. One that comes before it was repaid says it came back late.
        $later = $this->agree('loan', ['drawn_on' => null]);
        $this->enter($later, 'draw', '2026-03-01', '100');
        $this->enter($later, 'repayment', '2026-06-01', '100');
        $this->ask($this->both, 'PATCH', $this->agreements((string) $later), ['effective_to' => '2026-02-28'])
            ->assertStatus(422)->assertJsonPath('problems', ['something_was_recorded_outside_those_dates']);
        $this->ask($this->both, 'PATCH', $this->agreements((string) $later), ['effective_to' => '2026-05-31'])->assertOk();

        $shared = $this->agree('shared_expense');
        $refused("{$shared}/entries", $entry('pooled_cost', '2026-02-01', '10'), 'say_who_shares_it_and_how_much');
        $refused("{$shared}/entries", [...$entry('pooled_cost', '2026-02-01', '10'), 'shares' => [
            ['related_party_id' => null, 'quantity' => '1'], ['related_party_id' => null, 'quantity' => '1'],
        ]], 'somebody_is_listed_twice');

        $paper = $this->paperOf($this->entity);
        $this->attach($shared, 'contract', $paper);
        $refused("{$shared}/evidence", ['purpose' => 'contract', 'side' => 'ours', 'what' => 'document', 'id' => $paper], 'it_is_already_there_for_that');
        $refused("{$shared}/evidence", ['purpose' => 'contract', 'side' => 'ours', 'what' => 'document', 'id' => $this->paperOf($this->sister)], 'the_paper_is_not_in_that_file');
        $refused("{$shared}/withholding", ['paid_on' => '2026-06-01', 'gross' => '10'], 'nothing_is_paid_across_a_border_under_it');
    }

    /** With the two linked, a row of theirs is a paper only if it is between the two. */
    #[Test]
    public function what_the_other_side_did_with_somebody_else_cannot_be_attached(): void
    {
        $this->linkTheTwo();
        $fee = $this->agree('management_fee');
        $elsewhere = $this->document($this->party('SA', 'Somebody else', of: $this->otherCompany), type: 'in_invoice', of: $this->otherCompany);

        $this->ask($this->both, 'POST', $this->agreements("{$fee}/evidence"), [
            'purpose' => 'invoice', 'side' => 'theirs', 'what' => 'invoice', 'id' => $elsewhere,
        ])->assertStatus(422)->assertJsonPath('problems', ['the_paper_is_not_in_that_file']);
    }

    #[Test]
    public function correcting_the_terms_says_what_was_changed_and_not_the_figures(): void
    {
        $loan = $this->agree('loan');
        $this->ask($this->both, 'PATCH', $this->agreements((string) $loan), ['annual_rate_percent' => '6.25', 'title' => 'The same loan'])
            ->assertOk()->assertJsonPath('data.terms.annual_rate_percent', '6.2500')->assertJsonPath('data.kind', 'loan');

        $trail = (string) DB::table('audit_logs')->where('action', 'legal.intercompany_arrangement.amended')->value('context');
        self::assertStringContainsString('annual_rate_percent', $trail);
        self::assertStringNotContainsString('6.25', $trail);
    }

    #[Test]
    public function only_somebody_who_may_and_only_in_their_own_entity(): void
    {
        $loan = $this->agree('loan');

        $this->ask($this->reader, 'GET', $this->agreements())->assertOk()->assertJsonPath('data.0.id', $loan);
        $this->ask($this->reader, 'POST', $this->agreements(), $this->termsOf('loan'))->assertForbidden();
        $this->ask($this->reader, 'POST', $this->agreements("{$loan}/withholding"), ['paid_on' => '2026-06-01', 'gross' => '10'])->assertForbidden();

        // The same agreement asked for through the other entity is not there.
        $this->ask($this->both, 'GET', "entities/{$this->sister->id}/arrangements/{$loan}?companies={$this->otherCompany->id}")->assertNotFound();
        $this->ask($this->both, 'PATCH', "entities/{$this->sister->id}/arrangements/{$loan}?companies={$this->otherCompany->id}", ['title' => 'Mine'])->assertNotFound();
        $this->ask($this->holderOf([$this->otherCompany]), 'GET', $this->agreements((string) $loan))->assertNotFound();
    }
}
