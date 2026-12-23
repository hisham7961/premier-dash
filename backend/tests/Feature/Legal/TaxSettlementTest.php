<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\DomainCoverage;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\KeepsBooks;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What was paid to an authority, what was asked back, and what is left between them.
 *
 * The figures of every case are small enough to check by hand, and each says what it would read if
 * the two kinds of "tax paid" were taken for one.
 */
final class TaxSettlementTest extends TestCase
{
    use BuildsASale, KeepsBooks, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-05-10 09:00:00', 'Asia/Kuwait'));
        $this->openTheBooks();
        $this->booksRead($this->book, '2026-05-09 22:00:00');
        // 1,000 sold at 5 per cent: 50 is owed. All of what suppliers charged may be recovered.
        $this->vatRate('5', more: ['publish' => false]);
        $this->vatRate('100', ['basis' => RateBasis::INPUT_TAX], key: 'vat.recovery');
        $this->sold('1000.000', tax: '50.000');
        $this->clerk = $this->userWith([
            P::LEGAL_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE, P::TAX_PREPARE_CALCULATIONS,
        ], [(int) $this->book->id]);
    }

    // ── What is left ──────────────────────────────────────────────────────────────────

    #[Test]
    public function what_is_owed_is_what_is_due_less_what_was_paid_to_the_authority(): void
    {
        $this->pay('30.000')->assertCreated();

        $row = $this->balance();
        self::assertSame(['worked_out', '50.000', '30.000', '20.000'], [
            $row['basis'], $row['due']['value'], $row['paid']['value'], $row['outstanding']['value'],
        ]);
        self::assertSame('estimated', $row['outstanding']['state']);

        $this->pay('20.000', ['paid_on' => '2026-04-29', 'reference' => 'FIX-PAY-2'])->assertCreated();
        self::assertSame('0.000', $this->balance()['outstanding']['value']);
    }

    /** Nobody recorded a payment. That is not the same as nobody having paid. */
    #[Test]
    public function with_nothing_recorded_paid_is_not_nought(): void
    {
        $row = $this->balance();

        self::assertSame(['unavailable', null, Unavailable::NOBODY_RECORDED_IT], [$row['paid']['state'], $row['paid']['value'], $row['paid']['reason']]);
        self::assertSame(['estimated', '50.000'], [$row['outstanding']['state'], $row['outstanding']['value']]);
        self::assertStringContainsString('No payment is recorded here', $row['outstanding']['basis']);
        self::assertStringContainsString('لا يوجد هنا سداد مسجَّل', $row['outstanding']['basis_ar']);
    }

    /** The tax on a purchase is taken off inside the return. It is no payment to anybody but the supplier. */
    #[Test]
    public function the_tax_suppliers_charged_is_never_taken_for_a_payment(): void
    {
        $this->bought('400.000', [['recoverable', '20.000']]);

        $row = $this->balance();

        // 50 on sales less 20 on purchases is due. Read as a payment too, the 20 would leave 10.
        self::assertSame(['30.000', null, '30.000'], [$row['due']['value'], $row['paid']['value'], $row['outstanding']['value']]);

        $this->pay('30.000')->assertCreated();
        self::assertSame('20.000', $this->position()['figures']['tax_paid']->money()->toResponseString());
        self::assertSame('0.000', $this->balance()['outstanding']['value']);
    }

    /** A credit note from a supplier lowers what the supplier charged. No authority gave anything back. */
    #[Test]
    public function a_suppliers_credit_note_is_no_refund_from_an_authority(): void
    {
        $this->bought('400.000', [['recoverable', '20.000']]);
        $this->bought('100.000', [['recoverable', '5.000']], type: 'in_refund');

        $row = $this->balance();

        self::assertSame('35.000', $row['due']['value']);
        self::assertSame([null, null], [$row['given_back']['value'], $row['awaited']['value']]);
        self::assertSame('35.000', $row['outstanding']['value']);
    }

    #[Test]
    public function a_payment_in_another_currency_counts_at_the_rate_of_the_day_it_was_made(): void
    {
        $this->exchange('AED', '12', '2026-04-20');
        $this->exchange('AED', '20', '2026-04-28');

        // 240 at 12 to one, and not at the 20 of a week later.
        $this->pay('240.00', ['currency' => 'AED', 'paid_on' => '2026-04-20'])->assertCreated();

        $row = $this->balance();
        self::assertSame(['20.000', '30.000'], [$row['paid']['value'], $row['outstanding']['value']]);
    }

    #[Test]
    public function a_payment_that_cannot_be_converted_leaves_no_balance_and_names_the_rate(): void
    {
        $this->pay('240.00', ['currency' => 'AED'])->assertCreated();

        $row = $this->balance();

        foreach (['paid', 'outstanding'] as $figure) {
            self::assertSame([null, Unavailable::MISSING_EXCHANGE_RATE], [$row[$figure]['value'], $row[$figure]['reason']], $figure);
        }
    }

    #[Test]
    public function each_tax_place_and_period_has_a_balance_of_its_own(): void
    {
        $this->pay('10.000', ['period_from' => '2025-10-01', 'period_to' => '2025-12-31', 'reference' => 'FIX-LAST'])->assertCreated();
        $this->pay('7.000', ['tax' => TaxDomain::PAYROLL, 'reference' => 'FIX-WAGES'])->assertCreated();

        // The quarter asked about is owed whole: neither payment was made of it.
        self::assertSame(['50.000', null], [$this->balance()['outstanding']['value'], $this->balance()['paid']['value']]);

        $wages = $this->balance(TaxDomain::PAYROLL);
        self::assertSame(['7.000', null, null], [$wages['paid']['value'], $wages['due']['value'], $wages['outstanding']['value']]);
        self::assertSame(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, $wages['outstanding']['reason']);

        $last = $this->balance(from: '2025-10-01', to: '2025-12-31');
        self::assertSame(['2025-10-01', '10.000'], [$last['period']['from'], $last['paid']['value']]);
    }

    // ── A payment on record ───────────────────────────────────────────────────────────

    #[Test]
    public function a_payment_keeps_what_was_paid_when_with_which_reference_and_its_paper(): void
    {
        $paper = $this->paper($this->entity);
        $this->pay('30.000', ['document_id' => $paper->id, 'note' => 'Paid at the counter.'])->assertCreated();

        $row = $this->register()['payments'][0];

        self::assertSame(['30.000', 'KWD', '2026-04-20', 'FIX-PAY-1', $paper->id, 'Paid at the counter.', false], [
            $row['amount'], $row['currency'], $row['paid_on'], $row['reference'], $row['paper']['id'], $row['note'], $row['paper']['withheld'],
        ]);
        self::assertSame($this->clerk->signInLabel(), $row['recorded_by']);
        self::assertSame(1, AuditLog::query()->where('action', TaxSettlements::PAID)->count());
    }

    /** Somebody's word is kept and told, and takes nothing off what is owed until something shows it. */
    #[Test]
    public function a_payment_without_a_paper_is_told_beside_the_balance_and_not_taken_off_it(): void
    {
        $id = $this->pay('30.000', ['document_id' => null])->assertCreated()->json('data.id');
        $row = $this->balance();
        self::assertSame([null, '30.000', '50.000', false], [$row['paid']['value'], $row['said_paid']['value'], $row['outstanding']['value'], $this->register()['payments'][0]['counts']]);

        $this->ask('POST', "tax-payments/{$id}/document", ['document_id' => $this->paper($this->entity)->id])->assertNoContent();
        $row = $this->balance();
        self::assertSame(['30.000', null, '20.000'], [$row['paid']['value'], $row['said_paid'], $row['outstanding']['value']]);
    }

    #[Test]
    public function whoever_may_not_see_what_is_owed_records_no_payment_of_it(): void
    {
        $this->clerk = $this->userWith([P::LEGAL_VIEW, P::FINANCE_VIEW, P::TAX_PREPARE_CALCULATIONS], [(int) $this->book->id]);

        $this->pay('30.000')->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_what_is_owed']);
        self::assertSame(0, LegalTaxPayment::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_paper_that_came_later_is_added_once(): void
    {
        $id = $this->pay('30.000', ['document_id' => null])->assertCreated()->json('data.id');
        self::assertNull($this->register()['payments'][0]['paper']);

        $paper = $this->paper($this->entity);
        $this->ask('POST', "tax-payments/{$id}/document", ['document_id' => $paper->id])->assertNoContent();
        self::assertSame($paper->id, $this->register()['payments'][0]['paper']['id']);

        $this->ask('POST', "tax-payments/{$id}/document", ['document_id' => $this->paper($this->entity)->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['has_a_paper']);
    }

    #[Test]
    public function one_payment_written_down_twice_counts_once(): void
    {
        $this->pay('30.000')->assertCreated();
        $this->pay('30.000', ['reference' => ' fix-pay-1 '])->assertUnprocessable()->assertJsonPath('problems', ['already_recorded']);

        self::assertSame('20.000', $this->balance()['outstanding']['value']);
    }

    #[Test]
    public function one_recorded_wrongly_comes_off_and_stays_readable(): void
    {
        $id = $this->pay('30.000')->assertCreated()->json('data.id');

        $this->ask('DELETE', "tax-payments/{$id}", ['reason' => 'too short'])->assertUnprocessable();
        $this->ask('DELETE', "tax-payments/{$id}", ['reason' => 'It was another company\'s payment.'])->assertNoContent();

        self::assertSame([], $this->register()['payments']);
        self::assertNull($this->balance()['paid']['value']);

        $row = LegalTaxPayment::query()->withoutGlobalScopes()->findOrFail($id);
        self::assertSame(['30.000000', $this->clerk->id, 'It was another company\'s payment.'], [$row->amount, $row->withdrawn_by, $row->withdrawal_reason]);

        $this->ask('DELETE', "tax-payments/{$id}", ['reason' => 'It was another company\'s payment.'])->assertStatus(409);
        // The same payment may be put back, now that the first is off.
        $this->pay('30.000')->assertCreated();
    }

    #[Test]
    public function what_cannot_have_been_paid_is_refused_and_says_why(): void
    {
        $elsewhere = Jurisdiction::query()->create(['level' => 'country', 'code' => 'SA', 'country_code' => 'SA', 'name' => 'Another country', 'name_ar' => 'دولة أخرى']);
        $authority = LegalAuthority::query()->create(['jurisdiction_id' => $elsewhere->id, 'code' => 'FIX', 'kind' => 'tax', 'name' => 'Fixture authority', 'name_ar' => 'جهة اختبارية']);
        $stranger = $this->paper($this->anotherEntity());

        foreach ([
            'in_the_future' => ['paid_on' => '2026-05-11'],
            'authority_of_another_place' => ['authority_id' => $authority->id],
            'unknown_paper' => ['document_id' => $stranger->id],
            'not_an_amount' => ['amount' => '0'],
            'more_decimals_than_the_currency_has' => ['amount' => '1.0001'],
            'not_these_books' => ['company_id' => $this->aStrangersBooks()],
        ] as $problem => $with) {
            $refused = $this->pay($with['amount'] ?? '30.00', $with)->assertUnprocessable()->assertJsonPath('problems', [$problem]);
            self::assertNotSame('', (string) $refused->json('details.0.ar'), $problem);
        }

        $this->pay('30.000', ['reference' => ''])->assertUnprocessable()->assertJsonValidationErrors('reference');
        self::assertSame(0, LegalTaxPayment::query()->withoutGlobalScopes()->count());
    }

    /** The register is what was relied on, so the database keeps it whatever the code does. */
    #[Test]
    public function the_database_keeps_a_payment_and_a_step_as_they_were_recorded(): void
    {
        $id = $this->pay('30.000')->assertCreated()->json('data.id');
        $claim = $this->claim('15.000')->assertCreated()->json('data.id');

        foreach ([
            ['legal_tax_payments', $id, ['amount' => '3.000']],
            ['legal_tax_payments', $id, ['paid_on' => '2026-04-01']],
            ['legal_tax_payments', $id, ['period_to' => '2026-06-30']],
            ['legal_tax_refund_claims', $claim, ['amount' => '99.000']],
        ] as [$table, $row, $change]) {
            $this->assertKept(static fn () => DB::table($table)->where('id', $row)->update($change), 'is kept as it was recorded');
        }

        $this->assertKept(static fn () => DB::table('legal_tax_refund_steps')->where('claim_id', $claim)->update(['state' => 'received', 'amount' => '15']), 'is kept as it was recorded');
        $this->assertKept(static fn () => DB::table('legal_tax_payments')->where('id', $id)->update(['withdrawn_at' => now()]), 'legal_tax_payments_withdrawal_says_why');
    }

    // ── A refund ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_refund_is_followed_from_being_asked_for_to_the_money_arriving(): void
    {
        $this->pay('80.000')->assertCreated();
        self::assertSame('-30.000', $this->balance()['outstanding']['value']);

        $claim = $this->claim('30.000')->assertCreated()->assertJsonPath('data.state', LegalTaxRefundStep::PREPARED)->json('data.id');
        // Nobody has been asked yet, so nothing is awaited.
        self::assertNull($this->balance()['awaited']['value']);

        $this->step($claim, 'claimed', '2026-04-22', ['reference' => 'FIX-CLAIM'])->assertCreated();
        self::assertSame('30.000', $this->balance()['awaited']['value']);

        $this->step($claim, 'queried', '2026-04-25', ['note' => 'They want the invoices.'])->assertCreated();
        $this->step($claim, 'claimed', '2026-04-27')->assertCreated();
        $this->step($claim, 'agreed', '2026-05-02', ['amount' => '28.000'])->assertCreated();
        self::assertSame('28.000', $this->balance()['awaited']['value']);

        $this->step($claim, 'received', '2026-05-05', ['amount' => '10.000', 'document_id' => $this->paper($this->entity)->id])->assertCreated();
        $row = $this->balance();
        self::assertSame(['10.000', '18.000', '-20.000'], [$row['given_back']['value'], $row['awaited']['value'], $row['outstanding']['value']]);

        $this->step($claim, 'received', '2026-05-08', ['amount' => '18.000'])->assertCreated();
        $row = $this->balance();
        self::assertSame(['28.000', null, '-2.000'], [$row['given_back']['value'], $row['awaited']['value'], $row['outstanding']['value']]);

        $told = $this->register()['claims'][0];
        self::assertSame(['prepared', 'claimed', 'queried', 'claimed', 'agreed', 'received', 'received'], array_column($told['steps'], 'state'));
        self::assertSame('received', $told['state']);
        self::assertSame('FIX-CLAIM', $told['steps'][1]['reference']);
        self::assertFalse($told['steps'][5]['paper']['withheld']);
    }

    #[Test]
    public function a_claim_that_was_refused_or_dropped_is_awaited_no_more_and_says_why(): void
    {
        $claim = $this->claim('30.000')->assertCreated()->json('data.id');
        $this->step($claim, 'claimed', '2026-04-22')->assertCreated();

        $this->step($claim, 'refused', '2026-04-25')->assertUnprocessable()->assertJsonPath('problems', ['no_reason']);
        $this->step($claim, 'refused', '2026-04-25', ['note' => 'Out of time, they say.'])->assertCreated();
        self::assertNull($this->balance()['awaited']['value']);

        // An objection asks again, and what was refused is awaited once more.
        $this->step($claim, 'claimed', '2026-04-28')->assertCreated();
        self::assertSame('30.000', $this->balance()['awaited']['value']);

        $this->step($claim, 'dropped', '2026-05-01', ['note' => 'Not worth pursuing.'])->assertCreated();
        self::assertNull($this->balance()['awaited']['value']);
        $this->step($claim, 'claimed', '2026-05-02')->assertUnprocessable()->assertJsonPath('problems', ['not_a_step_from_here']);
    }

    #[Test]
    public function a_step_out_of_turn_out_of_time_or_beyond_the_claim_is_refused(): void
    {
        $claim = $this->claim('30.000')->assertCreated()->json('data.id');

        $this->step($claim, 'received', '2026-04-22', ['amount' => '30.000'])->assertUnprocessable()->assertJsonPath('problems', ['not_a_step_from_here']);
        $this->step($claim, 'claimed', '2026-04-22')->assertCreated();
        $this->step($claim, 'agreed', '2026-04-21', ['amount' => '30.000'])->assertUnprocessable()->assertJsonPath('problems', ['before_the_last_step']);
        $this->step($claim, 'agreed', '2026-05-11', ['amount' => '30.000'])->assertUnprocessable()->assertJsonPath('problems', ['in_the_future']);
        $this->step($claim, 'agreed', '2026-04-25')->assertUnprocessable()->assertJsonPath('problems', ['no_amount']);
        $this->step($claim, 'queried', '2026-04-25', ['amount' => '1.000'])->assertUnprocessable()->assertJsonPath('problems', ['no_amount_belongs_here']);
        $this->step($claim, 'agreed', '2026-04-25', ['amount' => '30.010'])->assertUnprocessable()->assertJsonPath('problems', ['more_than_was_claimed']);

        $this->step($claim, 'received', '2026-04-25', ['amount' => '20.000'])->assertCreated();
        $this->step($claim, 'received', '2026-04-26', ['amount' => '10.010'])->assertUnprocessable()->assertJsonPath('problems', ['more_than_was_claimed']);
        self::assertSame(3, LegalTaxRefundStep::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_claim_names_the_letters_about_it_and_only_this_entitys(): void
    {
        $theirs = $this->letters($this->anotherEntity());
        $this->claim('30.000', ['correspondence_id' => $theirs])->assertUnprocessable()->assertJsonPath('problems', ['unknown_letters']);

        $claim = $this->claim('30.000')->assertCreated()->json('data.id');
        $ours = $this->letters($this->entity);
        $this->step($claim, 'claimed', '2026-04-22', ['correspondence_id' => $ours])->assertCreated();
        self::assertSame($ours, $this->register()['claims'][0]['correspondence']['id']);

        $this->step($claim, 'queried', '2026-04-23', ['correspondence_id' => $this->letters($this->entity)])
            ->assertUnprocessable()->assertJsonPath('problems', ['has_its_letters']);
    }

    // ── Who ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function recording_and_reading_are_two_grants_and_what_is_due_is_a_third(): void
    {
        $this->pay('30.000')->assertCreated();

        $this->clerk = $this->userWith([P::LEGAL_VIEW, P::TAX_PREPARE_CALCULATIONS], [(int) $this->book->id]);
        // What takes something off a sum is recorded by whoever may see the sum.
        $this->pay('5.000', ['reference' => 'FIX-PAY-9'])->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_what_is_owed']);
        $this->ask('GET', $this->registerUrl())->assertForbidden();

        $this->clerk = $this->userWith([P::LEGAL_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE], [(int) $this->book->id]);
        $this->pay('5.000', ['reference' => 'FIX-PAY-10'])->assertForbidden();

        // What was paid is theirs to read. What is due is on a return they may not open, and with the
        // balance beside the payment it could be worked out, so neither is given.
        $row = $this->balance();
        self::assertSame(['30.000', null, null], [$row['paid']['value'], $row['due']['value'], $row['outstanding']['value']]);
        // What is left of it is not theirs to read either, which is not the same as nobody knowing it.
        self::assertSame([Unavailable::NOT_PERMITTED, Unavailable::NOT_PERMITTED], [$row['due']['reason'], $row['outstanding']['reason']]);
    }

    #[Test]
    public function another_companys_staff_reach_neither_the_register_nor_a_row_of_it(): void
    {
        $payment = $this->pay('30.000')->assertCreated()->json('data.id');
        $claim = $this->claim('30.000')->assertCreated()->json('data.id');
        $url = $this->registerUrl();

        $this->clerk = $this->userWith([P::LEGAL_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE, P::TAX_PREPARE_CALCULATIONS], [$this->aStrangersBooks()]);

        $this->ask('GET', $url)->assertNotFound();
        $this->ask('DELETE', "tax-payments/{$payment}", ['reason' => 'It is not mine to take off.'])->assertNotFound();
        $this->step($claim, 'claimed', '2026-04-22')->assertNotFound();
        self::assertNull(LegalTaxPayment::query()->withoutGlobalScopes()->findOrFail($payment)->withdrawn_at);
    }

    #[Test]
    public function a_paper_the_reader_may_not_open_is_there_and_is_closed(): void
    {
        $paper = $this->paper($this->entity);
        $this->pay('30.000', ['document_id' => $paper->id])->assertCreated();
        DB::table('legal_documents')->where('id', $paper->id)->update(['privileged_at' => now(), 'privileged_by' => $this->clerk->id, 'privilege_reason' => 'Advice.']);

        $told = $this->register()['payments'][0]['paper'];

        self::assertSame(['id' => null, 'title' => null, 'title_ar' => null, 'withheld' => true], $told);
    }

    // ── What must not happen ──────────────────────────────────────────────────────────

    /** Every write of this register, with everything that could leave the platform being watched. */
    #[Test]
    public function nothing_is_paid_asked_or_sent_by_recording_it(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
        Notification::fake();
        Queue::fake();

        $payment = $this->pay('80.000', ['document_id' => null])->assertCreated()->json('data.id');
        $this->ask('POST', "tax-payments/{$payment}/document", ['document_id' => $this->paper($this->entity)->id])->assertNoContent();
        $claim = $this->claim('30.000')->assertCreated()->json('data.id');
        $this->step($claim, 'claimed', '2026-04-22')->assertCreated();
        $this->step($claim, 'received', '2026-04-23', ['amount' => '30.000'])->assertCreated();
        $this->ask('DELETE', "tax-payments/{$payment}", ['reason' => 'Recorded on the wrong books.'])->assertNoContent();

        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        self::assertSame(0, DB::table('approvals')->where('operation', 'like', '%pay%')->count());
    }

    #[Test]
    public function the_books_are_not_changed_by_what_is_recorded_here(): void
    {
        $before = [DB::table('invoice_taxes')->get()->toJson(), DB::table('invoices')->get()->toJson()];

        $this->pay('30.000')->assertCreated();
        $this->claim('30.000')->assertCreated();

        self::assertSame($before, [DB::table('invoice_taxes')->get()->toJson(), DB::table('invoices')->get()->toJson()]);
    }

    #[Test]
    public function the_tax_centre_says_that_payments_and_refunds_are_on_record(): void
    {
        $states = fn (): array => app(LegalEntityContext::class)->runUnscoped(fn (): array => collect((new DomainCoverage)->of($this->entity, CarbonImmutable::parse(self::TO)))
            ->whereIn('domain', [TaxDomain::PAYMENTS, TaxDomain::REFUNDS])->pluck('state', 'domain')->all());

        self::assertSame([TaxDomain::PAYMENTS => 'nothing_recorded', TaxDomain::REFUNDS => 'nothing_recorded'], $states());

        $this->pay('30.000')->assertCreated();
        $this->claim('30.000')->assertCreated();

        self::assertSame([TaxDomain::PAYMENTS => 'on_record', TaxDomain::REFUNDS => 'on_record'], $states());
    }

    // ------------------------------------------------------------------ helpers

    /** @param  array<string, mixed>  $with */
    private function pay(string $amount, array $with = []): TestResponse
    {
        return $this->ask('POST', 'entities/'.$this->entity->id.'/tax-payments', [
            ...$this->liability($amount), 'paid_on' => '2026-04-20', 'reference' => 'FIX-PAY-1', 'document_id' => $this->paper($this->entity)->id, ...$with,
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function claim(string $amount, array $with = []): TestResponse
    {
        return $this->ask('POST', 'entities/'.$this->entity->id.'/tax-refund-claims', [
            ...$this->liability($amount), 'basis' => 'More was paid than the return came to.', ...$with,
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function step(int $claim, string $state, string $on, array $with = []): TestResponse
    {
        return $this->ask('POST', "tax-refund-claims/{$claim}/steps", ['state' => $state, 'happened_on' => $on, ...$with]);
    }

    /** @return array<string, mixed> */
    private function liability(string $amount): array
    {
        return [
            'company_id' => $this->book->id, 'jurisdiction_id' => $this->place->id, 'tax' => TaxDomain::VAT,
            'period_from' => self::FROM, 'period_to' => self::TO, 'amount' => $amount, 'currency' => 'KWD',
        ];
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $method, string $path, array $body = []): TestResponse
    {
        return $this->actingAs($this->clerk)->json($method, '/api/v1/legal/'.$path, $body);
    }

    private function registerUrl(string $from = self::FROM, string $to = self::TO): string
    {
        return 'entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->book->id.'&from='.$from.'&to='.$to;
    }

    /** @return array<string, mixed> */
    private function register(): array
    {
        return $this->ask('GET', $this->registerUrl())->assertOk()->json('data');
    }

    /** @return array<string, mixed> the one row of that tax */
    private function balance(string $tax = TaxDomain::VAT, string $from = self::FROM, string $to = self::TO): array
    {
        $rows = collect($this->ask('GET', $this->registerUrl($from, $to))->assertOk()->json('data.balances'))->where('tax', $tax)->values();

        self::assertCount(1, $rows);

        return $rows[0];
    }

    private function paper(LegalEntity $of): LegalDocument
    {
        return LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $of->id, 'classification' => 'government_correspondence', 'title' => 'Fixture receipt', 'title_ar' => 'إيصال اختباري', 'version' => 1, 'state' => 'active',
        ]);
    }

    private function letters(LegalEntity $of): int
    {
        return (int) DB::table('legal_correspondence')->insertGetId([
            'legal_entity_id' => $of->id, 'direction' => 'incoming', 'classification' => 'information_request', 'subject' => 'Fixture letter', 'subject_ar' => 'رسالة اختبارية',
            'response_due_state' => 'unknown', 'state' => 'received', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Books of a company this entity has nothing to do with. */
    private function aStrangersBooks(): int
    {
        return (int) Company::query()->withoutGlobalScopes()->whereKeyNot($this->book->id)->orderBy('id')->firstOrFail()->id;
    }

    private function anotherEntity(): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Fixture stranger', 'country_code' => 'AE', 'status' => 'active']);
    }

    private function assertKept(callable $change, string $because): void
    {
        try {
            DB::transaction($change);
            self::fail('The database let it change.');
        } catch (QueryException $refused) {
            self::assertStringContainsString($because, $refused->getMessage());
        }
    }
}
