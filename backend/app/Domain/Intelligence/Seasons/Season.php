<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Seasons;

/** Days on which people buy otherwise than they do: when they begin and end, and where that is so. */
final readonly class Season
{
    public const FAITH = 'faith';

    public const NATIONAL = 'national';

    public const SALES = 'sales';

    /**
     * @param  list<string>  $countries  of two letters; none named is everywhere this platform is used
     * @param  bool  $isBySighting  the day may move by one, because the moon is looked for and not only reckoned
     */
    public function __construct(public string $key, public string $kind, public string $from, public string $to, public array $countries = [], public bool $isBySighting = false) {}

    public function touches(string $from, string $to): bool
    {
        return $this->from <= $to && $this->to >= $from;
    }

    public function has(string $day): bool
    {
        return $this->from <= $day && $day <= $this->to;
    }
}
