<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use InvalidArgumentException;

/**
 * A tax worked out for one set of books over one period, line by line, or why it could not be.
 *
 * `refused` says that nothing could be worked out at all: there is no rule to work from. That is
 * different from a line nobody could settle, which leaves the rest of the working standing.
 */
final readonly class TaxComputation
{
    /** The shape a computation is kept in. One kept in another is refused and not guessed at. */
    public const SHAPE = 1;

    /**
     * @param  list<TaxComputationLine>  $lines
     * @param  array{key: string, reason: string, en: string, ar: string}|null  $refused
     * @param  array{en: string, ar: string}|null  $notApplicable  this tax is not one the entity is under
     * @param  array<string, mixed>|null  $place  the place abroad it was worked out for, or null for the entity's own
     */
    public function __construct(
        public string $kind,
        public string $from,
        public string $to,
        public ?string $currency,
        public array $lines = [],
        public ?array $refused = null,
        public ?array $notApplicable = null,
        public ?array $place = null,
    ) {}

    public function in(RegisteredPlace $place): self
    {
        return new self($this->kind, $this->from, $this->to, $this->currency, $this->lines, $this->refused, $this->notApplicable, $place->told());
    }

    /** @param  string  $reason  what is missing, from the one list of what can be */
    public static function refused(string $kind, string $from, string $to, ?string $currency, string $key, string $en, string $ar, string $reason = Unavailable::NO_RATE_RULE_IN_FORCE): self
    {
        return new self($kind, $from, $to, $currency, refused: ['key' => $key, 'reason' => $reason, 'en' => $en, 'ar' => $ar]);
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
            // What the entries of an entity's own books leave out is said in full, and needs no sentence before it.
            return in_array($this->refused['reason'], [Unavailable::NOT_SAID_BY_OWN_ENTRIES, Unavailable::MONTHS_WITHOUT_ENTRIES], true)
                ? Metric::missing($this->refused['reason'], $this->refused['en'], $this->refused['ar'])
                : Metric::unavailable($this->refused['reason'], $this->refused['en'], [], $this->refused['ar']);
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
     * The lines of sales under a registration abroad of which this is said.
     *
     * @return list<TaxComputationLine>
     */
    public function abroad(string $treatment): array
    {
        return array_values(array_filter($this->lines, static fn (TaxComputationLine $line): bool => str_starts_with($line->key, VatReturn::ABROAD)
            && explode(':', $line->key)[2] === $treatment));
    }

    /**
     * The computation as it is kept, whole enough to be done again without the books or the rules.
     *
     * @return array<string, mixed>
     */
    public function kept(): array
    {
        return [
            'shape' => self::SHAPE,
            'kind' => $this->kind,
            'from' => $this->from,
            'to' => $this->to,
            'currency' => $this->currency,
            'refused' => $this->refused,
            'not_applicable' => $this->notApplicable,
            'place' => $this->place,
            'lines' => array_map(static fn (TaxComputationLine $line): array => $line->kept(), $this->lines),
        ];
    }

    /**
     * A kept computation as it is shown. How many records each line was read from stays; which ones
     * they were is for whoever opens the books.
     *
     * @param  array<string, mixed>  $kept
     * @return array<string, mixed>
     */
    public static function shown(array $kept): array
    {
        return [...$kept, 'lines' => array_map(static function (array $line): array {
            unset($line['working']['records']['ids']);

            return $line;
        }, $kept['lines'])];
    }

    /**
     * What each line of a kept computation comes to when its sums are done again.
     *
     * A line with steps is worked out from them and a total from the lines it names, as they came out
     * here and not as they were kept. A figure that was read and not worked out, the profit in the
     * books for one, is only carried into the totals, and is not in the answer.
     *
     * @param  array<string, mixed>  $kept
     * @return array<string, array{kept: ?string, again: ?string, agrees: bool}> by the key of the line
     */
    public static function again(array $kept): array
    {
        if (($kept['shape'] ?? null) !== self::SHAPE) {
            throw new InvalidArgumentException('This computation was kept in a shape that is not known here.');
        }

        $came = [];
        $answer = [];

        foreach ($kept['lines'] as $line) {
            $figure = $line['amount'] ?? null;
            $value = isset($figure['value']) ? Money::of($figure['value'], $figure['currency']) : null;
            $again = match (true) {
                $line['working'] !== null => self::fromTheSteps($line),
                $line['made_of'] !== [] => self::fromTheLines($line['made_of'], $came),
                default => null,
            };

            $came[$line['key']] = $again ?? ($line['working'] === null && $line['made_of'] === [] ? $value : null);

            if ($line['working'] !== null || $line['made_of'] !== []) {
                $answer[$line['key']] = [
                    'kept' => $value?->toResponseString(),
                    'again' => $again?->toResponseString(),
                    'agrees' => $value?->toResponseString() === $again?->toResponseString() && $value?->currency === $again?->currency,
                ];
            }
        }

        return $answer;
    }

    /** @param  array<string, mixed>  $line */
    private static function fromTheSteps(array $line): Money
    {
        $tax = TaxWorking::again($line['working'])->tax;

        return $line['is_taken_off'] ? $tax->negated() : $tax;
    }

    /**
     * @param  array<string, int>  $parts
     * @param  array<string, ?Money>  $came
     */
    private static function fromTheLines(array $parts, array $came): ?Money
    {
        $sum = null;

        foreach ($parts as $key => $sign) {
            $part = $came[$key] ?? null;

            if ($part === null) {
                return null;
            }

            $part = $sign < 0 ? $part->negated() : $part;
            $sum = $sum === null ? $part : $sum->plus($part);
        }

        return $sum?->rounded();
    }

    /**
     * The lines a total is made of, each counted once.
     *
     * @param  list<TaxComputationLine>  $lines
     * @return array<string, int>
     */
    public static function adding(array $lines): array
    {
        $made = [];

        foreach ($lines as $line) {
            if ($line->level === TaxComputationLine::LINE) {
                $made[$line->key] = 1;
            }
        }

        return $made;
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
                    'One of its lines has no figure, so what they come to is not known.',
                    ['line' => $line->key],
                    'في أحد السطور رقم غير محسوم، فلا يُعرف مجموعها.',
                );
            }

            if ($line->level === TaxComputationLine::LINE && $line->amount?->money() !== null) {
                $sum = $sum->plus($line->amount->money()->rounded());
            }
        }

        return Metric::estimated($sum, $basis, [], $basisAr);
    }
}
