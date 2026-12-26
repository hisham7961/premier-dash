<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * From when to when one source is known to have told everything of a dataset. Outside of it nothing is known, which is not
 * nought. One that is read and was never read whole is there without any day.
 */
final readonly class Reach
{
    /** @param  ?string  $readOn  the day of the last whole reading, where that was in the middle of a day and so later than `$to` */
    public function __construct(public int $company, public int $source, public string $name, public string $from, public string $to, public ?string $readOn = null) {}

    public static function nothingYet(int $company, int $source, string $name): self
    {
        return new self($company, $source, $name, '9999-12-31', '0001-01-01');
    }

    public function isNothingYet(): bool
    {
        return $this->from > $this->to;
    }
}
