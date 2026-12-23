<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * What is owed stays owed, whatever is turned off, until something on record ends it.
 *
 * Today is 10 December 2026. There is 1,000 in the bank once November's invoices and bills are in, and
 * the invented rules make 39 of November's value added tax. In most of these tests the invented
 * authority has set that tax at 120 instead.
 */
final class TaxLiabilityStaysTest extends TestCase
{
    use HoldsReceipts;
    use PreparesFilings;
    use RefreshDatabase;

    private const REASON = 'The registration was given up at the end of the year.';

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->journalEntry($this->company, '2026-12-01', [['1010', '370.000', '0'], ['3000', '0', '370.000']], 'bank');
        $this->second = $this->userWithEverything([(int) $this->company->id]);
    }

    // ------------------------------------------------------------------ the register is turned off

    /** The heart of it: every figure is the same the moment after. */
    #[Test]
    public function turning_the_register_off_changes_no_balance_and_no_cash(): void
    {
        $this->assessedAt('120.000', due: '2026-12-20');
        $this->paid('20.000');
        $balance = $this->november();
        $cash = $this->statement();

        self::assertSame(['100.000', TaxRecordKind::RECORDED_LIABILITY], [$balance['outstanding']['value'], $balance['kind']['key']]);
        self::assertSame(['900.000', '900.000'], [$cash['closing_cash']['value'], $cash['closing_cash_with_assumptions']['value']]);

        $this->turnedOff(['reason' => self::REASON]);

        self::assertSame($balance, $this->november());
        $after = $this->statement();

        foreach (['closing_cash', 'closing_cash_with_assumptions', 'buckets'] as $figure) {
            self::assertSame($cash[$figure], $after[$figure], $figure);
        }

        self::assertSame($cash['inputs']['taxes']['items'], $after['inputs']['taxes']['items']);

        // And whoever opens it is told that it is off, by whom and why.
        $register = $this->settlements()['register'];
        self::assertSame([false, '2026-12-10', $this->owner->name, self::REASON, 'entity', false], [
            $register['on'], $register['since'], $register['by'], $register['reason'], $register['decided_for']['key'], $register['stops_estimates'],
        ]);
    }

    #[Test]
    public function turning_it_off_asks_for_a_reason_and_lists_what_stays_owed(): void
    {
        $this->assessedAt('120.000', due: '2026-12-20');

        $this->turned(false)->assertUnprocessable()->assertJsonPath('problems', ['no_reason']);
        $this->turned(false, ['reason' => 'Too short'])->assertUnprocessable()->assertJsonPath('problems', ['no_reason']);
        self::assertTrue($this->settlements()['register']['on']);

        $stays = $this->callAs($this->owner, 'GET', '/api/v1/legal/modules/'.CapabilityRegister::TAX_LEDGER.'/stays?legal_entity_id='.$this->entity->id)->assertOk()->json('data');
        [$entity] = $stays['entities'];

        self::assertSame([$this->entity->id, '120.000'], [$entity['entity']['id'], $entity['books'][0]['owed_in_all']['value']]);
        self::assertSame([[TaxType::VAT, '120.000']], array_map(static fn (array $row): array => [$row['tax'], $row['outstanding']['value']], $entity['books'][0]['owed']));
        // Nobody recorded that a registration ended, so no estimate may stop.
        self::assertNotContains(true, array_column($entity['books'][0]['estimates'], 'may_stop'));
    }

    #[Test]
    public function a_register_that_is_off_is_read_and_takes_only_what_ends_a_liability(): void
    {
        $this->assessedAt('120.000');
        $this->turnedOff(['reason' => self::REASON]);
        $of = '/api/v1/legal/entities/'.$this->entity->id;

        $this->settlements();
        $this->callAs($this->owner, 'GET', $of.'/tax-provisions?company_id='.$this->company->id)->assertOk();
        $this->paid('20.000');
        self::assertSame('100.000', $this->november()['outstanding']['value']);
        $this->approved($this->event('cancelled', '30.000'));
        self::assertSame('70.000', $this->november()['outstanding']['value']);

        // Nothing new is worked out or put away in it.
        $this->callAs($this->owner, 'POST', $of.'/tax-provisions', [])->assertForbidden()->assertJsonPath('error', 'not_turned_on');

        // The account of who turned it off is there for whoever reads the register.
        $ledger = collect($this->callAs($this->owner, 'GET', $of.'/tax-registers')->assertOk()->json('data'))->firstWhere('key', CapabilityRegister::TAX_LEDGER);
        self::assertSame([[false, self::REASON]], array_map(static fn (array $one): array => [$one['on'], $one['reason']], $ledger['history']));
    }

    /** One return says by itself that its register is off, and takes no more than what became of it. */
    #[Test]
    public function a_return_of_a_register_that_is_off_says_so_and_takes_only_what_became_of_it(): void
    {
        $id = $this->approvedFiling();
        self::assertNull($this->filingSeenBy($this->owner, $id)['register']);

        $this->turnedOff(['reason' => self::REASON], CapabilityRegister::FILINGS);

        $seen = $this->filingSeenBy($this->owner, $id);
        self::assertSame([CapabilityRegister::FILINGS, false, self::REASON], [$seen['register']['key'], $seen['register']['on'], $seen['register']['reason']]);
        self::assertSame(['record_submission'], array_keys($seen['may'], true, true));
        $this->asked($id, 'review')->assertForbidden()->assertJsonPath('error', 'not_turned_on');

        $this->handedIn($id)->assertCreated();
        self::assertSame(['record_outcome'], array_keys($this->filingSeenBy($this->owner, $id)['may'], true, true));
    }

    /** An estimate of a period to come may stop where a registration ended. What is on record never does. */
    #[Test]
    public function only_estimates_of_periods_to_come_stop_and_only_where_a_registration_ended(): void
    {
        $this->assessedAt('120.000', due: '2026-12-20');
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->jurisdiction->id, 'kind' => 'vat', 'tax_domain' => TaxType::VAT,
            'number' => 'FIX-1', 'status' => 'active', 'effective_from' => '2020-01-01', 'effective_to' => '2026-12-05',
        ]);
        $this->turnedOff(['reason' => self::REASON, 'stops_estimates' => true]);

        // November was over before that day, and is on record.
        self::assertSame('120.000', $this->november()['outstanding']['value']);

        $january = $this->balanceOf('2027-01-01', '2027-01-31');
        self::assertSame(['estimate_stopped', 'unavailable'], [$january['left_open'], $january['outstanding']['state']]);
        self::assertSame(TaxRecordKind::ESTIMATED_OBLIGATION, $january['kind']['key']);
    }

    // ------------------------------------------------------------------ what ends a liability

    #[Test]
    #[DataProvider('waysOut')]
    public function a_liability_leaves_only_by_an_event_somebody_else_approved(string $kind): void
    {
        $this->assessedAt('120.000');

        $this->event($kind, '500.000')->assertUnprocessable()->assertJsonPath('problems', ['more_than_is_owed']);
        $this->event($kind, '120.000', ['document_id' => null])->assertUnprocessable()->assertJsonPath('problems', ['no_paper']);
        $asked = $this->event($kind, '120.000')->assertCreated();
        self::assertSame(['waiting', '120.000'], [$asked->json('data.state.key'), $this->november()['outstanding']['value']]);
        self::assertSame(1, $this->november()['waiting']);

        // Whoever wrote it down does not decide it, whatever else they hold.
        $this->decide($asked, $this->owner)->assertUnprocessable();
        self::assertSame('120.000', $this->november()['outstanding']['value']);

        $this->decide($asked, $this->second)->assertOk();
        $row = $this->november();
        self::assertSame(['120.000', '0.000', TaxRecordKind::SETTLED_LIABILITY], [$row['removed']['value'], $row['outstanding']['value'], $row['kind']['key']]);
        self::assertSame('1000.000', $this->statement()['closing_cash']['value']);

        // Who asked, who decided, on which paper and which day.
        $event = collect($this->settlements()['events'])->firstWhere('id', $asked->json('data.id'));
        self::assertSame([$this->owner->name, $this->second->name, '2026-12-08', 'Fixture receipt'], [
            $event['approval']['asked_by'], $event['approval']['decided_by'], $event['happened_on'], $event['paper']['title'],
        ]);
        self::assertSame(['legal.tax_liability_event_recorded', 'legal.tax_liability_event_approved'], DB::table('audit_logs')
            ->where('subject_type', LegalTaxLiabilityEvent::class)->where('subject_id', $asked->json('data.id'))->orderBy('id')->pluck('action')->all());
    }

    /** @return iterable<string, array{string}> */
    public static function waysOut(): iterable
    {
        yield 'reversed' => [LegalTaxLiabilityEvent::REVERSED];
        yield 'cancelled' => [LegalTaxLiabilityEvent::CANCELLED];
        yield 'settled another way' => [LegalTaxLiabilityEvent::RESOLVED];
    }

    /** Two people asking to take off the same money would take off more than there is. */
    #[Test]
    public function what_is_already_asked_for_is_not_there_to_be_asked_for_again(): void
    {
        $this->assessedAt('120.000');
        $this->event('cancelled', '100.000')->assertCreated();
        $this->event('reversed', '30.000')->assertUnprocessable()->assertJsonPath('problems', ['more_than_is_owed']);
        $this->event('reversed', '20.000')->assertCreated();
    }

    /** A penalty adds, so it counts at once. Saying that it never was takes a second person. */
    #[Test]
    public function a_penalty_counts_at_once_and_is_not_taken_back_by_one_person(): void
    {
        $this->assessedAt('120.000');
        $penalty = $this->event('penalty', '6.000')->assertCreated();
        self::assertSame(['6.000', '126.000'], [$this->november()['charged']['value'], $this->november()['outstanding']['value']]);

        $asked = $this->callAs($this->owner, 'DELETE', '/api/v1/legal/tax-liability-events/'.$penalty->json('data.id'), ['reason' => 'It was charged to another company.'])->assertOk();
        self::assertSame('126.000', $this->november()['outstanding']['value']);

        $this->decide($asked, $this->second, 'take_back')->assertOk();
        self::assertSame('120.000', $this->november()['outstanding']['value']);
        self::assertSame('taken_back', LegalTaxLiabilityEvent::query()->withoutGlobalScopes()->findOrFail($penalty->json('data.id'))->state);
    }

    /** The tax of the month is still an estimate, and the penalty on it is not. Turning the register off does not hide it. */
    #[Test]
    public function a_penalty_on_an_estimated_tax_is_listed_among_what_stays_owed_and_once(): void
    {
        $this->event('penalty', '6.000')->assertCreated();
        self::assertSame([TaxRecordKind::ESTIMATED_OBLIGATION, '6.000'], [$this->november()['kind']['key'], $this->november()['charge']['value']]);

        $stays = $this->callAs($this->owner, 'GET', '/api/v1/legal/modules/'.CapabilityRegister::TAX_LEDGER.'/stays?legal_entity_id='.$this->entity->id)->assertOk()->json('data');
        $book = $stays['entities'][0]['books'][0];
        self::assertSame([['6.000', true]], array_map(static fn (array $row): array => [$row['outstanding']['value'], $row['is_the_charge']], $book['owed']));
        self::assertSame('6.000', $book['owed_in_all']['value']);
    }

    #[Test]
    public function the_database_keeps_an_event_as_it_was_written(): void
    {
        $id = $this->assessedAt('120.000');

        foreach ([
            'its amount' => static fn () => DB::table('legal_tax_liability_events')->where('id', $id)->update(['amount' => '1']),
            'the row' => static fn () => DB::table('legal_tax_liability_events')->where('id', $id)->delete(),
            'what was decided about it' => static fn () => DB::table('legal_tax_liability_events')->where('id', $id)->update(['state' => 'refused']),
        ] as $what => $change) {
            try {
                DB::transaction($change);
                self::fail($what.' was changed');
            } catch (QueryException) {
                self::assertSame('120.000000', DB::table('legal_tax_liability_events')->where('id', $id)->value('amount'));
            }
        }
    }

    // ------------------------------------------------------------------ an earlier day

    #[Test]
    public function what_was_owed_on_an_earlier_day_is_told_as_it_was_that_day(): void
    {
        $this->travelTo('2026-12-02 09:00:00');
        $this->assessedAt('120.000', happened: '2026-12-01');
        $this->travelTo('2026-12-05 09:00:00');
        $this->paid('20.000', '2026-12-04');
        $this->travelTo('2026-12-10 09:00:00');
        $this->approved($this->event('cancelled', '100.000'));
        $this->turnedOff(['reason' => self::REASON]);

        $on = fn (string $day): array => $this->callAs($this->owner, 'GET', $this->address('2026-11-01', '2026-11-30').'&as_of='.$day)->assertOk()->json('data');
        $owed = static fn (array $told): ?string => collect($told['balances'])->where('tax', TaxType::VAT)->sole()['outstanding']['value'];

        self::assertSame(['120.000', '100.000', '0.000'], [$owed($on('2026-12-02')), $owed($on('2026-12-05')), $this->november()['outstanding']['value']]);
        // The register was still on that day.
        self::assertSame([true, false], [$on('2026-12-05')['register']['on'], $on('2026-12-10')['register']['on']]);
        self::assertSame([[], 1], [$on('2026-12-02')['payments'], count($on('2026-12-05')['payments'])]);

        $this->callAs($this->owner, 'GET', $this->address('2026-11-01', '2026-11-30').'&as_of=2026-12-11')->assertUnprocessable()->assertJsonPath('problems', ['as_of_in_the_future']);
    }

    // ------------------------------------------------------------------ counted once

    /** Fallen due nine days ago and still owed: it leaves first, and the records say so by themselves. */
    #[Test]
    public function a_recorded_tax_that_is_overdue_is_the_first_to_leave(): void
    {
        $this->assessedAt('120.000', due: '2026-12-01');
        $statement = $this->statement();

        self::assertSame(['2026-12-10' => '120.000'], $this->recordedTaxBy($statement));
        self::assertSame(['880.000', '880.000'], [$statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);
        [$tax] = $statement['inputs']['taxes']['items'];
        self::assertSame([TaxLiability::OWED, Stratum::CONFIRMED, TaxRecordKind::RECORDED_LIABILITY], [$tax['standing'], $tax['stratum'], $tax['kind']['key']]);
        self::assertContains('recorded_tax_is_overdue', array_column($statement['warnings'], 'code'));
    }

    /**
     * November is set at 120 and the quarter that holds it at 500. The quarter takes November in, so
     * what is owed is 500 and not 620: 120 for the month and 380 beyond it.
     */
    #[Test]
    public function a_month_inside_a_quarter_is_counted_once(): void
    {
        $this->assessedAt('120.000', due: '2026-12-20');
        $this->approved($this->event('assessed', '500.000', ['period_from' => '2026-10-01', 'period_to' => '2026-12-31', 'due_on' => '2026-12-22']));
        $statement = $this->statement();

        self::assertSame(['2026-12-20' => '120.000', '2026-12-22' => '380.000'], $this->recordedTaxBy($statement));
        self::assertSame('500.000', $statement['closing_cash']['value']);
        $quarter = collect($statement['inputs']['taxes']['items'])->sole(static fn (array $tax): bool => $tax['period']['from'] === '2026-10-01');
        self::assertSame(['500.000', '380.000'], [$quarter['amount']['value'], $quarter['counted']['value']]);
        self::assertNotSame('', $quarter['why']);
        self::assertNotSame('', $quarter['why_ar']);
    }

    /** Somebody planned to pay it before it was on record. The plan names the tax, so one of the two is counted. */
    #[Test]
    public function a_plan_that_names_the_tax_it_pays_is_not_counted_beside_the_tax(): void
    {
        $this->assessedAt('120.000', due: '2026-12-20');
        [$tax] = $this->statement()['inputs']['taxes']['items'];
        $plan = fn (?string $for): TestResponse => $this->callAs($this->owner, 'POST', '/api/v1/analytics/cash-flow/assumptions', [
            'company' => $this->company->id, 'direction' => 'outflow', 'label' => 'November tax', 'amount' => '120', 'amount_currency' => 'KWD',
            'expected_on' => '2026-12-21', 'pays_for' => $for,
        ]);
        $plan($tax['key'])->assertCreated();
        DB::table('cash_flow_assumptions')->update(['status' => 'approved']);
        $statement = $this->statement();

        self::assertSame(['880.000', '880.000'], [$statement['closing_cash']['value'], $statement['closing_cash_with_assumptions']['value']]);

        // Once the tax is over, so is the plan to pay it.
        $this->paid('120.000');
        self::assertSame('1000.000', $this->statement()['closing_cash_with_assumptions']['value']);

        // Another company's tax cannot be named.
        $plan('999999:1:vat:2026-11-01:2026-11-30')->assertUnprocessable()->assertJsonValidationErrors('pays_for');
    }

    // ------------------------------------------------------------------ whose it is

    #[Test]
    public function somebody_elses_liability_is_neither_read_nor_ended(): void
    {
        $id = $this->assessedAt('120.000');
        $other = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $stranger = $this->userWithEverything([(int) $other->id]);

        $this->callAs($stranger, 'GET', $this->address('2026-11-01', '2026-11-30'))->assertNotFound();
        $this->callAs($stranger, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/tax-registers')->assertNotFound();
        $this->event('cancelled', '1.000', by: $stranger)->assertNotFound();
        $this->callAs($stranger, 'DELETE', '/api/v1/legal/tax-liability-events/'.$id, ['reason' => 'It is not mine to take off.'])->assertNotFound();

        // Turning it off for everybody lists only what this reader may open.
        $stays = $this->callAs($stranger, 'GET', '/api/v1/legal/modules/'.CapabilityRegister::TAX_LEDGER.'/stays')->assertOk();
        self::assertSame([], $stays->json('data.entities'));
        $this->callAs($stranger, 'GET', '/api/v1/legal/modules/'.CapabilityRegister::TAX_LEDGER.'/stays?legal_entity_id='.$this->entity->id)->assertNotFound();
        self::assertFigureNowhere('120', $stays->json('data'));
    }

    #[Test]
    public function each_act_costs_its_own_permission(): void
    {
        $this->assessedAt('120.000');
        $reads = $this->userWith([
            Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->company->id]);
        $asked = $this->event('cancelled', '10.000')->assertCreated();

        $this->callAs($reads, 'GET', $this->address('2026-11-01', '2026-11-30'))->assertOk();
        $this->event('cancelled', '10.000', by: $reads)->assertForbidden();
        $this->decide($asked, $reads)->assertForbidden();
        $this->callAs($reads, 'GET', '/api/v1/legal/modules/'.CapabilityRegister::TAX_LEDGER.'/stays')->assertForbidden();

        // Whoever may turn parts off and may not read amounts of tax would do it without seeing what stays.
        $decides = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS], [(int) $this->company->id]);
        $this->turned(false, ['reason' => self::REASON], $decides)->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_what_stays']);
        self::assertTrue($this->settlements()['register']['on']);
    }

    /** "More than is owed", asked of one amount after another, is the amount. */
    #[Test]
    public function whoever_may_not_see_what_is_owed_takes_nothing_off_it_and_is_told_no_amount(): void
    {
        $this->assessedAt('120.000');
        $company = [(int) $this->company->id];
        $prepares = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_CALCULATIONS], $company);

        foreach (['1.000', '119.000', '120.000', '121.000'] as $amount) {
            $this->event('cancelled', $amount, by: $prepares)->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_what_is_owed']);
        }

        // What adds to it is theirs to record, and says nothing of what is there.
        $this->event('penalty', '6.000', by: $prepares)->assertCreated();

        // Whoever agrees is asked what whoever asked was.
        $asked = $this->event('cancelled', '10.000')->assertCreated();
        $this->decide($asked, $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_REVIEW_CALCULATIONS], $company))
            ->assertUnprocessable()->assertJsonPath('problems', ['may_not_see_what_is_owed']);
        self::assertSame('126.000', $this->november()['outstanding']['value']);
        $this->decide($asked, $this->second)->assertOk();
        self::assertSame('116.000', $this->november()['outstanding']['value']);
    }

    // ------------------------------------------------------------------ helpers

    /** November's value added tax is set at this amount, on paper, and a second person has agreed that it is. */
    private function assessedAt(string $amount, ?string $due = null, string $happened = '2026-12-08'): int
    {
        $asked = $this->event('assessed', $amount, ['due_on' => $due, 'happened_on' => $happened]);
        $this->approved($asked);

        return (int) $asked->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function event(string $kind, string $amount, array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-liability-events', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD',
            'happened_on' => '2026-12-08', 'reason' => 'Written in the letter of the invented authority.', 'document_id' => $this->paper($this->entity)->id, ...$with,
        ]);
    }

    private function approved(TestResponse $asked): void
    {
        $this->decide($asked->assertCreated(), $this->second)->assertOk();
    }

    private function decide(TestResponse $asked, User $by, string $what = 'approval'): TestResponse
    {
        $request = Approval::query()->withoutGlobalScopes()->findOrFail($asked->json('data.'.$what.'.id'));

        return $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$request->id.'/approval', ['seen_digest' => $request->payload_digest, 'qualification' => 'Tax agent']);
    }

    private function paid(string $amount, string $on = '2026-12-09'): void
    {
        static $sequence = 0;

        $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => $amount, 'currency' => 'KWD', 'paid_on' => $on, 'reference' => 'FIX-'.++$sequence, 'document_id' => $this->receiptOf($this->entity),
        ])->assertCreated();
    }

    /** @param  array<string, mixed>  $with */
    private function turned(?bool $on, array $with = [], ?User $by = null, string $register = CapabilityRegister::TAX_LEDGER): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'PUT', '/api/v1/legal/modules/'.$register, ['on' => $on, 'legal_entity_id' => $this->entity->id, ...$with]);
    }

    /**
     * Asked for by one and agreed to by another, which is when it is off.
     *
     * @param  array<string, mixed>  $with
     */
    private function turnedOff(array $with, string $register = CapabilityRegister::TAX_LEDGER): void
    {
        $this->turned(false, $with, register: $register)->assertAccepted();
        self::assertTrue($this->settlements()['register']['on']);

        $asked = Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::TAX_REGISTER_SWITCH)->where('status', Approval::PENDING)->sole();
        $this->callAs($this->second, 'POST', '/api/v1/legal/approvals/'.$asked->id.'/approval', ['seen_digest' => $asked->payload_digest])->assertOk();
    }

    private function address(string $from, string $to): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&from='.$from.'&to='.$to;
    }

    /** @return array<string, mixed> */
    private function settlements(string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return $this->callAs($this->owner, 'GET', $this->address($from, $to))->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function november(): array
    {
        return $this->balanceOf('2026-11-01', '2026-11-30');
    }

    /** @return array<string, mixed> */
    private function balanceOf(string $from, string $to): array
    {
        return collect($this->settlements($from, $to)['balances'])->where('tax', TaxType::VAT)->where('period.from', $from)->sole();
    }

    /** @return array<string, mixed> */
    private function statement(): array
    {
        return $this->callAs($this->owner, 'GET', '/api/v1/analytics/cash-flow?'.http_build_query([
            'horizon' => 30, 'grain' => 'day', 'basis' => Stratum::CONFIRMED, 'currency' => 'KWD', 'companies' => [$this->company->id],
        ]))->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $statement
     * @return array<string, string> the days some recorded tax leaves on, and how much
     */
    private function recordedTaxBy(array $statement): array
    {
        return collect($statement['buckets'])
            ->filter(static fn (array $bucket): bool => (float) $bucket['tax_in_outflow']['value'] !== 0.0)
            ->mapWithKeys(static fn (array $bucket): array => [$bucket['bucket'] => $bucket['tax_in_outflow']['value']])->all();
    }

    private function paper(LegalEntity $of): LegalDocument
    {
        return LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $of->id, 'classification' => 'government_correspondence', 'title' => 'Fixture receipt', 'title_ar' => 'إيصال اختباري', 'version' => 1, 'state' => 'active',
        ]);
    }
}
