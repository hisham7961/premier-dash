<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;

/** A forecast that was let through, or why there is none. One that is no better than "as last time" is never offered as one. */
final readonly class AheadTold
{
    public const string OFFERED = 'offered';

    public const string TOO_SHORT = 'too_short';

    public const string NO_BETTER = 'no_better';

    /** Weeks or months nobody could measure, or a history no method fits. */
    public const string NOT_POSSIBLE = 'not_possible';

    /**
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points  empty unless it is offered
     * @param  ?string  $error  how far it was off on average, in periods it had not seen
     * @param  ?string  $simpleError  the same for "as last time"
     * @param  ?array{en: string, ar: string}  $why  the sentence of the engine, where it has one
     * @param  ?array{key: string, seen: int, factor: ?string}  $moon  a season by the moon that lies in what is to come
     */
    public function __construct(
        public string $state, public array $points = [], public ?string $method = null, public ?string $version = null, public ?string $error = null, public ?string $simpleError = null,
        public ?string $errorPercent = null, public ?string $last = null, public int $needs = 0, public int $has = 0, public ?array $why = null, public ?array $moon = null,
    ) {}

    public function isOffered(): bool
    {
        return $this->state === self::OFFERED;
    }

    /** @return array{value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal, bucket: string}|null */
    public function next(): ?array
    {
        return $this->points[0] ?? null;
    }
}
