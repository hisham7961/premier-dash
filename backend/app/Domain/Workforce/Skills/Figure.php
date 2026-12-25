<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use InvalidArgumentException;

/**
 * A figure out of an engine, with its unit, its basis, its day and where it comes from. The amount is a decimal in
 * a string. One that is not known has no amount and says why, by a reason of `Unavailable`.
 */
final readonly class Figure
{
    /** @param  array{en: string, ar: string}  $label */
    public function __construct(
        public string $key,
        public array $label,
        public ?string $value,
        public ?string $unit = null,
        public ?string $currency = null,
        public ?string $basis = null,
        public ?string $asOf = null,
        public ?string $source = null,
        public ?string $unknown = null,
        public bool $estimated = false,
    ) {
        if (($value === null) !== ($unknown !== null) || ($value !== null && ! is_numeric($value))) {
            throw new InvalidArgumentException("The figure {$key} has an amount, or a reason why it has none");
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'value' => $this->value, 'unit' => $this->unit, 'currency' => $this->currency, 'basis' => $this->basis,
            'as_of' => $this->asOf, 'source' => $this->source, 'unknown' => $this->unknown, 'estimated' => $this->estimated];
    }
}
