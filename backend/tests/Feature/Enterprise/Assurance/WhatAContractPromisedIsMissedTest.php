<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Assurance;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Assurance\Leaks;
use App\Domain\Strategy\Guard\Questions;
use App\Models\EnterpriseLeak;
use App\Models\LegalDocument;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreementsOfTheWorld;
use Tests\Support\AsksLikeAGuardian;
use Tests\TestCase;

/** Money that is missing beside a verified clause. Every contract, name and amount is invented. */
final class WhatAContractPromisedIsMissedTest extends TestCase
{
    use AgreementsOfTheWorld;
    use AsksLikeAGuardian;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheAgreements([P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_RECONCILE, P::FINANCE_VIEW]);
    }

    /** 20 payments of 100 in May at 2.500 where 2.200 was agreed: 6 too much. In April less was taken, and that is not set against it. */
    #[Test]
    public function a_fee_above_the_clause_is_missing_money_and_the_clause_is_named_to_whoever_may_open_it(): void
    {
        $this->paidFor();
        $term = $this->agreedFee(['percent' => '2.2']);
        $this->assertSame(['commission_over 2026-05: 6 KWD, suspected'], $this->missing());

        $leak = EnterpriseLeak::query()->withoutGlobalScopes()->sole();
        $this->assertStringContainsString('Invented supply agreement', (string) json_encode($this->opened($leak)->assertOk()->json('data.evidence')));

        // The contract is made privileged: its name is gone at once, and the money it speaks of with the next night.
        LegalDocument::query()->withoutGlobalScopes()->whereKey($term)->update(['privileged_at' => now(), 'privileged_by' => $this->owner->id, 'privilege_reason' => 'Advice was asked on it.']);
        $this->assertStringNotContainsString('Invented supply agreement', (string) json_encode($this->opened($leak)->json()));
        $this->missing();
        $this->assertNotSame(EnterpriseLeak::OPEN, $leak->refresh()->state);
    }

    #[Test]
    public function without_the_right_to_the_amounts_of_a_contract_nothing_of_it_is_told(): void
    {
        $this->paidFor();
        $this->agreedFee(['percent' => '2.2']);
        $this->missing();
        $this->insider = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_RECONCILE, P::FINANCE_VIEW, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES], [$this->books['ours']->id]);
        $this->opened(EnterpriseLeak::query()->withoutGlobalScopes()->sole())->assertNotFound();
    }

    #[Test]
    public function a_fee_that_is_not_one_share_of_a_payment_is_left_to_the_page_of_the_terms(): void
    {
        $this->paidFor();
        $this->agreedFee(['percent' => '2.2', 'least_each' => '3']);
        $this->assertSame([], $this->missing());
    }

    /** What is besides stands in dinars, and a payment in dollars is not held against it. */
    #[Test]
    public function an_amount_beside_the_share_is_held_against_its_own_currency_only(): void
    {
        $this->paidFor();
        $this->takeIn($this->of['gateway'], 'charges', [['key' => 'usd', 'state' => 'captured', 'amount' => '100', 'captured' => '100', 'fee' => '9', 'currency' => 'USD', 'made_at' => '2026-05-10T09:05:00Z', 'order_key' => 'usd', 'order_number' => 'usd']]);
        $this->agreedFee(['percent' => '2.2', 'fixed' => '0.1']);
        $this->assertSame(['commission_over 2026-05: 4 KWD, suspected'], $this->missing());
    }

    /** 5 % of 200,000 bought in 2025 is 10,000, of which 4,000 was credited. */
    #[Test]
    public function what_a_year_that_is_over_earned_and_nobody_credited_is_missing(): void
    {

        foreach (['PO-1' => '2025-06-10', 'PO-2' => '2026-02-10'] as $number => $on) {
            $this->ordered($this->of['table'], $number, $on, null, [], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 200_000, 'received' => 0, 'unit_price' => '1.000']]);
        }

        $this->linked();
        $term = $this->agreed(self::REBATE, 'rebate', ['supplier' => $this->supplier(), 'from' => '2025-01-01', 'to' => '2026-12-31', 'claim_days' => 200, 'body' => ['steps' => [['from' => '100000', 'percent' => '5', 'is_over' => true]], 'on' => 'whole', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'KWD', 'tax' => 'net', 'less_returns' => true]]);
        $this->assertSame(['credit_missing : 10000 KWD, suspected'], $this->missing(), 'The year that runs brings nothing yet.');

        $this->on('POST', "terms/{$term->id}/credits", ['for' => '2025-12-31', 'on' => '2026-05-20', 'amount' => '4000', 'currency' => 'KWD', 'tax' => 'net', 'number' => 'CN-1'])->assertOk();
        $this->assertSame(['credit_missing : 6000 KWD, suspected'], $this->missing());
    }

    /** The guardian says how much and of which kind, to whoever may read the contract it follows from, and names no contract. */
    #[Test]
    public function a_guardian_tells_of_the_missing_money_to_whoever_may_read_both_sides_of_it(): void
    {
        $this->assertSame([], $this->ask('money_is_missing'));
        $this->paidFor();
        $this->agreedFee(['percent' => '2.2']);
        $this->missing();

        [$found] = $this->ask('money_is_missing');
        $this->assertStringStartsWith('6.000 KWD is missing: ', $found->title['en']);
        $this->assertStringNotContainsString('Invented supply agreement', (string) json_encode($found));
        $this->assertStringNotContainsString('enterprise_', (string) json_encode([$found->title, $found->body, $found->method, $found->action, $found->limitations]));
        $this->assertContains(P::LEGAL_VIEW_FINANCIAL_EXPOSURE, app(Questions::class)->detector('money_is_missing')->alsoNeeds($found));
        $this->assertSame([], $this->ask('money_is_missing', ['least' => '2']));
    }

    private function paidFor(): void
    {
        for ($at = 0; $at < 20; $at++) {
            foreach (['04' => '2', '05' => '2.5'] as $month => $fee) {
                $this->takeIn($this->of['gateway'], 'charges', [['key' => "c{$month}{$at}", 'state' => 'captured', 'amount' => '100', 'captured' => '100', 'fee' => $fee, 'currency' => 'KWD', 'made_at' => "2026-{$month}-10T09:05:00Z", 'order_key' => "o{$month}{$at}", 'order_number' => "o{$month}{$at}"]]);
            }
        }
    }

    /** @param  array<string, string>  $body */
    private function agreedFee(array $body): int
    {
        return (int) $this->agreed('7. The provider takes a fee of 2.2% of each payment.', 'fee', ['source' => $this->of['gateway']->id, 'owes' => 'we', 'body' => ['per' => 'payment', 'currency' => 'KWD'] + $body])->legal_document_id;
    }

    /** @return list<string> */
    private function missing(): array
    {
        $this->app->forgetScopedInstances();
        $this->unattended($this->ours, fn () => app(Leaks::class)->look($this->ours));

        return EnterpriseLeak::query()->withoutGlobalScopes()->whereIn('kind', [EnterpriseLeak::COMMISSION_OVER, EnterpriseLeak::CREDIT_MISSING])->where('state', EnterpriseLeak::OPEN)->orderBy('id')->get()
            ->map(static fn (EnterpriseLeak $one): string => "{$one->kind} {$one->period}: ".(float) $one->exposure.' '.trim((string) $one->currency).", {$one->reason}")->all();
    }

    private function opened(EnterpriseLeak $leak): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->ours->id}/leaks/{$leak->id}");
    }
}
