<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Governance\DividendPayments;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalDividendPayment;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What a declared dividend comes to for each owner, what is held back from it, and what was paid.
 *
 * Every owner, amount and rate here is invented. Nothing is paid by any of it.
 */
final class WhatEachOwnerIsDueTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-20 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('AE');
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function each_owner_is_due_the_share_they_held_on_the_record_day_and_the_parts_add_up(): void
    {
        $this->owner('Example Owner A', '33.3333');
        $this->owner('Example Owner B', '33.3333', until: '2026-06-01');
        $this->owner('Example Owner C', '33.3334');
        // Bought after the record day, so none of this dividend is theirs.
        $this->owner('Example Owner D', '33.3333', from: '2026-06-02');

        $dividend = $this->dividend($this->declared());

        self::assertSame(['due', '2026-06-01', 'record_day', null], [$dividend['state'], $dividend['record_day'], $dividend['record_day_is'], $dividend['because']]);
        // The odd coin goes to whoever lost the most by rounding down.
        self::assertSame(
            ['Example Owner C' => '333.34', 'Example Owner A' => '333.33', 'Example Owner B' => '333.33'],
            $this->each($dividend, 'due'),
        );
    }

    #[Test]
    public function owners_that_do_not_come_to_the_whole_company_are_given_no_part_and_the_reason_is_said(): void
    {
        $this->owner('Example Owner A', '60');
        $act = $this->declared();

        $dividend = $this->dividend($act);

        self::assertSame('owners_incomplete', $dividend['because']['key']);
        self::assertStringContainsString('40%', $dividend['because']['text']);
        self::assertStringContainsString('40%', $dividend['because']['text_ar']);
        self::assertSame(['Example Owner A' => null], $this->each($dividend, 'due'));
        self::assertNull($dividend['totals']['tax']);

        $this->owner('Example Owner B', '60');
        self::assertSame('owners_over_one_hundred', $this->dividend($act)['because']['key']);
    }

    #[Test]
    public function a_decision_that_names_no_record_day_is_divided_only_where_the_owners_never_changed(): void
    {
        $this->owner('Example Owner A', '100', until: '2026-06-10');
        $unsaid = $this->declared(['record_date' => null, 'payment_date' => '2026-06-05']);

        $dividend = $this->dividend($unsaid);
        self::assertSame(['any_day', null, ['Example Owner A' => '1000.00']], [$dividend['record_day_is'], $dividend['because'], $this->each($dividend, 'due')]);

        $this->owner('Example Owner B', '100', from: '2026-06-11');
        $later = $this->dividend($this->declared(['record_date' => null, 'payment_date' => '2026-06-15']));

        self::assertSame('owners_changed', $later['because']['key']);
        self::assertSame(['Example Owner A' => null, 'Example Owner B' => null], $this->each($later, 'due'));
    }

    #[Test]
    public function what_is_held_back_comes_from_the_rule_of_the_day_it_is_paid_and_is_unknown_without_one(): void
    {
        $this->owner('Example Owner Abroad', '50', country: 'KW');
        $this->owner('Example Owner At Home', '30', country: 'AE');
        $this->owner('Example Owner Of Nowhere Known', '20');
        $act = $this->declared();

        $before = $this->dividend($act);
        self::assertSame(['Example Owner Abroad' => null, 'Example Owner At Home' => null, 'Example Owner Of Nowhere Known' => null], $this->each($before, 'tax'));
        self::assertSame(['no_rate_rule_in_force', 'no_rate_rule_in_force', 'nobody_recorded_it'], array_map(static fn (array $owner): string => $owner['tax']['reason'], $before['owners']));

        $this->approvedRule($this->place, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'withholding'], key: 'fixture.withholding', packCode: 'FIX.withholding', topic: 'withholding_tax');

        $after = $this->dividend($act);
        // A rule that says nothing of who is paid is about owners abroad. At home it is still unknown, and not nought.
        self::assertSame(['Example Owner Abroad' => '50.00', 'Example Owner At Home' => null, 'Example Owner Of Nowhere Known' => null], $this->each($after, 'tax'));
        self::assertSame(['Example Owner Abroad' => '450.00', 'Example Owner At Home' => null, 'Example Owner Of Nowhere Known' => null], $this->each($after, 'after_tax'));
        self::assertSame('estimated', $after['owners'][0]['tax']['state']);
        self::assertSame(['10', 'fixture.withholding'], [$after['owners'][0]['rule']['rate'], $after['owners'][0]['rule']['rule_key']]);
        // One of them is not known, so there is no figure for all of them.
        self::assertSame('unavailable', $after['totals']['tax']['state']);
    }

    #[Test]
    public function a_payment_is_written_down_once_and_never_for_more_than_its_owner_still_has_to_come(): void
    {
        $holding = $this->owner('Example Owner A', '60');
        $this->owner('Example Owner B', '40');
        $act = $this->declared();

        $this->refusedFor(['not_yet:paid_on'], $act, $holding, ['paid_on' => '2026-06-21']);
        $this->refusedFor(['before_it_was_decided:paid_on'], $act, $holding, ['paid_on' => '2026-05-19']);
        $this->refusedFor(['too_precise:amount'], $act, $holding, ['amount' => '1.005']);
        $this->refusedFor(['more_than_is_left:amount'], $act, $holding, ['amount' => '600.01']);
        $this->refusedFor(['more_than_is_left:amount'], $act, $holding, ['amount' => '550', 'tax_withheld' => '50.01']);

        $this->pay($act, $holding, ['amount' => '500', 'tax_withheld' => '50'])->assertCreated();
        $this->refusedFor(['already_recorded:reference'], $act, $holding, ['amount' => '500.00', 'tax_withheld' => '50', 'reference' => 'ex-pay-1 ']);
        $this->refusedFor(['more_than_is_left:amount'], $act, $holding, ['amount' => '50.01', 'reference' => 'EX-PAY-2']);
        self::assertSame(1, LegalDividendPayment::query()->withoutGlobalScopes()->count());

        $dividend = $this->dividend($act);
        self::assertSame(['Example Owner A' => '500.00', 'Example Owner B' => '0.00'], $this->each($dividend, 'paid'));
        self::assertSame(['Example Owner A' => '50.00', 'Example Owner B' => '400.00'], $this->each($dividend, 'left'));
        self::assertSame('450.00', $dividend['totals']['left']['value']);
        self::assertContains('day_of_payment_passed', array_column($dividend['notes'], 'key'));

        // Nobody said what was held back from this one, so what is left is not known rather than ten.
        $this->pay($act, $holding, ['amount' => '40', 'reference' => 'EX-PAY-3'])->assertCreated()->assertJsonPath('data.tax_withheld.state', 'unavailable');
        self::assertSame('unavailable', $this->dividend($act)['owners'][0]['left']['state']);
        self::assertSame(2, AuditLog::query()->where('action', DividendPayments::RECORDED)->count());
    }

    #[Test]
    public function a_payment_taken_back_stays_on_record_and_what_it_paid_is_open_again(): void
    {
        $holding = $this->owner('Example Owner A', '100');
        $act = $this->declared();
        $payment = $this->pay($act, $holding, ['amount' => '1000', 'tax_withheld' => '0'])->assertCreated()->json('data.id');
        $back = $this->entityUrl($this->entity, "governance-acts/{$act->id}/dividend-payments/{$payment}/withdraw");

        $this->actingAs($this->clerk)->postJson($back)->assertStatus(422)->assertJsonPath('problems', ['missing:reason']);
        $this->actingAs($this->clerk)->postJson($back, ['reason' => 'Written on the wrong dividend'])->assertOk();
        $this->actingAs($this->clerk)->postJson($back, ['reason' => 'Again'])->assertStatus(422)->assertJsonPath('problems', ['already_withdrawn:reason']);

        $dividend = $this->dividend($act);
        self::assertSame(['Example Owner A' => '1000.00'], $this->each($dividend, 'left'));
        self::assertSame(['Written on the wrong dividend'], array_column($dividend['taken_back'], 'withdrawal_reason'));
        // What was typed stays on the payment and out of the trail.
        self::assertStringNotContainsString('wrong dividend', (string) json_encode(AuditLog::query()->where('action', DividendPayments::WITHDRAWN)->sole()->toArray()));
    }

    #[Test]
    public function who_may_not_read_the_owners_is_told_neither_their_parts_nor_what_was_paid(): void
    {
        $holding = $this->owner('Example Owner A', '100');
        $act = $this->declared();
        $this->pay($act, $holding, ['amount' => '1000', 'tax_withheld' => '0'])->assertCreated();
        $reader = $this->readerOf($this->company);

        $shown = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, "governance-acts/{$act->id}"))->assertOk();
        self::assertNull($shown->json('data.dividend'));
        self::assertStringNotContainsString('Example Owner A', (string) $shown->getContent());

        $listed = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'governance-acts'))->assertOk();
        self::assertSame([null], $listed->json('data.*.dividend_paid'));

        $this->actingAs($reader)->postJson($this->entityUrl($this->entity, "governance-acts/{$act->id}/dividend-payments"), [])->assertForbidden();
    }

    private function owner(string $name, string $percentage, string $from = '2024-01-01', ?string $until = null, ?string $country = null): LegalEntityFact
    {
        return $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, array_filter(['name' => $name, 'percentage' => $percentage, 'country' => $country]), $from, ['effective_to' => $until]);
    }

    /** @param  array<string, ?string>  $said */
    private function declared(array $said = []): LegalGovernanceAct
    {
        return $this->recordedAct($this->entity, GovernanceActKind::DIVIDEND_DECLARATION, array_filter($said + [
            'total_amount' => '1000.00', 'currency' => 'AED', 'record_date' => '2026-06-01', 'payment_date' => '2026-06-15',
        ]), ['decided_on' => '2026-05-20']);
    }

    /** @return array<string, mixed> */
    private function dividend(LegalGovernanceAct $act): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, "governance-acts/{$act->id}"))->assertOk()->json('data.dividend');
    }

    /**
     * @param  array<string, mixed>  $dividend
     * @return array<string, ?string> by the owner's name
     */
    private function each(array $dividend, string $figure): array
    {
        return array_combine(
            array_map(static fn (array $owner): string => $owner['holding']['value']['name'], $dividend['owners']),
            array_map(static fn (array $owner): ?string => $owner[$figure]['value'] ?? null, $dividend['owners']),
        );
    }

    /** @param  array<string, string>  $more */
    private function pay(LegalGovernanceAct $act, LegalEntityFact $holding, array $more = []): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, "governance-acts/{$act->id}/dividend-payments"), $more + [
            'holding_id' => $holding->id, 'paid_on' => '2026-06-15', 'amount' => '10', 'reference' => 'EX-PAY-1',
        ]);
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, string>  $more
     */
    private function refusedFor(array $problems, LegalGovernanceAct $act, LegalEntityFact $holding, array $more): void
    {
        $this->pay($act, $holding, $more)->assertStatus(422)->assertJsonPath('problems', $problems);
    }
}
