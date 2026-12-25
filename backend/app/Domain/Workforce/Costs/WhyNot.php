<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\Bound;
use App\Models\AiBudget;

/**
 * Why work is not paid for now, by a key of `workforce_cost.why`. A run that stops for one of them leaves its order
 * with that key as the reason, and the cost center finds it there.
 */
final class WhyNot
{
    public const NO_BUDGET = 'no_budget';

    public const OFFICE_LIMIT = 'office_limit';

    public const DEPARTMENT_LIMIT = 'department_limit';

    public const ROLE_LIMIT = 'role_limit';

    public const EMPLOYEE_LIMIT = 'employee_limit';

    public const PROJECT_LIMIT = 'project_limit';

    public const ORDER_LIMIT = 'order_limit';

    public const RUN_LIMIT = 'run_limit';

    public const INSTALLATION_LIMIT = 'installation_limit';

    public const OUT_OF_PAGES = 'out_of_pages';

    public const OUT_OF_TIME = 'out_of_time';

    public const TOO_MANY_AT_ONCE = 'too_many_at_once';

    public const COST_NOT_KNOWN = 'cost_not_known';

    public const OFFICE_RESTS = 'office_rests';

    /** @var list<string> */
    public const ALL = [self::NO_BUDGET, self::OFFICE_LIMIT, self::DEPARTMENT_LIMIT, self::ROLE_LIMIT, self::EMPLOYEE_LIMIT, self::PROJECT_LIMIT, self::ORDER_LIMIT, self::RUN_LIMIT,
        self::INSTALLATION_LIMIT, self::OUT_OF_PAGES, self::OUT_OF_TIME, self::TOO_MANY_AT_ONCE, self::COST_NOT_KNOWN, self::OFFICE_RESTS];

    /** @return array{text: string, text_ar: string} */
    public static function says(string $why): array
    {
        return ['text' => (string) __('workforce_cost.why.'.$why, [], 'en'), 'text_ar' => (string) __('workforce_cost.why.'.$why, [], 'ar')];
    }

    public static function of(AiBudget|Bound $full): string
    {
        if ($full instanceof Bound) {
            return match ($full->of) {
                Bound::RUN => self::RUN_LIMIT,
                Bound::ORDER => self::ORDER_LIMIT,
                default => self::EMPLOYEE_LIMIT,
            };
        }

        return match (true) {
            $full->scope !== AiBudget::WORKFORCE => self::INSTALLATION_LIMIT,
            $full->period === AiBudget::PER_RUN => self::RUN_LIMIT,
            $full->workforce_deployment_id !== null => self::EMPLOYEE_LIMIT,
            $full->workforce_role !== null => self::ROLE_LIMIT,
            $full->workforce_department_id !== null => self::DEPARTMENT_LIMIT,
            $full->workforce_project_id !== null => self::PROJECT_LIMIT,
            default => self::OFFICE_LIMIT,
        };
    }
}
