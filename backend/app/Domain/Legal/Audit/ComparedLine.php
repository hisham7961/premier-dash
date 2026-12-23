<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

/**
 * How one thing stands that a period was compared by: a duty of a year, or the tax of one company in one
 * place.
 *
 * None of these says that a law was kept or broken. They say what is on record beside what the rules of
 * then asked for, and where the two could not be set beside each other.
 */
final class ComparedLine
{
    /** It is on record: done, or an amount that agrees. */
    public const ON_RECORD = 'on_record';

    /** It is on record, with a day after the last one the rules gave. */
    public const AFTER_ITS_DAY = 'after_its_day';

    /** The amount on record is another one. */
    public const DIFFERS = 'differs';

    /** Nobody recorded anything about it. */
    public const NOTHING_ON_RECORD = 'nothing_on_record';

    /** The rules gave no tax for the period, and nobody recorded anything about it either. */
    public const NO_TAX_CAME_OUT = 'no_tax_came_out';

    /** Nothing is on record, and its last day has not come yet, as with the return of a December. */
    public const NOT_DUE_YET = 'not_due_yet';

    /** What is on record says it was not done, or was turned down with nothing in its place. */
    public const NOT_MET = 'not_met';

    /** Whether it was asked for, or whether it was done, is not settled by what is known. */
    public const NOT_SETTLED = 'not_settled';

    /** A relief in force then took it away. */
    public const EXCUSED = 'excused';

    /** A limit that was not passed, so that it asked for nothing. */
    public const NOT_REACHED = 'not_reached';

    /** @var list<string> */
    public const ALL = [
        self::ON_RECORD, self::AFTER_ITS_DAY, self::DIFFERS, self::NOTHING_ON_RECORD, self::NOT_DUE_YET,
        self::NOT_MET, self::NOT_SETTLED, self::EXCUSED, self::NOT_REACHED, self::NO_TAX_CAME_OUT,
    ];

    /** @var list<string> those a person has something to do about */
    public const OPEN = [self::AFTER_ITS_DAY, self::DIFFERS, self::NOTHING_ON_RECORD, self::NOT_MET, self::NOT_SETTLED];
}
