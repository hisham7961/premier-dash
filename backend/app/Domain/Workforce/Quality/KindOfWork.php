<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Skills\SkillDefinition;

/** What a piece of work is about, as far as it matters to who has to look at it: the law and money ask for more than a list. */
final class KindOfWork
{
    public const LAW = 'law';

    public const FINANCE = 'finance';

    public const RESEARCH = 'research';

    public const DATA = 'data';

    public const OTHER = 'other';

    /** @var list<string> the strictest first */
    public const ALL = [self::LAW, self::FINANCE, self::RESEARCH, self::DATA, self::OTHER];

    /**
     * The strictest of what its skills are for.
     *
     * @param  iterable<SkillDefinition|null>  $skills
     */
    public static function of(iterable $skills, ?string $department = null): string
    {
        $kinds = [match ($department) {
            'law', 'legal' => self::LAW,
            'finance' => self::FINANCE,
            'data' => self::DATA,
            default => self::OTHER,
        }];

        foreach ($skills as $skill) {
            // The first department of a skill is whose it is; the others may use it.
            $first = $skill?->domains[0] ?? null;
            $kinds[] = match (true) {
                in_array($first, ['law', 'legal'], true) || $skill?->review === 'qualified' => self::LAW,
                $first === 'finance' => self::FINANCE,
                $skill?->reach === 'public' || $skill?->cost === 'research' => self::RESEARCH,
                $first === 'data' => self::DATA,
                default => self::OTHER,
            };
        }

        return array_find(self::ALL, static fn (string $one): bool => in_array($one, $kinds, true));
    }
}
