<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runbooks;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SignsInAfresh;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** The parts of docs/v7/RUNBOOKS.md about what a source says: another shape at a provider, and two sides that differ. */
final class WhatToDoAboutWhatItSaysTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay {
        MoneyOnItsWay::tied insteadof TrustWorld;
    }
    use RefreshDatabase;
    use SignsInAfresh;
    use TrustWorld;

    public function test_another_shape_at_a_provider(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-28 09:00', 'UTC'));
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10', ['tax' => '1']], '2' => ['2026-05-06', '20', ['tax' => '2']]]);
        $this->sold('store', ['4' => ['2026-05-20', '40']], $this->reading('store', '2026-05-20', missing: ['tax']));
        $this->lookAround();

        $drift = $this->got('drifts')[0];
        self::assertStringContainsString('“Tax”', $drift['says']['text']);
        self::assertContains(MetricRegistry::get('store_tax')->label, array_column($drift['touches'], 'en'));
        self::assertFalse($this->figure('store_tax', $this->ours, from: '2026-05-20', to: '2026-05-27')->isAvailable(), 'No figure, and no nought either.');
        self::assertSame('70.000', $this->figure('store_sales', $this->ours)->decimal(), 'What does not rest on it goes on.');

        $this->callAs($this->insider, 'POST', $this->address("drifts/{$drift['id']}/look"), ['why' => 'The shop sent an update last night.'])->assertOk()->assertJsonPath('data.state', 'looked');
        // The shop tells it again, and the days are read once more.
        $this->sold('store', ['4' => ['2026-05-20', '40', ['tax' => '4', 'seen_at' => '2026-05-27T10:00:00Z']]], $this->reading('store', '2026-05-27'));
        $this->lookAround();
        self::assertSame('7.000', $this->figure('store_tax', $this->ours)->decimal());
        self::assertSame([], $this->got('drifts'));
    }

    public function test_two_sides_that_differ(): void
    {
        $sees = [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE, P::FINANCE_VIEW, P::SALES_VIEW];
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise($sees);
        /** @var array<string, ConnectSource> $at */
        $at = $this->sources($this->ours);
        $this->allWasRead();
        $second = $this->userWith([P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_ADMINISTER, ...$sees], [$this->books['ours']->id]);
        $company = "/api/v1/enterprise/companies/{$this->ours->id}";
        $this->paidOut($at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026', 'expected_on' => '2026-05-18']);
        $this->moved($at['bank'], 'm-1', '291', '2026-05-18', 'PAY2026');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');

        $case = $this->callAs($this->insider, 'GET', "{$company}/cases")->assertOk()->json('data.0');
        $told = $this->callAs($this->insider, 'GET', "{$company}/cases/{$case['id']}")->assertOk()->json('data');
        self::assertSame(['Payout and bank', 'It does not agree', '294.000', '291.000', '3.000'], [$told['kind']['title']['text'], $told['reason']['title']['text'], $told['expected']['value'], $told['observed']['value'], $told['difference']['value']]);
        self::assertSame('A booked bank movement over this amount that carries the reference of the payout.', $told['closes']['text']);
        self::assertSame([['One movement is tied to it.', 'ترتبط به حركة واحدة.']], array_map(static fn (array $one): array => [$one['text'], $one['text_ar']], $told['notes']));

        // Nobody said yet how much one person may let stand, so another one has to agree to that first.
        $this->callAs($this->insider, 'POST', "{$company}/cases/tolerances", ['kind' => 'by_hand', 'amount' => '10', 'currency' => 'KWD', 'why' => 'As agreed with finance.'])->assertCreated();
        $asked = $this->callAs($second, 'GET', "{$company}/cases/tolerances")->assertOk()->json('data.requests.0');
        $this->callAs($second, 'POST', "{$company}/cases/requests/{$asked['id']}/approve", ['seen_digest' => $asked['digest']])->assertOk();
        $this->callAs($this->insider, 'POST', "{$company}/cases/{$case['id']}/accept", ['why' => 'The bank kept its charge.', 'lock_version' => $told['lock_version']])->assertOk()
            ->assertJsonPath('data.state.key', 'accepted')->assertJsonPath('data.accepted.why', 'The bank kept its charge.');

        // Where the amounts move afterwards it is open again, whatever was accepted.
        $this->moved($at['bank'], 'm-1', '290', '2026-05-18', 'PAY2026', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->callAs($this->insider, 'GET', "{$company}/cases/{$case['id']}")->assertOk()->assertJsonPath('data.state.key', 'reopened');
    }
}
