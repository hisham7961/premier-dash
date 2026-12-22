<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use Carbon\CarbonImmutable;

/** One named stretch of a company's own year, first day and last day included. */
final readonly class FiscalPeriod
{
    public function __construct(
        /** What it is called: `FY2025`, `FY2025-Q2`, `FY2025-M03`. */
        public string $name,
        public string $grain,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        /** Why it is shorter or longer than its name says, or null where it is neither. */
        public ?string $because = null,
    ) {}

    public function contains(CarbonImmutable|string $day): bool
    {
        $day = is_string($day) ? $day : $day->toDateString();

        return $this->from->toDateString() <= $day && $day <= $this->to->toDateString();
    }

    /** @return array{name: string, grain: string, from: string, to: string, is_whole: bool, because: ?string} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'grain' => $this->grain,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'is_whole' => $this->because === null,
            'because' => $this->because,
        ];
    }
}
