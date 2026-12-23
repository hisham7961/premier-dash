<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

/**
 * One value of a table, and what it is called in a taxonomy.
 *
 * Everything in it comes from whoever maps the figures. The writer adds nothing of its own.
 */
final readonly class XbrlFact
{
    public function __construct(
        // The line of the table it is printed on, counted from nought.
        public int $row,
        public string $namespace,
        public string $name,
        // As it is printed.
        public string $value,
        // instant, on the last day, or duration, from the first to the last
        public string $periodType,
        public string $from,
        public string $to,
        public string $scheme,
        public string $identifier,
        // currency, pure or none
        public string $unit,
        public ?string $currency,
        public ?string $decimals,
        // 1, or -1 where the taxonomy counts it the other way round
        public int $sign = 1,
        /**
         * The part of a breakdown it is reported for. `container` is segment or scenario, as the taxonomy asks.
         *
         * @var list<array{axis_namespace: string, axis_name: string, member_namespace: string, member_name: string, container: string}>
         */
        public array $members = [],
    ) {}

    public function isNumeric(): bool
    {
        return $this->unit !== 'none';
    }

    public function isNegative(): bool
    {
        $negative = str_starts_with($this->value, '-');

        return trim($this->value, '-0.') !== '' && ($this->sign === -1 ? ! $negative : $negative);
    }

    /** The digits, without a sign. */
    public function digits(): string
    {
        return ltrim($this->value, '-');
    }

    /** What the taxonomy is told: the printed digits, with the sign it counts by. */
    public function reported(): string
    {
        return $this->isNumeric() ? ($this->isNegative() ? '-' : '').$this->digits() : $this->value;
    }
}
