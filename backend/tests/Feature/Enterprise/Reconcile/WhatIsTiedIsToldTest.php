<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Fabric\Contracts\Agreement;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Reconcile\Reconciling;
use App\Models\ConnectSource;
use App\Models\FabricCharge;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/** What was tied is told where it is asked about: beside a payment, and where somebody asks how much agrees. */
final class WhatIsTiedIsToldTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise();
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
    }

    #[Test]
    public function a_payment_says_which_payout_lists_it_and_whether_the_bank_shows_that_payout(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6']);
        // The payment names no payout: only a line of the payout names the payment.
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY2026', 'expected_on' => '2026-05-18']);
        $this->assertStringContainsString('not in any payout', $this->stands());

        $this->look();
        $this->assertStringContainsString('Part of payout po-1', $this->stands());
        $this->assertStringContainsString('no movement there has been matched', $this->stands());

        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-18', 'PAY2026');
        $this->look();
        $this->assertStringContainsString('shows the payout on 2026-05-18', $this->stands());
        $this->assertStringNotContainsString('no movement there has been matched', $this->stands());
    }

    #[Test]
    public function how_much_agrees_is_told_once_somebody_looked_and_for_each_company_by_itself(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6']);
        $this->charged($this->at['gateway'], 'p-2', '100', '2026-05-11');
        $this->charged($this->at['table'], 'p-3', '50', '2026-05-11');
        $this->charged($this->at['gateway'], 'old', '70', today()->subDays(Reconciling::NIGHTLY_DAYS + 5)->toDateString());
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']]);
        $this->assertNull($this->agrees($this->ours, 'charges'));
        $this->assertNull($this->unattended($this->ours, fn (): ?int => app(SaysWhatAgrees::class)->withoutEvidence((int) $this->ours->id)));

        $this->look();
        // One of the two that can be in a payout; the third is of a till that tells of none, and the oldest is not looked at any more.
        $this->assertEquals(new Agreement(1, 2, 1), $this->agrees($this->ours, 'charges'));
        $this->assertNull($this->agrees($this->ours, 'products'));
        $this->assertNull($this->agrees($this->theirs, 'charges'));
        $this->assertIsInt($this->unattended($this->ours, fn (): ?int => app(SaysWhatAgrees::class)->withoutEvidence((int) $this->ours->id)));
    }

    private function look(): void
    {
        $this->unattended($this->ours, fn () => app(Reconciling::class)->whatIsNew((int) $this->ours->id));
        $this->travel(5)->minutes();
    }

    private function agrees(LegalEntity $company, string $dataset): ?Agreement
    {
        return $this->unattended($company, fn (): ?Agreement => app(SaysWhatAgrees::class)->of((int) $company->id, $dataset));
    }

    private function stands(): string
    {
        $payment = FabricCharge::query()->withoutLegalEntityScope()->where('key', 'p-1')->sole();
        $blocks = array_column($this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/treasury.payment_360?'.http_build_query(['companies' => $this->ours->id, 'payment' => $payment->id]))->assertOk()->json('data.blocks'), null, 'key');

        return (string) json_encode($blocks['stands']);
    }
}
