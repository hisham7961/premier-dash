<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/** Every check there is, in the order it is made and told. Whoever adds one or changes what one means raises the version. */
final class CheckList
{
    /** Kept with every check, so that a result of last month is read by the list of last month. */
    public const VERSION = 1;

    /** @return list<Before\BeforeCheck> */
    public static function before(): array
    {
        return [new Before\MayBeWorkedOn, new Before\StaysInItsOffice, new Before\SaysWhatItIsFor, new Before\CanBeDone, new Before\IsPaidFor, new Before\ReadsFreshBooks, new Before\SomebodyCanLook];
    }

    /** @return list<Checks\Check> */
    public static function after(): array
    {
        return [
            new Checks\IsOfThisOffice, new Checks\MayBeReadByItsReaders, new Checks\AgreesWithTheEngine, new Checks\WordsKeepToTheFigures, new Checks\MoneyIsNamed, new Checks\LawHasItsRule, new Checks\ClaimsNoAct, new Checks\CarriesNoInstruction,
            new Checks\IsWhatWasAsked, new Checks\HasItsSources, new Checks\SaysWhatIsMissing, new Checks\ResearchHasItsPages, new Checks\IsFreshEnough, new Checks\AgreesWithOtherWork,
        ];
    }

    /** Whether a person may put it aside with a reason: never where it guards the law, a company, a right or a figure. */
    public static function mayBeSetAside(string $key): bool
    {
        return array_any(self::after(), static fn (Checks\Check $one): bool => $one->key() === $key && $one->severity() !== Severity::Critical);
    }

    /** @return list<array{key: string, moment: string, severity: string, may_be_set_aside: bool}> */
    public static function all(): array
    {
        return [
            ...array_map(static fn (Before\BeforeCheck $one): array => ['key' => $one->key(), 'moment' => 'before', 'severity' => $one->severity()->value, 'may_be_set_aside' => false], self::before()),
            ...array_map(static fn (Checks\Check $one): array => ['key' => $one->key(), 'moment' => 'after', 'severity' => $one->severity()->value, 'may_be_set_aside' => self::mayBeSetAside($one->key())], self::after()),
        ];
    }
}
