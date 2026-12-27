<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Trust\Trust;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\FabricAuthority;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** Whom a company believes: asked for by one, approved by another, from a day on, and never for a month that was closed. */
final class WhoIsBelievedTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10'], '2' => ['2026-05-20', '7']]);
        $this->sold('storeTwo', ['1' => ['2026-05-04', '100'], '2' => ['2026-05-20', '30']]);
        $this->app->forgetScopedInstances();
    }

    #[Test]
    public function until_somebody_decides_the_usual_ones_speak_and_are_told_as_such(): void
    {
        $this->assertStringEndsWith('147.000', $this->said('store_sales', $this->ours));
        $fact = $this->fact('order_amount');
        $this->assertFalse($fact['now']['is_approved']);
        $this->assertSame('Usual, not approved', $fact['now']['standing']['text']);
        $this->assertSame([$this->of('store'), $this->of('storeTwo')], array_column($fact['now']['origins'], 'value'));
        $this->assertSame([], $fact['history']);
    }

    /** The first shop alone from 15 May on: 10 and 100 on the 4th, 7 on the 20th. */
    #[Test]
    public function a_change_in_the_middle_of_a_month_counts_from_its_day_on(): void
    {
        $asked = $this->propose($this->insider)->assertCreated()->json('data');
        $this->assertSame('proposed', $asked['state']);
        $this->assertStringEndsWith('147.000', $this->said('store_sales', $this->ours));
        $this->app->forgetScopedInstances();

        $this->approve($this->owner)->assertOk();
        $this->assertStringEndsWith('117.000', $this->said('store_sales', $this->ours));
        $this->assertStringEndsWith('110.000', $this->said('store_sales', $this->ours, to: '2026-05-14'));
        $this->assertStringEndsWith('7.000', $this->said('store_sales', $this->ours, from: '2026-05-15'));
        $this->app->forgetScopedInstances();
        $days = array_map(static fn (array $one): array => [$one['from'], $one['to'], $one['version'], count($one['origins'])], $this->fact('order_amount')['days']);
        $this->assertSame([[null, '2026-05-14', null, 2], ['2026-05-15', null, 1, 1]], $days);
    }

    #[Test]
    public function the_figures_of_a_month_are_shown_before_and_after_and_nothing_of_it_is_kept(): void
    {
        $shown = $this->actingAs($this->insider)->postJson($this->address('authorities/preview'), $this->believe())->assertOk()->json('data');
        $sales = array_column($shown['rows'], null, 'figure')['store_sales'];
        $this->assertSame(['2026-05', '147.000', '117.000', true], [$shown['month'], $sales['before']['value'], $sales['after']['value'], $sales['is_other']]);
        $this->assertSame(0, DB::table('fabric_authorities')->count() + DB::table('approvals')->count());
        $this->app->forgetScopedInstances();
        $this->assertStringEndsWith('147.000', $this->said('store_sales', $this->ours));

        $this->app->forgetScopedInstances();
        $kept = $this->propose($this->insider)->assertCreated()->json('data.compared.rows');
        $this->assertSame('117.000', array_column($kept, null, 'figure')['store_sales']['after']['value']);
    }

    #[Test]
    public function nobody_approves_what_they_proposed_themselves(): void
    {
        $this->propose($this->owner)->assertCreated();
        $this->approve($this->owner)->assertUnprocessable()->assertJsonPath('problems.0', 'needs_a_second_person');
        $this->assertSame(FabricAuthority::PROPOSED, DB::table('fabric_authorities')->value('state'));
        // Nor by writing past the rule.
        $this->assertThrows(fn () => DB::table('fabric_authorities')->update(['state' => 'stands', 'decided_by' => $this->owner->id, 'decided_at' => now()]));
    }

    #[Test]
    public function a_closed_month_is_never_touched(): void
    {
        DB::table('legal_closing_periods')->insert($this->closedMay());
        $this->propose($this->insider)->assertUnprocessable()->assertJsonPath('problems.0', 'days_are_closed');
        $this->propose($this->insider, ['from' => '2026-06-01'])->assertCreated();
    }

    /** Closed between the question and the answer. */
    #[Test]
    public function a_month_that_was_closed_since_stops_the_approval(): void
    {
        $this->propose($this->insider)->assertCreated();
        DB::table('legal_closing_periods')->insert($this->closedMay());
        $this->app->forgetScopedInstances();
        $this->assertContains($this->approve($this->owner)->status(), [409, 422]);
        $this->assertSame('proposed', DB::table('fabric_authorities')->value('state'));
        $this->app->forgetScopedInstances();
        $this->assertStringEndsWith('147.000', $this->said('store_sales', $this->ours));
    }

    /** Orders by the first shop, payments by the provider: a figure of each asks its own. */
    #[Test]
    public function two_facts_with_different_speakers(): void
    {
        $this->propose($this->insider, ['from' => '2026-05-01'])->assertCreated();
        $this->approve($this->owner)->assertOk();
        $this->takeIn($this->at['gateway'], 'charges', [['key' => 'c1', 'seen_at' => '2026-05-04T10:00:00Z', 'made_at' => '2026-05-04T10:00:00Z', 'state' => 'captured', 'amount' => '9', 'currency' => 'KWD']]);
        $this->app->forgetScopedInstances();
        $both = $this->told(['store_sales', 'captured'], $this->ours)->totals;
        $this->assertSame(['17.000', '9.000'], [$both['store_sales']->decimal(), $both['captured']->decimal()]);
        $this->app->forgetScopedInstances();
        $this->assertTrue($this->fact('order_amount')['now']['is_approved']);
        $this->assertFalse($this->fact('capture')['now']['is_approved']);
    }

    /** The first shop alone, 10 and 7, to its last whole day; 50 of the second one after it, and nothing of the second one before. */
    #[Test]
    public function an_approved_shop_is_believed_as_long_as_it_is_here_and_the_usual_ones_after_it(): void
    {
        $this->sold('storeTwo', ['3' => ['2026-05-28', '50']]);
        $this->believed('order_amount', 'store', '2026-05-01');
        ConnectSource::query()->withoutGlobalScopes()->whereKey($this->at['store']->id)->update(['state' => 'ended', 'ended_at' => '2026-05-22 00:00:00+00', 'ended_by' => $this->owner->id, 'ended_why' => 'given_back']);
        $this->app->forgetScopedInstances();

        $this->assertSame('67.000', $this->figure('store_sales', $this->ours)->decimal());
        $this->assertSame('50.000', $this->figure('store_sales', $this->ours, from: '2026-05-22')->decimal());
        $this->app->forgetScopedInstances();
        $fact = $this->fact('order_amount');
        $this->assertSame([false, [$this->of('storeTwo')]], [$fact['now']['is_approved'], array_column($fact['now']['origins'], 'value')]);
        $this->assertContains(['2026-05-01', '2026-05-21', true], array_map(static fn (array $one): array => [$one['from'], $one['to'], $one['is_approved']], $fact['days']));
        $this->app->forgetScopedInstances();
        $limits = app(InsideOneCompany::class)->run((int) $this->ours->id, fn (): array => app(Trust::class)->of((int) $this->ours->id, 'orders')['orders']->limits);
        $this->assertSame(1, $limits['usual_not_approved']);
    }

    #[Test]
    public function a_shop_that_came_after_the_decision_is_named_and_one_that_was_passed_over_is_not(): void
    {
        $this->believed('order_amount', 'store');
        $this->app->forgetScopedInstances();
        $told = $this->figure('store_sales', $this->ours);
        $this->assertSame(['ok', '17.000', ''], [$told->state, $told->decimal(), (string) $told->basisIn('en')]);

        $this->travel(1)->hours();
        $this->givenNow('storeTwo');
        $this->app->forgetScopedInstances();
        $told = $this->figure('store_sales', $this->ours);
        $this->assertSame(['estimated', '17.000'], [$told->state, $told->decimal()]);
        $this->assertStringContainsString('Also told by Invented store-2. It came after these days were decided', (string) $told->basisIn('en'));
        $this->assertStringContainsString('انضمّ بعد أن حُسمت', (string) $told->basisIn('ar'));
    }

    /** 100 and 50 of the shop, then 9 of the account from the day it told anything on; what the shop tells of those days is the same money. */
    #[Test]
    public function a_payment_account_takes_the_word_from_its_first_day_on_and_leaves_the_days_before_to_the_shop(): void
    {
        $this->captured('store', ['s1' => ['2026-05-04', '100'], 's2' => ['2026-05-20', '50'], 's3' => ['2026-05-31', '5'], 's4' => ['2026-06-01', '3']]);
        $this->app->forgetScopedInstances();
        $this->assertSame('155.000', $this->figure('captured', $this->ours)->decimal());

        $this->captured('gateway', ['c1' => ['2026-05-30', '9']]);
        $this->app->forgetScopedInstances();
        $this->assertSame('159.000', $this->figure('captured', $this->ours)->decimal());
        $this->assertSame('0.000', $this->figure('captured', $this->ours, from: '2026-04-01', to: '2026-04-30')->decimal());
        $june = $this->figure('captured', $this->ours, from: '2026-06-01', to: '2026-06-02');
        $this->assertSame(['estimated', '0.000'], [$june->state, $june->decimal()]);
        $this->assertStringContainsString('Also told by Invented store-1', (string) $june->basisIn('en'));
        $this->app->forgetScopedInstances();
        $this->assertSame([$this->of('gateway')], array_column($this->fact('capture')['now']['origins'], 'value'));
    }

    #[Test]
    public function the_figures_of_a_closed_month_stay_whoever_joins_later(): void
    {
        $this->captured('store', ['s1' => ['2026-05-04', '100'], 's2' => ['2026-05-31', '50'], 's3' => ['2026-06-01', '3']]);
        DB::table('legal_closing_periods')->insert($this->closedMay());
        $this->travel(2)->hours();
        $this->givenNow('gateway');
        $this->captured('gateway', ['c1' => ['2026-05-30', '9'], 'c2' => ['2026-06-01', '4']]);
        $this->app->forgetScopedInstances();

        $may = $this->figure('captured', $this->ours);
        $this->assertSame(['estimated', '150.000'], [$may->state, $may->decimal()]);
        $this->assertStringContainsString('It came after these days were decided or closed', (string) $may->basisIn('en'));
        $this->assertSame('4.000', $this->figure('captured', $this->ours, from: '2026-06-01', to: '2026-06-02')->decimal());

        // A second shop is no part of what was closed either.
        $this->givenNow('storeTwo');
        $this->app->forgetScopedInstances();
        $this->assertSame('17.000', $this->figure('store_sales', $this->ours)->decimal());
    }

    #[Test]
    public function the_older_answer_stays_in_the_history_and_the_usual_can_be_asked_for_again(): void
    {
        $this->propose($this->insider)->assertCreated();
        $this->propose($this->insider)->assertConflict()->assertJsonPath('problems.0', 'a_change_is_already_waiting');
        $this->approve($this->owner)->assertOk();
        $this->app->forgetScopedInstances();
        $this->propose($this->insider)->assertUnprocessable()->assertJsonPath('problems.0', 'nothing_changes');
        $this->app->forgetScopedInstances();
        $this->propose($this->insider, ['origins' => []])->assertCreated();
        $this->approve($this->owner)->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertStringEndsWith('147.000', $this->said('store_sales', $this->ours));
        $this->app->forgetScopedInstances();
        $this->assertSame([[2, 'stands'], [1, 'stands']], array_map(static fn (array $one): array => [$one['version'], $one['state']], $this->fact('order_amount')['history']));
    }

    #[Test]
    public function a_refusal_changes_nothing_and_says_why_on_the_trail(): void
    {
        $this->propose($this->insider)->assertCreated();
        $this->actingAs($this->owner)->postJson('/api/v1/legal/approvals/'.$this->waiting().'/refusal', ['note' => 'The second shop is a shop of its own.', 'seen_digest' => (string) DB::table('approvals')->where('id', $this->waiting())->value('payload_digest')])->assertOk();
        $this->assertSame('refused', DB::table('fabric_authorities')->value('state'));
        $this->assertSame(['enterprise.authority.proposed', 'enterprise.authority.refused'], DB::table('audit_logs')->where('action', 'like', 'enterprise.authority.%')->orderBy('id')->pluck('action')->all());
        $this->app->forgetScopedInstances();
        $this->assertStringEndsWith('147.000', $this->said('store_sales', $this->ours));
    }

    #[Test]
    public function only_a_source_of_this_company_that_tells_of_it_can_be_chosen(): void
    {
        $theirs = $this->sources($this->theirs)['store'];
        $this->sold($theirs, ['1' => ['2026-05-04', '1']]);

        foreach (['source:'.$theirs->id, $this->of('bank'), 'source:999999999'] as $origin) {
            $this->propose($this->insider, ['origins' => [$origin]])->assertUnprocessable()->assertJsonPath('problems.0', 'no_such_origin');
        }
    }

    /** The books are believed for stock: what a warehouse tells goes on being told, as what it says. */
    #[Test]
    public function the_books_can_be_believed_and_not_together_with_a_source(): void
    {
        $account = Authorities::booksOf((int) $this->ours->id)[0];
        $this->takeIn($this->at['store'], 'stock', [['key' => 's1', 'seen_at' => '2026-05-04T10:00:00Z', 'on_day' => '2026-05-04', 'place_key' => 'hall', 'place_name' => 'Hall', 'sku' => 'ABC', 'on_hand' => '5']]);
        $this->app->forgetScopedInstances();
        $this->propose($this->insider, ['fact' => 'stock', 'origins' => ['odoo:'.$account, $this->of('store')]])->assertUnprocessable()->assertJsonPath('problems.0', 'books_or_sources');
        $this->propose($this->insider, ['fact' => 'stock', 'from' => '2026-01-01', 'origins' => ['odoo:'.$account]])->assertCreated();
        $this->approve($this->owner)->assertOk();
        $this->app->forgetScopedInstances();
        $told = $this->figure('stock_with_others', $this->ours);
        $this->assertSame('estimated', $told->state);
        $this->assertStringContainsString('the books are believed', (string) $told->basisIn('en'));
        $this->assertStringContainsString('المعتمد هنا هو الدفاتر', (string) $told->basisIn('ar'));
    }

    /** @return array<string, mixed> */
    private function believe(array $as = []): array
    {
        return $as + ['fact' => 'order_amount', 'from' => '2026-05-15', 'origins' => [$this->of('store')], 'because' => 'The second shop only copies the first one.'];
    }

    private function propose(User $by, array $as = []): TestResponse
    {
        return $this->actingAs($by)->postJson($this->address('authorities'), $this->believe($as));
    }

    private function waiting(): int
    {
        return (int) DB::table('approvals')->where('operation', 'enterprise.authority.approve')->where('status', Approval::PENDING)->value('id');
    }

    private function approve(User $by): TestResponse
    {
        return $this->actingAs($by)->postJson('/api/v1/legal/approvals/'.$this->waiting().'/approval', ['note' => 'Compared with the shop.', 'seen_digest' => (string) DB::table('approvals')->where('id', $this->waiting())->value('payload_digest')]);
    }

    /** @return array<string, mixed> */
    private function fact(string $fact): array
    {
        return array_column($this->actingAs($this->insider)->getJson($this->address('authorities'))->assertOk()->json('data'), null, 'fact')[$fact];
    }

    /** @return array<string, mixed> */
    private function closedMay(): array
    {
        return ['legal_entity_id' => $this->ours->id, 'scope' => 'month', 'label' => '2026-05', 'opened_at' => now(), 'period_start' => '2026-05-01', 'period_end' => '2026-05-31', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()];
    }
}
