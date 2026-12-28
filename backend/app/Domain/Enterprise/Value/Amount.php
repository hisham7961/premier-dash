<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

/**
 * What something is worth over some days: from and to, before what it costs, and what it rests on. A cost nobody has said is
 * empty, which is not that it costs nothing.
 */
final readonly class Amount
{
    /** Somebody says so. */
    public const string PERSON = 'person';

    /** One figure of the platform, before and after. */
    public const string FIGURE = 'figure';

    /** What came in of the cases and leaks it holds. */
    public const string CASES = 'cases';

    /** @param  array<string, mixed>  $ground  `by`, and what is needed to look it up again */
    public function __construct(
        public string $from,
        public string $to,
        public string $currency,
        public ?string $cost,
        public string $fromDay,
        public string $untilDay,
        public array $ground = ['by' => self::PERSON],
        public ?string $beside = null,
        public ?string $note = null,
    ) {}
}
