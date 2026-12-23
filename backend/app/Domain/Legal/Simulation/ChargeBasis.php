<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

/**
 * What a rate rule may say it is charged on, where a scenario has to work the charge out.
 *
 * A rate is half of a charge. "Five per cent" of a value and of a value plus its duty are different
 * amounts, and a contribution an employer pays is a different figure from one taken out of pay. A
 * rule's `basis` says which, in one of these words. A rule that uses any other, or none, is shown
 * and never applied: its rate is known and what it would come to is not.
 */
final class ChargeBasis
{
    /** The declared value of goods. */
    public const CUSTOMS_VALUE = 'customs_value';

    /** The declared value together with the duty on it. */
    public const CUSTOMS_VALUE_AND_DUTY = 'customs_value_plus_duty';

    public const EMPLOYER_ON_SALARY = 'employer_salary';

    public const EMPLOYEE_ON_SALARY = 'employee_salary';

    /** A fixed amount for each person, as often as the rule's `applies_per` says. */
    public const EMPLOYER_PER_PERSON = 'employer_per_person';

    public const EMPLOYEE_PER_PERSON = 'employee_per_person';

    /** The profit of a year, or a band of it, as `ProfitBand` reads one. */
    public const PROFIT = 'taxable_profit';

    /** Whether this is what goods are charged as they cross a border. Such a rate is not the one on a sale. */
    public static function isAtTheBorder(mixed $basis): bool
    {
        return in_array($basis, [self::CUSTOMS_VALUE, self::CUSTOMS_VALUE_AND_DUTY], true);
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::CUSTOMS_VALUE => ['en' => 'the declared value', 'ar' => 'القيمة المصرَّح بها'],
            self::CUSTOMS_VALUE_AND_DUTY => ['en' => 'the declared value and the duty', 'ar' => 'القيمة المصرَّح بها مع الرسم الجمركي'],
            self::EMPLOYER_ON_SALARY => ['en' => 'salaries, paid by the employer', 'ar' => 'الرواتب، ويدفعها صاحب العمل'],
            self::EMPLOYEE_ON_SALARY => ['en' => 'salaries, deducted from pay', 'ar' => 'الرواتب، وتُقتطع من الأجر'],
            self::EMPLOYER_PER_PERSON => ['en' => 'each person, paid by the employer', 'ar' => 'كل شخص، ويدفعها صاحب العمل'],
            self::EMPLOYEE_PER_PERSON => ['en' => 'each person, deducted from pay', 'ar' => 'كل شخص، وتُقتطع من الأجر'],
            self::PROFIT => ['en' => 'the profit', 'ar' => 'الربح'],
        ];
    }
}
