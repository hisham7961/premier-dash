<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Supply\WayTold;

/** One consignment as its source tells it, with what it came to. */
final readonly class Consignment
{
    public const ENDED = ['received', 'cancelled'];

    /**
     * @param  array<string, mixed>  $told  the row of the source
     * @param  array<string, array<string, mixed>>  $lines  by their key
     * @param  array<string, array<string, mixed>>  $costs  by their key
     * @param  list<self>  $with  the same one as others tell it: what they know of it beside this one is in its lines and costs
     * @param  list<string>  $twice  kinds of bills two of them tell; this one's are counted
     * @param  ?array{was: Metric, is: Metric, since: string}  $moved  the last time that what it comes to changed
     */
    public function __construct(
        public int $company, public int $source, public string $sourceName, public string $key, public array $told, public array $lines, public array $costs,
        public string $currency, public WayTold $cost, public ?array $moved = null, public array $with = [], public array $twice = [],
    ) {}

    /** The part it is in: what was booked, is under way, waits to be cleared, waits for the store, or is over. */
    public function stage(): string
    {
        return match (true) {
            in_array($this->told['state'], ['received', 'cancelled', 'unknown'], true) => $this->told['state'],
            $this->told['cleared_on'] !== null || $this->told['state'] === 'cleared' => 'cleared',
            $this->told['arrived_on'] !== null || $this->told['state'] === 'arrived' => 'in_customs',
            $this->told['left_on'] !== null || $this->told['state'] === 'on_the_way' => 'on_the_way',
            default => 'planned',
        };
    }

    /** It never came and never will: nothing of it is goods that are here, and no piece bears what was billed for it. */
    public function isCalledOff(): bool
    {
        return $this->told['state'] === 'cancelled';
    }

    public function isOver(): bool
    {
        return in_array($this->told['state'], self::ENDED, true);
    }
}
