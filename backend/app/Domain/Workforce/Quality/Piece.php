<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;

/** One part of a result: the skill it came from, what that gave, and what the same engine says when it is asked again. */
final readonly class Piece
{
    public function __construct(
        public string $skill,
        public SkillResult $result,
        public ?SkillDefinition $definition = null,
        /** Null where it was not asked again, or did not answer. */
        public ?SkillResult $again = null,
    ) {}

    /** Whether its engine can be asked again: it costs nothing and leaves nothing behind. */
    public function canBeAskedAgain(): bool
    {
        return $this->definition !== null && $this->definition->cost === 'none' && $this->definition->effect === 'none';
    }

    /** What it read stands on public pages and not in our books. */
    public function isOfPublicPages(): bool
    {
        return $this->definition?->reach === 'public' || $this->definition?->cost === 'research';
    }

    /** @return list<Figure> those that are known */
    public function known(): array
    {
        return array_values(array_filter($this->result->figures, static fn (Figure $one): bool => $one->value !== null));
    }
}
