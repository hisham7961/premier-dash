<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\Budget;
use App\Models\BudgetPlan;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns a plan into the periods it covers — V3 §37's "recurring monthly budgets and annual plans".
 *
 * A plan is a rule; a budget row is a promise about one month. Writing the rows out rather than
 * computing them on the fly is deliberate, and the reason is editing: a January marketing spend of
 * twice the usual is a real plan, not a rounding to be smoothed away, and a rule with no rows has
 * nowhere to record it. The rows carry the plan's id, so a change to the rule can rewrite the
 * months that have not been touched and leave the ones that have.
 *
 * ## What a regeneration will and will not overwrite
 *
 * A month whose amount still matches what the plan says it should be is the plan's own work, and a
 * regeneration rewrites it. A month an owner has since changed by hand is not, and a regeneration
 * leaves it and reports it. Anything else would mean editing the annual figure silently discards
 * twelve deliberate decisions, which is the sort of data loss that is noticed a quarter later.
 */
final class BudgetPlanner
{
    /**
     * Write out a plan's periods, and say what was done.
     *
     * Everything in one transaction: a plan whose months are half written is worse than a plan
     * with none, because the missing half reads as a budget of nought rather than as an error.
     *
     * @return array{created: int, updated: int, kept: list<array<string, mixed>>}
     */
    public function generate(BudgetPlan $plan): array
    {
        $amounts = $plan->monthlyAmounts();
        $created = 0;
        $updated = 0;
        $kept = [];

        DB::transaction(function () use ($plan, $amounts, &$created, &$updated, &$kept): void {
            foreach ($amounts as $index => $amount) {
                $start = CarbonImmutable::create($plan->fiscal_year, $index + 1, 1, 0, 0, 0, BusinessTime::zone());
                $end = $start->endOfMonth()->startOfDay();

                $existing = Budget::query()
                    ->where('company_id', $plan->company_id)
                    ->where('measure', $plan->measure)
                    ->where('scope', $plan->scope)
                    ->where('member_key', $plan->member_key)
                    ->where('period_start', $start->toDateString())
                    ->where('period_end', $end->toDateString())
                    ->first();

                if ($existing === null) {
                    Budget::query()->create([
                        'budget_plan_id' => $plan->id,
                        'company_id' => $plan->company_id,
                        'measure' => $plan->measure,
                        'scope' => $plan->scope,
                        'member_key' => $plan->member_key,
                        'member_label' => $plan->member_label,
                        'period_type' => 'month',
                        'period_start' => $start->toDateString(),
                        'period_end' => $end->toDateString(),
                        'amount' => $amount,
                        'plan_amount' => $amount,
                        'currency_code' => $plan->currency_code,
                        'alert_at_percent' => $plan->alert_at_percent,
                        'note' => $plan->note,
                        'created_by' => $plan->created_by,
                    ]);

                    $created++;

                    continue;
                }

                if ($existing->budget_version_id !== null) {
                    $kept[] = [
                        'id' => (int) $existing->id,
                        'period_start' => $start->toDateString(),
                        'amount' => (string) $existing->amount,
                        'currency_code' => (string) $existing->currency_code,
                        'reason' => 'This month was approved in a version of the budget and has been left as it is.',
                        'reason_ar' => 'هذا الشهر معتمَد في نسخة من الميزانية وقد تُرك كما هو.',
                    ];

                    continue;
                }

                if ($this->wasChangedByHand($existing, $plan)) {
                    $kept[] = [
                        'id' => (int) $existing->id,
                        'period_start' => $start->toDateString(),
                        'amount' => (string) $existing->amount,
                        'currency_code' => (string) $existing->currency_code,
                        'reason' => 'This month was set by hand and has been left as it is.',
                        'reason_ar' => 'هذا الشهر مُعدَّل يدوياً وقد تُرك كما هو.',
                    ];

                    continue;
                }

                $existing->forceFill([
                    'budget_plan_id' => $plan->id,
                    'member_label' => $plan->member_label,
                    'amount' => $amount,
                    'plan_amount' => $amount,
                    'currency_code' => $plan->currency_code,
                    'alert_at_percent' => $plan->alert_at_percent,
                ])->save();

                $updated++;
            }
        });

        return ['created' => $created, 'updated' => $updated, 'kept' => $kept];
    }

    /**
     * Whether this month carries an amount the plan did not put there.
     *
     * Three ways it can be the owner's and not the plan's: it belongs to another plan, it belongs
     * to no plan at all, or its amount no longer matches the figure this plan recorded writing
     * there. The third is read from `plan_amount` and not inferred — an earlier draft compared the
     * month against what the plan says *now*, which gets the answer exactly backwards on the one
     * edit that matters: when the plan's own amount is what changed, every month it ever wrote
     * stops matching, every month reads as hand-edited, and the regeneration updates nothing.
     *
     * Compared as decimals and not as strings: `5000.000000` and `5000` are the same amount, and a
     * string comparison would call every month hand-edited for the opposite reason.
     */
    private function wasChangedByHand(Budget $budget, BudgetPlan $plan): bool
    {
        if ($budget->budget_plan_id === null || (int) $budget->budget_plan_id !== (int) $plan->id) {
            return true;
        }

        if ($budget->plan_amount === null) {
            return true;
        }

        return BigDecimal::of((string) $budget->amount)
            ->compareTo(BigDecimal::of((string) $budget->plan_amount)) !== 0;
    }

    /**
     * The real boundaries of the period a date falls in.
     *
     * Snapping on write rather than trusting the client, for the reason `TargetController` gives:
     * a budget entered on the 14th still covers the whole month, and two budgets for "March" set
     * from different days of it are the same budget and must collide on the unique index rather
     * than both be stored.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function boundsFor(string $date, string $periodType): array
    {
        $anchor = CarbonImmutable::parse($date, BusinessTime::zone());

        return match ($periodType) {
            'month' => [$anchor->startOfMonth(), $anchor->endOfMonth()->startOfDay()],
            'quarter' => [$anchor->firstOfQuarter(), $anchor->lastOfQuarter()->startOfDay()],
            'year' => [$anchor->startOfYear(), $anchor->endOfYear()->startOfDay()],
            default => throw new \InvalidArgumentException("Unknown budget period '{$periodType}'."),
        };
    }
}
