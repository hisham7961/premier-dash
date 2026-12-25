<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\Methods;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;

/**
 * A day, a week and a month that would fit this office, from who works there and what they can do. It is a proposal:
 * nothing of it is written, and nothing comes until a person sets it, at the hour that suits the company.
 */
final readonly class DayThatFits
{
    /** What comes when, of which one the first is taken that somebody here can do. @var array<string, array{0: string, 1: string, 2: int|null, 3: list<string>}> */
    private const PARTS = [
        'data_first' => ['day', '07:30', null, ['coverage_check', 'data_check']],
        'money' => ['day', '08:00', null, ['cash_outlook', 'finance_picture', 'receivables_check']],
        'market_and_strategy' => ['workday', '08:15', null, ['price_watch', 'state_of_the_strategy', 'reputation_check']],
        'brief' => ['day', '08:30', null, ['area_brief', 'operations_brief']],
        'during_the_day' => ['workday', '13:00', null, ['follow_up_of_plans', 'operations_brief', 'customer_review']],
        'end_of_the_day' => ['day', '18:00', null, []],
        'week' => ['week', '09:00', 1, ['sales_review', 'stock_plan', 'state_of_the_strategy']],
        'month' => ['month', '09:00', 1, ['before_the_closing', 'finance_review', 'expense_review']],
        'quarter' => ['quarter', '09:00', 5, ['health_of_compliance', 'tax_position', 'risk_check']],
    ];

    public function __construct(private OfficeHours $hours) {}

    /** @return list<array{key: string, does: string, every: string, at: string, on_day: int|null, method: string|null, names: array{en: string, ar: string}, deployment: WorkforceDeployment|null, stands: int|null, why_not: string|null}> */
    public function of(WorkforceOffice $office): array
    {
        $methods = Methods::all();
        $there = WorkforceSchedule::query()->where('office_id', $office->id)->where('state', '<>', WorkforceSchedule::ENDED)->orderBy('id')->get(['id', 'does', 'method_key', 'skill_key', 'every']);
        $staff = WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->where('level', '>=', 2)->with(['version', 'employee', 'department'])->orderBy('id')->get()
            ->filter(static fn (WorkforceDeployment $one): bool => $one->version !== null);
        $offDays = $this->hours->of($office)['off_days'] ?? [];
        // The week begins on the first day after its weekend, wherever that is.
        $first = array_find(range(1, 7), static fn (int $day): bool => ! in_array($day, $offDays, true) && in_array(($day + 5) % 7 + 1, $offDays, true)) ?? 1;
        $told = [];

        foreach (self::PARTS as $key => [$every, $at, $on, $kinds]) {
            $isTheEnd = $kinds === [];
            $method = $who = null;

            foreach ($kinds as $kind) {
                $who = $staff->first(static fn (WorkforceDeployment $one): bool => $methods[$kind]->isFor(array_keys(Terms::read($one->version->terms)->skills)));

                if ($who !== null) {
                    $method = $kind;
                    break;
                }
            }

            $stands = $isTheEnd ? $there->firstWhere('does', WorkforceSchedule::DAY_END) : ($method === null ? null : $there->first(static fn (WorkforceSchedule $one): bool => $one->method_key === $method && $one->every === $every));
            $told[] = [
                'key' => $key, 'does' => $isTheEnd ? WorkforceSchedule::DAY_END : WorkforceSchedule::WORK, 'every' => $every, 'at' => $at, 'on_day' => $every === 'week' ? $first : $on, 'method' => $method,
                'names' => ['en' => (string) __('workforce_ops.fits.'.$key, [], 'en'), 'ar' => (string) __('workforce_ops.fits.'.$key, [], 'ar')],
                'deployment' => $who, 'stands' => $stands?->id, 'why_not' => $isTheEnd || $method !== null ? null : 'nobody_here_can_do_it',
            ];
        }

        return $told;
    }
}
