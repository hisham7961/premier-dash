<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSpend;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The money.
 *
 * Two mistakes are being engineered against here, and both of them are the kind that is only
 * noticed on a bill.
 *
 * **Counting afterwards.** Call the model, record the cost, compare the total with the limit —
 * and two requests in flight both read a budget with room in it and both spend it. The hold is
 * taken before the request for that reason, under a lock, with what is held counted exactly
 * like what is spent.
 *
 * **Reading absent as zero.** The gateway does not always report a cost. Settling such a call
 * at nothing makes the budget drift from the truth with every one of them, and the brief names
 * it: *"Do not treat missing cost metadata as a known zero-cost request."*
 */
final class BudgetKeeperTest extends TestCase
{
    use RefreshDatabase;

    private BudgetKeeper $keeper;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->keeper = new BudgetKeeper;
        $this->user = $this->userWith([Permissions::DASHBOARD_VIEW]);
    }

    private function model(array $attributes = [], array $providerAttributes = []): AiModel
    {
        static $n = 0;
        $n++;

        $provider = AiProvider::query()->create(array_merge([
            'key' => 'provider-'.$n,
            'name' => 'Provider '.$n,
            'name_ar' => 'مزوّد '.$n,
            'kind' => 'openai',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
        ], $providerAttributes));

        return AiModel::query()->create(array_merge([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'model-'.$n,
            'name' => 'Model '.$n,
            'name_ar' => 'نموذج '.$n,
            'generation_ok' => true,
            'generation_at' => now(),
            // 3 USD per million in, 15 out — the shape of a real price list.
            'cost_input_per_million' => '3.0000',
            'cost_output_per_million' => '15.0000',
            'is_enabled' => true,
        ], $attributes))->fresh(['provider']);
    }

    private function budget(string $limit, array $attributes = []): AiBudget
    {
        return AiBudget::query()->create(array_merge([
            'scope' => AiBudget::GLOBAL,
            'period' => AiBudget::MONTHLY,
            'limit_usd' => $limit,
            'is_enabled' => true,
        ], $attributes));
    }

    // ─── The estimate ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_estimate_comes_from_the_models_own_prices(): void
    {
        // 100,000 prompt tokens at 3/M = 0.30; 2,000 completion at 15/M = 0.03.
        $this->assertSame('0.330000', $this->keeper->estimate($this->model(), 100_000, 2_000));
    }

    #[Test]
    public function the_estimate_rounds_up_rather_than_down(): void
    {
        // 0.0000003 USD. Rounded down it is free; a fraction of a cent rounded down a thousand
        // times is a cent the budget never saw.
        $cheap = $this->model(['cost_input_per_million' => '0.3000', 'cost_output_per_million' => '0.3000']);

        $this->assertSame('0.000001', $this->keeper->estimate($cheap, 1, 0));
        // And an exact figure is not inflated by the rounding.
        $this->assertSame('0.000018', $this->keeper->estimate($this->model(), 1, 1));
    }

    #[Test]
    public function a_price_nobody_recorded_cannot_be_budgeted_against(): void
    {
        $unpriced = $this->model(['cost_input_per_million' => null, 'cost_output_per_million' => null]);
        $this->budget('10.000000');

        try {
            $this->keeper->reserve($unpriced, $this->user, 1000, 100);
            $this->fail('An unpriced model must not be estimated at zero while a budget applies.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::BUDGET_EXCEEDED, $e->failure);
            $this->assertStringContainsString('not recorded', $e->getMessage());
        }
    }

    #[Test]
    public function an_unpriced_model_is_allowed_when_nothing_is_capped(): void
    {
        $unpriced = $this->model(['cost_input_per_million' => null, 'cost_output_per_million' => null]);

        $reservation = $this->keeper->reserve($unpriced, $this->user, 1000, 100);

        // Recorded at zero, because there is nothing to compare it with — but recorded, so a
        // budget set tomorrow can say what this month cost.
        $this->assertSame('0', $reservation->estimate);
        $this->assertDatabaseCount('ai_spend', 1);
    }

    // ─── The gate ─────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_call_that_fits_the_budget_is_held_and_allowed(): void
    {
        $this->budget('1.000000');

        $reservation = $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);

        $this->assertSame('0.330000', $reservation->estimate);
        $this->assertSame(AiSpend::RESERVED, $reservation->row->state);
    }

    #[Test]
    public function a_call_that_does_not_fit_is_refused(): void
    {
        $this->budget('0.100000');

        try {
            $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);
            $this->fail('expected a refusal');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::BUDGET_EXCEEDED, $e->failure);
            $this->assertFalse($e->worthRetrying());
        }

        $this->assertDatabaseCount('ai_spend', 0);
    }

    #[Test]
    public function a_hold_that_has_not_settled_still_counts(): void
    {
        // The race this whole design exists for: without counting holds, these two both see a
        // budget with room in it and the limit is passed by however many were in flight.
        $this->budget('0.500000');
        $model = $this->model();

        $this->keeper->reserve($model, $this->user, 100_000, 2_000);

        try {
            $this->keeper->reserve($model, $this->user, 100_000, 2_000);
            $this->fail('An unsettled hold is money that is going to be gone.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::BUDGET_EXCEEDED, $e->failure);
        }
    }

    #[Test]
    public function a_released_hold_gives_the_money_back(): void
    {
        $this->budget('0.500000');
        $model = $this->model();

        $first = $this->keeper->reserve($model, $this->user, 100_000, 2_000);
        $this->keeper->release($first);

        // The call never happened, so the next one fits again.
        $second = $this->keeper->reserve($model, $this->user, 100_000, 2_000);

        $this->assertSame(AiSpend::RESERVED, $second->row->state);
        $this->assertSame(AiSpend::RELEASED, $first->row->fresh()->state);
    }

    #[Test]
    public function the_tighter_of_two_budgets_refuses_first(): void
    {
        $this->budget('10.000000');
        $this->budget('0.100000', ['scope' => AiBudget::PER_USER, 'user_id' => $this->user->id]);

        try {
            $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);
            $this->fail('expected a refusal');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::BUDGET_EXCEEDED, $e->failure);
        }
    }

    #[Test]
    public function one_persons_budget_does_not_bind_another(): void
    {
        $other = $this->userWith([Permissions::DASHBOARD_VIEW]);
        $this->budget('0.100000', ['scope' => AiBudget::PER_USER, 'user_id' => $other->id]);

        $reservation = $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);

        $this->assertSame(AiSpend::RESERVED, $reservation->row->state);
    }

    #[Test]
    public function a_disabled_budget_does_not_refuse_anything(): void
    {
        $this->budget('0.000001', ['is_enabled' => false]);

        $this->assertSame(
            AiSpend::RESERVED,
            $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000)->row->state,
        );
    }

    #[Test]
    public function spending_in_an_earlier_window_does_not_count_against_this_one(): void
    {
        $this->budget('0.500000', ['period' => AiBudget::DAILY]);
        $model = $this->model();

        AiSpend::query()->create([
            'ai_model_id' => $model->id,
            'user_id' => $this->user->id,
            'state' => AiSpend::SETTLED,
            'estimated_cost' => '0.400000',
            'actual_cost' => '0.400000',
            'cost_known' => true,
            'reserved_at' => CarbonImmutable::now()->subDays(2),
            'settled_at' => CarbonImmutable::now()->subDays(2),
        ]);

        $this->assertSame(
            AiSpend::RESERVED,
            $this->keeper->reserve($model, $this->user, 100_000, 2_000)->row->state,
        );
    }

    // ─── Settling ─────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_real_cost_replaces_the_estimate(): void
    {
        $this->budget('1.000000');
        $reservation = $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);

        $row = $this->keeper->settle($reservation, '0.004120', 98_344, 1_902, 'call-abc');

        $this->assertSame(AiSpend::SETTLED, $row->state);
        $this->assertTrue($row->cost_known);
        $this->assertSame('0.004120', (string) $row->actual_cost);
        $this->assertSame('0.004120', $row->charge());
        $this->assertSame(98_344, $row->prompt_tokens);
        $this->assertSame('call-abc', $row->call_id);
    }

    #[Test]
    public function a_call_the_gateway_never_priced_settles_at_the_estimate_and_says_so(): void
    {
        // Not zero. A call nobody priced is not a free call, and settling it at nothing makes
        // the budget drift further from the truth with every one.
        $this->budget('1.000000');
        $reservation = $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);

        $row = $this->keeper->settle($reservation, null, null, null);

        $this->assertSame(AiSpend::SETTLED, $row->state);
        $this->assertFalse($row->cost_known);
        $this->assertNull($row->actual_cost);
        $this->assertSame('0.330000', $row->charge());
    }

    #[Test]
    public function a_cost_of_zero_is_a_measurement_and_not_an_absence(): void
    {
        $this->budget('1.000000');
        $reservation = $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);

        $row = $this->keeper->settle($reservation, '0', 10, 10);

        $this->assertTrue($row->cost_known);
        $this->assertSame('0.000000', $row->charge());
    }

    #[Test]
    public function a_settled_call_frees_the_difference_between_estimate_and_cost(): void
    {
        $this->budget('0.500000');
        $model = $this->model();

        $first = $this->keeper->reserve($model, $this->user, 100_000, 2_000);
        // The estimate assumed 2,000 tokens out; it used 100.
        $this->keeper->settle($first, '0.301500', 100_000, 100);

        $second = $this->keeper->reserve($model, $this->user, 50_000, 1_000);

        $this->assertSame(AiSpend::RESERVED, $second->row->state);
    }

    // ─── Reporting ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_standing_says_how_much_of_itself_is_measured(): void
    {
        $budget = $this->budget('1.000000', ['warn_at_fraction' => '0.800']);
        $model = $this->model();

        $measured = $this->keeper->reserve($model, $this->user, 100_000, 2_000);
        $this->keeper->settle($measured, '0.330000', 100_000, 2_000);

        $guessed = $this->keeper->reserve($model, $this->user, 100_000, 2_000);
        $this->keeper->settle($guessed, null, null, null);

        $standing = $this->keeper->standing($budget->fresh());

        $this->assertSame('0.660000', $standing['committed']);
        $this->assertSame('0.340000', $standing['remaining']);
        // Half of what was committed is an estimate. A report that cannot say so is claiming a
        // precision it does not have.
        $this->assertSame('0.330000', $standing['unmeasured']);
        $this->assertFalse($standing['warn']);
    }

    #[Test]
    public function the_warning_fires_before_the_refusal_does(): void
    {
        $budget = $this->budget('0.400000', ['warn_at_fraction' => '0.800']);
        $this->keeper->reserve($this->model(), $this->user, 100_000, 2_000);

        $standing = $this->keeper->standing($budget->fresh());

        $this->assertTrue($standing['warn']);
        $this->assertGreaterThan(0.8, $standing['fraction']);
        $this->assertSame('0.070000', $standing['remaining']);
    }

    #[Test]
    public function an_overspent_budget_reports_nothing_remaining_rather_than_a_negative(): void
    {
        $budget = $this->budget('0.100000');

        AiSpend::query()->create([
            'ai_model_id' => $this->model()->id,
            'user_id' => $this->user->id,
            'state' => AiSpend::SETTLED,
            'estimated_cost' => '0.500000',
            'actual_cost' => '0.500000',
            'cost_known' => true,
            'reserved_at' => CarbonImmutable::now(),
            'settled_at' => CarbonImmutable::now(),
        ]);

        $this->assertSame('0.000000', $this->keeper->standing($budget->fresh())['remaining']);
    }

    // ─── Development costs nothing ────────────────────────────────────────────────────────

    #[Test]
    public function the_mock_provider_holds_nothing_and_needs_no_budget(): void
    {
        // Which is what lets the whole test suite and every development run cost nothing, with
        // no budget configured anywhere.
        $mock = $this->model(
            ['cost_input_per_million' => null, 'cost_output_per_million' => null],
            ['kind' => AiProvider::KIND_MOCK, 'is_local' => true],
        );
        $this->budget('0.000001');

        $reservation = $this->keeper->reserve($mock, $this->user, 1_000_000, 1_000_000);

        $this->assertSame('0', $reservation->estimate);
    }

    // ─── Holds that were abandoned ────────────────────────────────────────────────────────

    #[Test]
    public function a_hold_left_behind_by_a_dead_request_is_swept_up(): void
    {
        $this->budget('0.500000');
        $model = $this->model();

        // A worker killed mid-request. Enough of these refuse calls the owner can afford.
        AiSpend::query()->create([
            'ai_model_id' => $model->id,
            'user_id' => $this->user->id,
            'state' => AiSpend::RESERVED,
            'estimated_cost' => '0.400000',
            'reserved_at' => CarbonImmutable::now()->subHour(),
        ]);

        $reservation = $this->keeper->reserve($model, $this->user, 100_000, 2_000);

        $this->assertSame(AiSpend::RESERVED, $reservation->row->state);
        $this->assertSame(1, AiSpend::query()->where('state', AiSpend::RELEASED)->count());
    }

    #[Test]
    public function a_hold_still_in_flight_is_not_swept_out_from_under_itself(): void
    {
        $this->budget('1.000000');
        $model = $this->model();

        $inFlight = $this->keeper->reserve($model, $this->user, 100_000, 2_000);
        $this->keeper->reserve($model, $this->user, 1_000, 100);

        // A slow completion is exactly the case where the sweep must not fire.
        $this->assertSame(AiSpend::RESERVED, $inFlight->row->fresh()->state);
    }
}
