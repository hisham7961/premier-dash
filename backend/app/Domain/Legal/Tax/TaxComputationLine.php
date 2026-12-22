<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;

/**
 * One line of a tax worked out from approved rules: what it is, what it is a share of, and which
 * version of which rule said so.
 *
 * A figure that could not be reached is still a line, with an amount that is unavailable for a
 * stated reason. Leaving it out would make the total under it look whole.
 */
final readonly class TaxComputationLine
{
    /** Opens a part of the computation. It carries no figure. */
    public const HEADING = 'heading';

    /** Goes into the total under it. */
    public const LINE = 'line';

    /** Shown so the reader can follow the working, and in no total. */
    public const MEMO = 'memo';

    public const TOTAL = 'total';

    public function __construct(
        public string $key,
        public string $level,
        public string $label,
        public string $labelAr,
        public ?Metric $amount = null,
        public ?Metric $base = null,
        public ?string $rate = null,
        public ?string $ruleKey = null,
        public ?int $ruleVersionId = null,
        /** How the amount was reached, in a sentence somebody can check with a pencil. */
        public ?string $how = null,
        public ?string $howAr = null,
        /** The place that charges it, where a tax is charged by place. */
        public ?string $place = null,
        public ?string $placeAr = null,
        /** The steps the amount came from, where a rate or a relief was applied to something. */
        public ?TaxWorking $working = null,
        /** @var array<string, int> for a total, the lines it is made of and whether each adds or takes away */
        public array $madeOf = [],
        /** Whether what the steps come to is taken off the total this line goes into. */
        public bool $isTakenOff = false,
    ) {}

    public static function heading(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::HEADING, $label, $labelAr);
    }

    /**
     * One kind of sale as {@see RateDecision} settled it: what was sold, the rate or the relief on
     * it, what it comes to, and how.
     *
     * @param  array<string, mixed>  $group
     */
    public static function ofSales(string $key, array $group, string $during = '', string $duringAr = '', ?string $place = null, ?string $placeAr = null): self
    {
        /** @var TaxWorking|null $working */
        $working = $group['working'];
        [$how, $howAr] = $working?->inWords() ?? [null, null];

        return new self(
            $key, self::LINE,
            SaleAttribute::describe($group['attributes'], false).$during,
            SaleAttribute::describe($group['attributes'], true).$duringAr,
            $group['tax'], $group['base'], $group['rate'], $group['rule_key'], $group['rule_version_id'],
            $how, $howAr, $place, $placeAr, $working,
        );
    }

    /**
     * How the amount was reached, for a reader who already has the base, the rate and the rule in
     * front of them: without the sentence that would only read those out again, and with the
     * currencies that went into the base, which none of them shows.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function beyondItsFigures(): array
    {
        if ($this->working === null) {
            return [$this->how, $this->howAr];
        }

        $words = $this->working->isPlain() ? $this->working->inWords() : ['', ''];
        $brought = $this->working->broughtIn() ?? ['', ''];
        $said = static function (?string $how, string $plain, string $brought): ?string {
            $rest = str_starts_with((string) $how, $plain) ? substr((string) $how, strlen($plain)) : (string) $how;

            return implode(' ', array_filter([trim($rest), $brought])) ?: null;
        };

        return [$said($this->how, $words[0], $brought[0]), $said($this->howAr, $words[1], $brought[1])];
    }

    /** The same line as one of a place's own, where a working holds several places. */
    public function ofPlace(string $prefix, string $place, string $placeAr): self
    {
        return new self(
            $prefix.$this->key, $this->level, $this->label, $this->labelAr, $this->amount, $this->base, $this->rate,
            $this->ruleKey, $this->ruleVersionId, $this->how, $this->howAr, $place, $placeAr, $this->working,
            array_combine(array_map(static fn (string $key): string => $prefix.$key, array_keys($this->madeOf)), $this->madeOf),
            $this->isTakenOff,
        );
    }

    /**
     * The line as it is kept: words, decimal strings and the steps, with nothing left to look up.
     *
     * @return array<string, mixed>
     */
    public function kept(): array
    {
        return [
            'key' => $this->key,
            'level' => $this->level,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'place' => $this->place,
            'place_ar' => $this->placeAr,
            'base' => self::figure($this->base),
            'rate' => $this->rate,
            'amount' => self::figure($this->amount),
            'rule_key' => $this->ruleKey,
            'rule_version_id' => $this->ruleVersionId,
            'how' => $this->how,
            'how_ar' => $this->howAr,
            'working' => $this->working?->steps,
            'is_taken_off' => $this->isTakenOff,
            'made_of' => $this->madeOf,
        ];
    }

    /** @return array{state: string, value: ?string, currency: ?string, reason: ?string, detail: ?string, detail_ar: ?string}|null */
    private static function figure(?Metric $figure): ?array
    {
        $money = $figure?->money()?->rounded();

        return $figure === null ? null : [
            'state' => $figure->state,
            'value' => $money?->toResponseString(),
            'currency' => $money?->currency,
            'reason' => $money === null ? $figure->reason : null,
            'detail' => $money === null ? $figure->detail : $figure->basis,
            'detail_ar' => $money === null ? $figure->detailAr : $figure->basisAr,
        ];
    }

    /** A line that goes into the total and has no figure to put there. */
    public function isUnsettled(): bool
    {
        return $this->level === self::LINE && $this->amount !== null && ! $this->amount->isAvailable();
    }
}
