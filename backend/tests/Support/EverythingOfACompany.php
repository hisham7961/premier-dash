<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Fabric\Intake\Persons;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\BudgetVersion;
use App\Models\ComplianceRecord;
use App\Models\ConnectAccount;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A company that has everything: something of each dataset, what was agreed, planned, written and improved, in days before
 * now. A piece whose pages need a fact that is not here adds it here, and every walk over the center has it.
 */
trait EverythingOfACompany
{
    use EnterpriseWorld;
    use ToldOfTechnology;

    /** Whatever a piece needs for its views to have something to say. */
    private function everything(LegalEntity $company): void
    {
        $sources = $this->sources($company);
        ConnectAccount::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->update(['answered_at' => now()]);
        $order = static fn (string $key, int $days): array => [
            'key' => $key, 'seen_at' => now()->subDays($days)->toIso8601ZuluString(), 'number' => $key, 'placed_at' => now()->subDays($days)->toIso8601ZuluString(), 'state' => 'completed',
            'currency' => 'KWD', 'goods' => '10', 'total' => '10', 'children' => ['order_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 2, 'unit_price' => '5', 'total' => '10', 'cost' => '2']]],
        ];
        $somebody = $this->unattended($company, fn (): string => app(Persons::class)->digest((int) $company->id, 'customer', 'somebody@example.test'));
        $this->takeIn($sources['store'], 'orders', [[...$order('1001', 2), 'customer' => $somebody], $order('1002', 9), $order('1003', 40),
            // And some that a platform nobody connected was paid for.
            ...array_map(static fn (int $one): array => [...$order((string) (2000 + $one), 3), 'came_source' => 'elsewhere', 'came_medium' => 'cpc'], range(1, 5))]);
        $this->takeIn($sources['store'], 'listings', [['key' => 'l1', 'product_key' => 'a', 'sku' => 'ABC', 'name' => 'Article', 'state' => 'live', 'price' => '5', 'currency' => 'KWD', 'has_picture' => false]]);
        $this->takeIn($sources['gateway'], 'charges', [['key' => 'ch1', 'order_number' => '1001', 'made_at' => now()->subDay()->toIso8601ZuluString(), 'state' => 'captured', 'currency' => 'KWD', 'amount' => '10', 'captured' => '10']]);
        $this->everythingOfTechnology($company, $sources['project']);
        $this->takeIn($sources['ads'], 'campaigns', [['key' => 'c-1', 'seen_at' => now()->subDays(60)->toIso8601ZuluString(), 'level' => 'campaign', 'name' => 'Invented campaign', 'state' => 'on', 'currency' => 'KWD', 'budget_day' => '5']]);
        $this->takeIn($sources['ads'], 'creatives', [['key' => 'cr-1', 'seen_at' => now()->subDays(60)->toIso8601ZuluString(), 'campaign_key' => 'c-1', 'ad_key' => 'ad-1', 'format' => 'image', 'headline' => 'Invented picture']]);
        $this->takeIn($sources['ads'], 'ad_days', array_map(static fn (int $ago): array => [
            'key' => 'c-1/'.$ago, 'on_day' => now()->subDays($ago)->toDateString(), 'campaign_key' => 'c-1', 'ad_key' => 'ad-1', 'creative_key' => 'cr-1', 'currency' => 'KWD', 'spend' => '5', 'shown' => 1000, 'clicks' => 20, 'is_final' => true,
            'children' => ['ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'is_counted' => true, 'number' => '1', 'value' => '10']]],
        ], range(1, 40)));
        $this->takeIn($sources['table'], 'supplies', [['key' => 'P-1', 'number' => 'P-1', 'supplier_key' => 's-1', 'supplier_name' => 'Invented mill', 'state' => 'received', 'ordered_on' => now()->subDays(20)->toDateString(), 'promised_on' => now()->subDays(9)->toDateString(),
            'received_on' => now()->subDays(8)->toDateString(), 'currency' => 'KWD', 'children' => ['supply_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 100, 'unit_price' => '1']]]]]);
        $this->takeIn($sources['table'], 'freights', [['key' => 'F-1', 'mode' => 'sea', 'state' => 'arrived', 'booked_on' => now()->subDays(12)->toDateString(), 'arrived_on' => now()->subDays(2)->toDateString(), 'children' => [
            'freight_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'unit_price' => '1', 'currency' => 'KWD', 'weight_kg' => '5']], 'freight_costs' => [['key' => 'f', 'kind' => 'freight', 'amount' => '7', 'currency' => 'KWD', 'by' => 'weight']]]]]);
        $this->takeIn($sources['table'], 'stock', [['key' => 'ABC', 'on_day' => now()->toDateString(), 'place_key' => 'main', 'place_name' => 'Invented store', 'place_kind' => 'own', 'sku' => 'ABC', 'lot' => 'L-1', 'expires_on' => now()->addDays(20)->toDateString(), 'on_hand' => 40, 'free' => 40]]);
        $this->takeIn($sources['carrier'], 'parcels', [['key' => 'pc-1', 'order_number' => '1001', 'direction' => 'out', 'state' => 'delivered', 'carrier' => 'one', 'made_at' => now()->subDays(2)->toIso8601ZuluString(), 'delivered_at' => now()->subDay()->toIso8601ZuluString(), 'country' => 'KW', 'price' => '1', 'currency' => 'KWD', 'pieces' => 1]]);
        $this->takeIn($sources['store'], 'returns', [['key' => 'r-1', 'order_key' => '1002', 'kind' => 'return', 'stage' => 'received', 'reason' => 'Too small', 'made_at' => now()->subDays(3)->toIso8601ZuluString(), 'children' => ['return_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 1, 'condition' => 'sellable']]]]]);
        // What stands at the bank, what a payer owes and sent, and cash a carrier took at a door.
        $day = static fn (int $ago): string => now()->subDays($ago)->toDateString();
        $this->takeIn($sources['bank'], 'balances', array_map(static fn (string $kind, string $amount): array => ['key' => $kind, 'at' => now()->subHour()->toIso8601ZuluString(), 'seen_at' => now()->subHour()->toIso8601ZuluString(), 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD'], ['booked', 'available', 'restricted'], ['500', '400', '100']));
        $this->takeIn($sources['bank'], 'movements', [
            ['key' => 'm1', 'state' => 'booked', 'booked_on' => $day(1), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '9.8', 'currency' => 'KWD', 'kind' => 'payout', 'reference' => 'po1'],
            ['key' => 'm2', 'state' => 'booked', 'booked_on' => $day(1), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '-2', 'currency' => 'KWD', 'kind' => 'fee'],
        ]);
        $this->takeIn($sources['gateway'], 'payouts', [
            ['key' => 'po1', 'reference' => 'po1', 'state' => 'paid', 'made_on' => $day(2), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '9.8', 'gross' => '10', 'fees' => '0.2', 'currency' => 'KWD', 'children' => ['payout_items' => [['key' => 'a', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => 'ch1', 'amount' => '10', 'fee' => '0.2', 'net' => '9.8']]]],
            ['key' => 'po2', 'state' => 'failed', 'made_on' => $day(3), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '20', 'currency' => 'KWD'],
        ]);
        $this->takeIn($sources['carrier'], 'payouts', [['key' => 'co1', 'reference' => 'co1', 'state' => 'paid', 'made_on' => $day(4), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'amount' => '9', 'gross' => '10', 'fees' => '1', 'currency' => 'KWD']]);
        $this->takeIn($sources['gateway'], 'disputes', [['key' => 'd1', 'charge_key' => 'ch1', 'opened_at' => now()->subDay()->toIso8601ZuluString(), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'state' => 'open', 'amount' => '10', 'currency' => 'KWD', 'answer_by' => now()->addDays(5)->toIso8601ZuluString()]]);
        $this->takeIn($sources['carrier'], 'parcels', [['key' => 'pa1', 'direction' => 'out', 'order_number' => '1002', 'state' => 'delivered', 'made_at' => now()->subDays(8)->toIso8601ZuluString(), 'delivered_at' => now()->subDays(6)->toIso8601ZuluString(), 'cod_collected_at' => now()->subDays(6)->toIso8601ZuluString(), 'seen_at' => now()->subDay()->toIso8601ZuluString(), 'cod_amount' => '10', 'cod_currency' => 'KWD', 'currency' => 'KWD']]);
        // What is paid by the month, and half of it used. It is paid again on the first of the next one: a month whose costs were
        // told is not due once more, so without that day nothing was due from the second of a month to its twenty-second.
        $this->takeIn($sources['project'], 'resources', [['key' => 're1', 'kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 5, 'price_month' => '50', 'currency' => 'USD', 'renews_on' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(), 'seen_at' => now()->toIso8601ZuluString()]]);
        // And the steps of work somebody keeps a log of: two cases that are done, and one that waits.
        $step = static fn (string $case, string $what, int $ago, bool $isEnd = false): array => ['key' => $case.$what, 'seen_at' => now()->toIso8601ZuluString(), 'process' => 'returns', 'case_key' => $case, 'activity' => $what, 'at' => now()->subDays($ago)->toIso8601ZuluString(), 'is_end' => $isEnd];
        // Two were done before that, of which a course of months is told; what the log begins with is not known whole.
        $before = (int) now()->subMonthNoOverflow()->startOfMonth()->addDays(6)->diffInDays(now());
        $this->takeIn($sources['store'], 'case_events', [$step('r00', 'asked', $before + 9), $step('r00', 'back', $before + 8, true), $step('r0', 'asked', $before + 3), $step('r0', 'back', $before, true), $step('r1', 'asked', 9), $step('r1', 'back', 6, true), $step('r2', 'asked', 5), $step('r2', 'back', 1, true), $step('r3', 'asked', 2)]);
        // With what two people agreed that it should come to.
        $this->unattended($company, fn () => EnterpriseTarget::query()->create([
            'legal_entity_id' => $company->id, 'process' => 'told:returns', 'measure' => 'hours', 'version' => 1, 'state' => 'approved', 'value' => '72', 'owner_id' => $this->owner->id, 'from_day' => now()->subDays(60)->toDateString(),
            'why' => 'Invented', 'proposed_by' => $this->owner->id, 'proposed_at' => now()->subDays(60), 'approved_by' => $this->insider->id, 'approved_at' => now()->subDays(60),
        ]));
        // And a budget of this year that two people agreed on, of what is advertised.
        $this->unattended($company, function () use ($company): void {
            $year = now()->startOfYear();
            $budget = BudgetVersion::query()->create([
                'legal_entity_id' => $company->id, 'series' => str_repeat('a', 64), 'number' => 1, 'measure' => 'ad_spend', 'scope' => 'company', 'member_key' => '', 'member_label' => 'The whole company', 'period_type' => 'month',
                'starts_on' => $year->toDateString(), 'ends_on' => $year->copy()->endOfYear()->toDateString(), 'spread' => 'even', 'currency_code' => 'KWD', 'basis' => 'recognised', 'total' => '1200', 'alert_at_percent' => 80,
                'rates' => [], 'ground' => [], 'writers' => [$this->owner->id], 'state' => 'draft', 'origin' => 'planned', 'why' => 'Invented', 'written_by' => $this->owner->id, 'asked_by' => $this->owner->id, 'asked_at' => now()->subDays(60),
                'decided_by' => $this->insider->id, 'decided_at' => now()->subDays(60), 'holds_from' => $year->toDateString(),
            ]);
            $budget->periods()->createMany(array_map(static fn (int $month): array => [
                'legal_entity_id' => $company->id, 'period_start' => $year->copy()->addMonths($month)->toDateString(), 'period_end' => $year->copy()->addMonths($month)->endOfMonth()->toDateString(), 'amount' => '100',
            ], range(0, 11)));
            $budget->update(['state' => 'approved']);
        });
        // Which of them are one thing is found by the rules, as every night.
        LookForWhatIsOne::dispatchSync((int) $company->id);
        TieWhatFollows::dispatchSync((int) $company->id);
        // What its contracts promise: a rebate of the mill it buys from, and what the payment company takes.
        $this->unattended($company, function () use ($company, $sources): void {
            $mill = DB::table('fabric_entities')->where('legal_entity_id', $company->id)->where('kind', 'supplier')->whereNull('joined_into_id')->value('id');
            InventedAgreements::inForce($company, $this->owner, $this->insider, 'rebate', 'Invented rebate of 5% of what is bought in a year.', ['steps' => [['from' => '10', 'percent' => '5']], 'on' => 'whole', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'KWD', 'tax' => 'net', 'less_returns' => true], ['fabric_entity_id' => $mill, 'claim_days' => 90]);
            InventedAgreements::inForce($company, $this->owner, $this->insider, 'fee', 'Invented fee of 1% of each payment.', ['per' => 'payment', 'percent' => '1', 'currency' => 'KWD'], ['connect_source_id' => $sources['gateway']->id, 'owes' => 'we']);
            // And one on record that names what it pays for by the month.
            ComplianceRecord::query()->create(['legal_entity_id' => $company->id, 'kind' => 'contract', 'label' => 'Desk Tool, yearly', 'label_ar' => 'اتفاق سنوي مختلق', 'module_key' => 'contracts', 'ends_on' => now()->addMonths(3)->toDateString()]);
        });
        // And a report was made of its figures, which can be laid beside what they come to now.
        Storage::fake('local');
        $this->actingAs($this->owner)->postJson('/api/v1/enterprise/views/data.figure_origin/file?companies='.$company->id, ['format' => 'csv', 'figure' => 'store_sales'])->assertSuccessful();
        // And somebody said what the company hangs on, and how something is done there.
        $here = "/api/v1/enterprise/companies/{$company->id}/";
        $this->actingAs($this->owner)->postJson($here.'continuity/things', ['kind' => 'payer', 'name' => 'Invented Pay', 'weight' => 'critical'])->assertCreated();
        $this->actingAs($this->owner)->postJson($here.'procedures', ['kind' => 'procedure', 'needs' => [], 'owner_id' => $this->owner->id, 'title' => 'Take back an order', 'text' => 'Pay back within 3 days.', 'because' => 'The first one.', 'steps' => []])->assertCreated();
        // And two things are improved: one is under way, and what was learned of the other one is kept.
        $begin = fn (string $what): int => $this->actingAs($this->owner)->postJson($here.'improvements', ['kind' => 'saving', 'cause' => 'paid_without_use', 'about' => $what, 'area' => 'technology', 'title' => $what, 'from_day' => $day(30), 'until_day' => $day(0), 'worth' => ['from' => '10', 'to' => '12', 'currency' => 'KWD']])->assertCreated()->json('data.id');
        $begin('Invented seats');
        $learned = $begin('Invented servers');
        $this->unattended($company, function () use ($learned, $day): void {
            [$by, $other] = [$this->owner->id, $this->insider->id];
            EnterpriseValue::query()->create(['legal_entity_id' => EnterpriseImprovement::query()->findOrFail($learned)->legal_entity_id, 'enterprise_improvement_id' => $learned, 'kind' => 'verified', 'version' => 1, 'amount_from' => '8', 'amount_to' => '8', 'currency' => 'KWD', 'from_day' => $day(20), 'until_day' => $day(1), 'ground' => ['by' => 'person'], 'beside' => 'Nothing else', 'note' => 'The bill says so', 'written_by' => $other, 'written_at' => now()]);
            DB::table('enterprise_improvements')->where('id', $learned)->update(['stage' => 'learned', 'asked_by' => $by, 'approved_by' => $other, 'approved_at' => now(), 'done_on' => $day(20), 'done_by' => $by, 'outcome' => 'won', 'lesson' => 'Ask who uses it', 'lesson_language' => 'en', 'lesson_state' => 'approved', 'lesson_by' => $by, 'lesson_read_by' => $other, 'lesson_read_at' => now(), 'ended_at' => now()]);
        });
        $this->app->forgetScopedInstances();
    }
}
