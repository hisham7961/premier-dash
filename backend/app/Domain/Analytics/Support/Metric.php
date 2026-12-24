<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * One figure, with an honest state.
 *
 * A metric is `ok`, `estimated`, `range` or `unavailable`. There is no state that quietly means
 * zero: a genuine zero is `ok` with a value of zero, and a figure that could not be computed is
 * `unavailable` with a reason. The frontend renders the states differently, so nothing on screen
 * can pass off a gap as a number.
 *
 * ## Why `range` is a state and not a value
 *
 * V4 §4's R4.13 asks for a potential penalty exposure to be published as a low/high band, and §21
 * asks the same of two mutually exclusive penalty rules that bound a figure between them. A band
 * is not a number, and the two ways of pretending it is are both wrong: putting the midpoint in
 * `value` publishes a figure nobody computed, and putting either bound there publishes one that is
 * true only at one end.
 *
 * So a range carries **no `value`** and carries `low` and `high` instead. That makes it fail
 * closed on both clients as they stand: the web's `hasValue()` admits only `ok` and `estimated`,
 * and the handset's `MetricState.parse` falls to `unknown` for a word it does not know, so a
 * client that has not been taught the state shows "not available" rather than a wrong number. Both
 * are then taught it, and `MetricRangeCoverageTest` holds them to it.
 *
 * A range is always an estimate in substance — it exists because the exact figure is not known —
 * so it carries a `basis` for the same reason `estimated` does, and `isEstimated()` answers true
 * for it. What it is not is a *measured* figure with an error bar: nothing here implies a
 * distribution, a confidence interval or a probability, and §35 forbids reading one into it.
 */
final class Metric implements JsonSerializable
{
    public const OK = 'ok';

    public const ESTIMATED = 'estimated';

    public const UNAVAILABLE = 'unavailable';

    /**
     * A figure known only to lie between two bounds.
     *
     * Carries `low` and `high` and no `value`. See the class docblock for why there is no number
     * in the middle of it.
     */
    public const RANGE = 'range';

    /** @var list<string> Every state this envelope can be in. */
    public const STATES = [self::OK, self::ESTIMATED, self::RANGE, self::UNAVAILABLE];

    private function __construct(
        public readonly string $state,
        public readonly Money|BigDecimal|int|null $value,
        public readonly ?string $reason = null,
        public readonly ?string $detail = null,
        /** @var array<string, mixed> */
        public readonly array $meta = [],
        /**
         * The detail in Arabic. Same reason as `basisAr` below: Arabic is the product's default
         * language, so a reason that exists only in English is a reason an Arabic reader does
         * not get. Null falls back to the English sentence rather than to silence — see
         * {@see Unavailable::describe()} for why that is the lesser of the two.
         */
        public readonly ?string $detailAr = null,
        /** How the value was arrived at, shown on estimated figures. */
        public readonly ?string $basis = null,
        /** The same sentence in Arabic. Arabic is the product's default language, not a translation layer. */
        public readonly ?string $basisAr = null,
        /** The lower bound of a `range`. Null in every other state. */
        public readonly Money|BigDecimal|int|null $low = null,
        /** The upper bound of a `range`. Null in every other state. */
        public readonly Money|BigDecimal|int|null $high = null,
        /** Whether `detail` is the whole reason, with no general sentence before it. */
        public readonly bool $saidInFull = false,
    ) {}

    /** @param array<string, mixed> $meta */
    public static function ok(Money|BigDecimal|int $value, array $meta = []): self
    {
        return new self(self::OK, $value, meta: $meta);
    }

    /** A sum as a figure: whole, or withheld and naming the rates it waits for. */
    public static function summed(MoneySum $sum): self
    {
        return $sum->isComplete()
            ? self::ok($sum->total(), ['contributions' => $sum->contributions()])
            : self::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary(), [], $sum->failureSummaryAr());
    }

    /**
     * A figure derived from an approximation — for example margin from current standard
     * cost rather than the cost recorded at the time of sale. Always carries its basis, and
     * the UI always badges it.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function estimated(Money|BigDecimal|int $value, string $basis, array $meta = [], ?string $basisAr = null): self
    {
        return new self(self::ESTIMATED, $value, basis: $basis, meta: $meta, basisAr: $basisAr);
    }

    /** @param array<string, mixed> $meta */
    public static function unavailable(string $reason, ?string $detail = null, array $meta = [], ?string $detailAr = null): self
    {
        return new self(self::UNAVAILABLE, null, $reason, $detail, $meta, detailAr: $detailAr);
    }

    /**
     * A figure that is missing for a reason the caller says in full.
     *
     * The reason's own sentence is left out, because beside a more exact one it can be untrue: a
     * penalty no approved rule states is not "data that is not available in your Odoo database".
     * The code still travels, for whoever groups by it.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function missing(string $reason, string $en, string $ar, array $meta = []): self
    {
        return new self(self::UNAVAILABLE, null, $reason, $en, $meta, detailAr: $ar, saidInFull: true);
    }

    /**
     * A figure that is missing because this other one is: the same reason, in the same words of both
     * languages.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function missingAs(self $other, array $meta = []): self
    {
        return new self(
            self::UNAVAILABLE, null, $other->reason ?? Unavailable::DATA_NOT_AVAILABLE, $other->detail, $meta,
            detailAr: $other->detailAr, saidInFull: $other->saidInFull,
        );
    }

    /**
     * A figure known only to lie between two bounds — V4 §4's R4.13.
     *
     * Both bounds are required and both are real figures somebody computed; the band between them
     * is the honest answer, and no number is invented to sit in it. The basis is required for the
     * same reason an estimate's is: a band with no account of where its ends came from is a band a
     * reader cannot weigh.
     *
     * Two bounds of different currencies are refused rather than reconciled. A band from 500 AED
     * to 400 KWD is not a band — it is two figures that were never comparable — and converting one
     * silently would publish a rate nobody chose, on a date nobody named.
     *
     * The bounds are ordered on the way in, so `low` is the lower of the two whichever order the
     * caller passed them. A caller that had them the wrong way round would otherwise publish a
     * band that reads backwards, and nothing downstream would notice.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function range(
        Money|BigDecimal|int $low,
        Money|BigDecimal|int $high,
        string $basis,
        array $meta = [],
        ?string $basisAr = null,
    ): self {
        if ($low instanceof Money && $high instanceof Money && $low->currency !== $high->currency) {
            throw new \InvalidArgumentException(
                'A range cannot span two currencies: '.$low->currency.' and '.$high->currency.'.'
            );
        }

        [$low, $high] = self::ordered($low, $high);

        return new self(self::RANGE, null, basis: $basis, meta: $meta, basisAr: $basisAr, low: $low, high: $high);
    }

    /**
     * The two bounds, lower first.
     *
     * @return array{0: Money|BigDecimal|int, 1: Money|BigDecimal|int}
     */
    private static function ordered(
        Money|BigDecimal|int $a,
        Money|BigDecimal|int $b,
    ): array {
        $compare = static fn (Money|BigDecimal|int $value): BigDecimal => match (true) {
            $value instanceof Money => BigDecimal::of($value->toDecimalString()),
            $value instanceof BigDecimal => $value,
            default => BigDecimal::of($value),
        };

        return $compare($a)->isGreaterThan($compare($b)) ? [$b, $a] : [$a, $b];
    }

    /**
     * Whether there is a single figure to read.
     *
     * False for a range as well as for an unavailable figure, which is the whole reason a range
     * was safe to add: `isAvailable()` is what the existing callers ask before reaching for
     * `$metric->value`, and a range has no value. A caller that has not been taught about bands
     * therefore treats one as nothing to show rather than reading null as nought — and
     * {@see self::isRange()} is how the callers that have been taught read it.
     */
    public function isAvailable(): bool
    {
        return $this->state !== self::UNAVAILABLE && $this->state !== self::RANGE;
    }

    /**
     * Whether this figure is an approximation rather than a measurement.
     *
     * True of a range as well as of an estimate. A band exists precisely because the exact figure
     * is not known, so a client that badges estimates and not bands would badge the *less* certain
     * of the two as the more certain.
     */
    public function isEstimated(): bool
    {
        return $this->state === self::ESTIMATED || $this->state === self::RANGE;
    }

    /** Whether this figure is a band rather than a single number. */
    public function isRange(): bool
    {
        return $this->state === self::RANGE;
    }

    /** The lower bound as a decimal string, or null where this is not a range. */
    public function lowDecimal(): ?string
    {
        return self::asDecimal($this->low);
    }

    /** The upper bound as a decimal string, or null where this is not a range. */
    public function highDecimal(): ?string
    {
        return self::asDecimal($this->high);
    }

    public function money(): ?Money
    {
        return $this->value instanceof Money ? $this->value : null;
    }

    /**
     * The numeric value as a decimal string, or null when unavailable.
     *
     * Null for a range too, and deliberately: a band has no single value, and answering one here
     * would put the number back that {@see self::range()} refuses to invent.
     */
    public function decimal(): ?string
    {
        return self::asDecimal($this->value);
    }

    private static function asDecimal(Money|BigDecimal|int|null $value): ?string
    {
        return match (true) {
            $value instanceof Money => $value->toResponseString(),
            $value instanceof BigDecimal => (string) $value,
            is_int($value) => (string) $value,
            default => null,
        };
    }

    /**
     * Why there is no figure, as a sentence in each language.
     *
     * One place for a screen and a file. A file that asked for the sentence itself passed the English
     * detail alone, and an Arabic file ended its reasons in English.
     *
     * @return array{en: ?string, ar: ?string}
     */
    public function explained(): array
    {
        return $this->saidInFull
            ? ['en' => $this->detail, 'ar' => $this->detailAr]
            : Unavailable::describe((string) $this->reason, $this->detail, $this->detailAr);
    }

    /**
     * What an estimate was worked out from, as a sentence.
     *
     * Null where the basis is a code: the clients have a sentence for it, and a file would print the code.
     */
    public function basisIn(string $locale): ?string
    {
        $said = $locale === 'ar' ? ($this->basisAr ?? $this->basis) : $this->basis;

        return $said !== null && str_contains($said, ' ') ? $said : null;
    }

    /**
     * The same figure carrying more meta, and nothing else changed.
     *
     * Named arguments past the meta, which is not a style preference. Positionally,
     * `$this->basis` landed in `detailAr` and `$this->basisAr` in `basis`, and `basisAr` was
     * dropped: an unavailable figure lost its Arabic reason and fell back to the English
     * sentence, and an estimated figure's English basis was replaced by its Arabic one. It is
     * reached in production through `MetricRegistry::costState()` and its valuation and
     * subscription siblings, and through `UnitBasis` and `InventoryMetrics`.
     *
     * @param  array<string, mixed>  $meta
     */
    public function withMeta(array $meta): self
    {
        return new self(
            $this->state,
            $this->value,
            $this->reason,
            $this->detail,
            [...$this->meta, ...$meta],
            detailAr: $this->detailAr,
            basis: $this->basis,
            basisAr: $this->basisAr,
            // The bounds travel with the rest. Dropping them here would turn a range into a
            // valueless figure the moment anything added meta to it — which is exactly the class
            // of bug the named arguments above were added to stop.
            low: $this->low,
            high: $this->high,
            saidInFull: $this->saidInFull,
        );
    }

    /**
     * The same figure with one more reason to take it for an estimate.
     *
     * What it already said stays: two reasons for one estimate are two things a reader needs, not a
     * choice. A figure with no value has nothing to estimate and only keeps what was counted.
     *
     * @param  array<string, mixed>  $meta
     */
    public function doubted(string $basis, string $basisAr, array $meta = []): self
    {
        if ($this->value === null) {
            return $this->withMeta($meta);
        }

        // A basis is a sentence, or a code the clients have a sentence for. A code joins no sentence.
        $and = static fn (?string $said, string $more): string => match (true) {
            ! str_contains((string) $said, ' ') => $more === '' ? (string) $said : $more,
            ! str_contains($more, ' '), str_contains((string) $said, $more) => (string) $said,
            default => $said.' '.$more,
        };

        return self::estimated(
            $this->value,
            $and($this->basis, $basis),
            [...$this->meta, ...$meta],
            $and($this->basisAr ?? $this->basis, $basisAr),
        );
    }

    /**
     * This figure, no surer than the figures it was worked out from.
     *
     * An estimate among them makes this one an estimate, for the reasons they gave, each said once.
     * What was counted about the lines behind them comes along, so that whoever reads this one can
     * still tell a quantity that may hold costs from an amount that was approximated.
     */
    public function asSureAs(self ...$parts): self
    {
        $figure = $this;

        foreach ($parts as $part) {
            if ($part->isEstimated()) {
                $figure = $figure->doubted((string) $part->basis, (string) ($part->basisAr ?? $part->basis));
            }
        }

        return $figure === $this ? $this : $figure->withMeta(CommercialBasis::countedBehind(...$parts));
    }

    /**
     * The whole of it as plain data, for an answer that is kept between requests: an amount as it was worked
     * out and not as it is shown, and every sentence in both languages. {@see fromKept()} gives it back.
     *
     * @return array<string, mixed>
     */
    public function toKept(): array
    {
        $plain = static fn (Money|BigDecimal|int|null $value): array|int|null => match (true) {
            $value instanceof Money => ['money' => (string) $value->amount, 'currency' => $value->currency],
            $value instanceof BigDecimal => ['number' => (string) $value],
            default => $value,
        };

        return [
            ...get_object_vars($this),
            'value' => $plain($this->value), 'low' => $plain($this->low), 'high' => $plain($this->high),
        ];
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept): self
    {
        $value = static fn (array|int|null $plain): Money|BigDecimal|int|null => match (true) {
            is_array($plain) && isset($plain['money']) => Money::of((string) $plain['money'], (string) $plain['currency']),
            is_array($plain) => BigDecimal::of((string) $plain['number']),
            default => $plain,
        };

        return new self(...[...$kept, 'value' => $value($kept['value']), 'low' => $value($kept['low']), 'high' => $value($kept['high'])]);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $payload = ['state' => $this->state];

        if ($this->value instanceof Money) {
            $payload['value'] = $this->value->toResponseString();
            $payload['currency'] = $this->value->currency;
            $payload['decimals'] = CurrencyPrecision::for($this->value->currency);
        } elseif ($this->value instanceof BigDecimal) {
            $payload['value'] = (string) $this->value;
        } elseif (is_int($this->value)) {
            $payload['value'] = $this->value;
        } else {
            $payload['value'] = null;
        }

        if ($this->state === self::UNAVAILABLE) {
            $payload['reason'] = $this->reason;
            $described = $this->explained();
            $payload['detail'] = $described['en'];
            $payload['detail_ar'] = $described['ar'];
        }

        if ($this->state === self::RANGE) {
            /*
             * Both bounds, and the currency and precision once rather than per bound: a band
             * spanning two currencies is refused at construction, so one of each is the truth.
             */
            $payload['low'] = self::asDecimal($this->low);
            $payload['high'] = self::asDecimal($this->high);

            if ($this->low instanceof Money) {
                $payload['currency'] = $this->low->currency;
                $payload['decimals'] = CurrencyPrecision::for($this->low->currency);
            }
        }

        if ($this->basis !== null) {
            $payload['basis'] = $this->basis;
            $payload['basis_ar'] = $this->basisAr ?? $this->basis;
        }

        if ($this->meta !== []) {
            $payload['meta'] = $this->meta;
        }

        return $payload;
    }
}
