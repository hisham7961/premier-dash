<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period of one budget — V3 §37.
 *
 * LOCAL management planning. Never written to Odoo (§58), and never added to an accounting figure:
 * the comparison publishes budget and actual side by side, each labelled, because §37 and §36 both
 * forbid presenting a plan as a result.
 *
 * The period is stored as explicit dates as well as a type, so a budget set for March still
 * describes March after the code's idea of "this month" has moved on.
 */
class Budget extends Model
{
    use CompanyScoped;
    use HasFactory;

    /** @var list<string> */
    public const PERIOD_TYPES = ['month', 'quarter', 'year'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'amount' => 'decimal:6',
            'plan_amount' => 'decimal:6',
            'alert_at_percent' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BudgetPlan::class, 'budget_plan_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** The key a budget and its progress are addressed by in a comparison. */
    public function subjectKey(): string
    {
        return implode('|', [
            $this->company_id,
            $this->measure,
            $this->scope,
            $this->member_key,
            $this->period_start->toDateString(),
            $this->period_end->toDateString(),
        ]);
    }
}
