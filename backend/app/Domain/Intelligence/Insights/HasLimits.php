<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

/** The limits of a detector: what they usually are, and what somebody set instead. */
trait HasLimits
{
    /** @var array<string, string> */
    protected array $set = [];

    public function usual(): array
    {
        return defined('self::USUAL') ? constant('self::USUAL') : [];
    }

    public function scales(): array
    {
        return defined('self::SCALES') ? constant('self::SCALES') : [];
    }

    public function tuned(array $limits): static
    {
        $other = clone $this;
        $other->set = array_map(strval(...), array_intersect_key($limits, $this->usual()));

        return $other;
    }

    public function alsoNeeds(Insight $found): array
    {
        return [];
    }

    protected function at(string $limit): string
    {
        return $this->set[$limit] ?? $this->usual()[$limit];
    }
}
