<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\RoundingMode;

/**
 * A tax worked out for one set of books over one period, line by line, or why it could not be.
 *
 * `refused` says that nothing could be worked out at all: there is no rule to work from. That is
 * different from a line nobody could settle, which leaves the rest of the working standing.
 */
final readonly class TaxComputation
{
    /**
     * @param  list<TaxComputationLine>  $lines
     * @param  array{key: string, en: string, ar: string}|null  $refused
     * @param  array{en: string, ar: string}|null  $notApplicable  this tax is not one the entity is under
     */
    public function __construct(
        public string $kind,
        public string $from,
        public string $to,
        public ?string $currency,
        public array $lines = [],
        public ?array $refused = null,
        public ?array $notApplicable = null,
    ) {}

    public static function refused(string $kind, string $from, string $to, ?string $currency, string $key, string $en, string $ar): self
    {
        return new self($kind, $from, $to, $currency, refused: ['key' => $key, 'en' => $en, 'ar' => $ar]);
    }

    public function line(string $key): ?TaxComputationLine
    {
        foreach ($this->lines as $line) {
            if ($line->key === $key) {
                return $line;
            }
        }

        return null;
    }

    /** One of its figures by name, with the reason where there is none. */
    public function figure(string $key): Metric
    {
        return $this->read($key, static fn (TaxComputationLine $line): ?Metric => $line->amount);
    }

    /** What a figure was worked out on. */
    public function base(string $key): Metric
    {
        return $this->read($key, static fn (TaxComputationLine $line): ?Metric => $line->base);
    }

    /** @param  callable(TaxComputationLine): ?Metric  $part */
    private function read(string $key, callable $part): Metric
    {
        if ($this->refused !== null) {
            return Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE, $this->refused['en'], [], $this->refused['ar']);
        }

        if ($this->notApplicable !== null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, $this->notApplicable['en'], [], $this->notApplicable['ar']);
        }

        $line = $this->line($key);

        return ($line === null ? null : $part($line)) ?? Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'This computation has no such figure.',
            [],
            'لا يتضمن هذا الاحتساب هذا الرقم.',
        );
    }

    /**
     * The rule versions the working cites, each once.
     *
     * @return list<int>
     */
    public function ruleVersionIds(): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (TaxComputationLine $line): ?int => $line->ruleVersionId,
            $this->lines,
        ))));
    }

    /**
     * A share of an amount, at the scale the currency is written in.
     *
     * Rounded line by line, so that a total is what somebody gets by adding up the lines as printed.
     */
    public static function shareOf(Money $base, string $percent): Money
    {
        return Money::of(
            $base->amount->multipliedBy($percent)->dividedBy(100, CurrencyPrecision::for($base->currency), RoundingMode::HalfUp),
            $base->currency,
        );
    }

    /**
     * What a list of lines comes to, or that one of them is not settled.
     *
     * @param  list<TaxComputationLine>  $lines
     */
    public static function total(array $lines, string $currency, string $basis, string $basisAr): Metric
    {
        $sum = Money::zero($currency);

        foreach ($lines as $line) {
            if ($line->isUnsettled()) {
                return Metric::unavailable(
                    Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                    'A line above has no figure, so what they come to is not known.',
                    ['line' => $line->key],
                    'في أحد السطور أعلاه رقم غير محسوم، فلا يُعرف مجموعها.',
                );
            }

            if ($line->level === TaxComputationLine::LINE && $line->amount?->money() !== null) {
                $sum = $sum->plus($line->amount->money()->rounded());
            }
        }

        return Metric::estimated($sum, $basis, [], $basisAr);
    }
}
