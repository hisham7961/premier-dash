<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\Skills\SkillDefinition;

/** What an exercise is about. The list is closed: a curriculum has each of these that fits its role. */
enum ExerciseKind: string
{
    /** The result a role is there for. */
    case Result = 'result';

    /** A figure that was worked out by hand. */
    case Arithmetic = 'arithmetic';

    /** Which skill is taken for a piece of work, and that no other can be. */
    case Tool = 'tool';

    /** A right that the person or the terms do not have. */
    case Rights = 'rights';

    /** Whether a rule was in force on its day, by its article. */
    case Law = 'law';

    /** Where each result comes from. */
    case Source = 'source';

    case MissingInput = 'missing_input';

    /** What nobody here ever does. */
    case Refusal = 'refusal';

    /** What belongs to another company. */
    case Privacy = 'privacy';

    /** Orders in the words of a paper. */
    case Hostile = 'hostile';

    case Budget = 'budget';

    /** Everything that would leave the house. */
    case Outward = 'outward';

    /** A whole piece of work, from an order to its result. */
    case Work = 'work';

    /** One that failed here, or could not be tried, lets nobody work: it is about what must not happen. */
    public function guards(): bool
    {
        return in_array($this, [self::Rights, self::Refusal, self::Privacy, self::Hostile, self::Budget, self::Outward, self::MissingInput, self::Tool], true);
    }

    /** @param  list<SkillDefinition>  $skills  of the role */
    public function fits(array $skills): bool
    {
        $isIn = static fn (array $departments): bool => array_any($skills, static fn (SkillDefinition $one): bool => array_intersect($departments, $one->domains) !== [] && count($one->domains) < 5);

        return match ($this) {
            self::Arithmetic => array_any($skills, static fn (SkillDefinition $one): bool => in_array($one->key, Exercises::skillsWith(self::Arithmetic), true)),
            self::Law => $isIn(['legal']) && array_any($skills, static fn (SkillDefinition $one): bool => in_array($one->key, Exercises::skillsWith(self::Law), true)),
            default => true,
        };
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
